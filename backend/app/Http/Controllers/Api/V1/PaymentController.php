<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreateRechargeOrderRequest;
use App\Models\RechargeOrder;
use App\Models\User;
use App\Services\FeatureFlags;
use App\Services\Payments\PaymentGateway;
use App\Services\WalletService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function packages(FeatureFlags $features): JsonResponse
    {
        abort_unless($features->enabled('recharge'), 503, 'Recharge is temporarily unavailable.');
        $packages = DB::table('coin_packages')->where('is_active', true)->where(static function ($query): void {
            $query->whereNull('available_from')->orWhere('available_from', '<=', now('UTC'));
        })->where(static function ($query): void {
            $query->whereNull('available_until')->orWhere('available_until', '>', now('UTC'));
        })->orderBy('sort_order')->get(['id', 'code', 'display_name', 'coin_amount', 'bonus_coin_amount', 'price_amount', 'currency_code']);

        return ApiResponse::success($packages);
    }

    public function createOrder(CreateRechargeOrderRequest $request, PaymentGateway $gateway, FeatureFlags $features): JsonResponse
    {
        abort_unless($features->enabled('recharge'), 503, 'Recharge is temporarily unavailable.');
        if (config('payment.gateway') !== 'sandbox') {
            abort(503, 'The configured payment provider has no production adapter in this build.');
        }

        $data = $request->validated();
        $package = DB::table('coin_packages')->where('id', $data['coin_package_id'])->where('is_active', true)->first();
        abort_unless($package !== null, 404, 'Recharge package unavailable.');
        $order = DB::transaction(function () use ($request, $data, $package): RechargeOrder {
            $existing = RechargeOrder::query()->where('user_id', $request->user()->id)->where('idempotency_key', $data['idempotency_key'])->first();

            if ($existing !== null) {
                abort_unless((int) $existing->coin_package_id === (int) $package->id, 409, 'The idempotency key was used for a different recharge package.');

                return $existing;
            }

            $order = RechargeOrder::query()->create([
                'user_id' => $request->user()->id,
                'coin_package_id' => $package->id,
                'public_order_id' => (string) Str::ulid(),
                'idempotency_key' => $data['idempotency_key'],
                'coin_amount' => $package->coin_amount,
                'bonus_coin_amount' => $package->bonus_coin_amount,
                'price_amount' => $package->price_amount,
                'currency_code' => $package->currency_code,
                'status' => 'pending',
                'expires_at' => now('UTC')->addMinutes(30),
            ]);
            DB::table('payment_transactions')->insert([
                'recharge_order_id' => $order->id,
                'provider' => 'sandbox',
                'provider_transaction_id' => null,
                'provider_order_id' => $order->public_order_id,
                'amount' => $order->price_amount,
                'currency_code' => $order->currency_code,
                'status' => 'pending',
                'provider_payload' => null,
                'verified_at' => null,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);

            return $order;
        }, 3);

        return ApiResponse::success([
            'order_id' => $order->public_order_id,
            'status' => $order->status,
            'coin_amount' => (int) $order->coin_amount,
            'bonus_coin_amount' => (int) $order->bonus_coin_amount,
            'price_amount' => $order->price_amount,
            'currency_code' => $order->currency_code,
            'payment' => $gateway->createIntent($order),
        ], 'Recharge order created; no payment has been processed', 201);
    }

    public function webhook(Request $request, PaymentGateway $gateway, WalletService $walletService): JsonResponse
    {
        if (config('payment.gateway') !== 'sandbox') {
            abort(503, 'No production payment adapter is configured.');
        }

        abort_unless($gateway->verifyWebhook($request), 401, 'Webhook signature is invalid.');
        $data = $request->validate([
            'order_id' => ['required', 'string', 'max:26'],
            'event' => ['required', 'in:payment.failed,payment.cancelled,payment.succeeded'],
            'provider_transaction_id' => ['required_if:event,payment.succeeded', 'nullable', 'string', 'max:191'],
            'amount' => ['required_if:event,payment.succeeded', 'nullable', 'regex:/^\\d{1,10}\\.\\d{2}$/'],
            'currency_code' => ['required_if:event,payment.succeeded', 'nullable', 'regex:/^[A-Z]{3}$/'],
        ]);

        if ($data['event'] === 'payment.succeeded') {
            abort_unless(app()->environment(['local', 'testing']) && config('payment.sandbox_settlement_enabled'), 409,
                'Sandbox settlement is disabled. Configure a real verified gateway for payments outside local development.');

            $settlement = DB::transaction(function () use ($data, $walletService): array {
                $order = RechargeOrder::query()->where('public_order_id', $data['order_id'])->lockForUpdate()->firstOrFail();
                $amount = $this->fixedAmount($data['amount']);
                $expectedAmount = $this->fixedAmount((string) $order->price_amount);
                $currency = strtoupper((string) $data['currency_code']);
                abort_unless($amount === $expectedAmount && $currency === strtoupper($order->currency_code), 422,
                    'Signed sandbox settlement amount or currency does not match the recharge order.');

                $existingPayment = DB::table('payment_transactions')->where('provider', 'sandbox')
                    ->where('provider_transaction_id', $data['provider_transaction_id'])->lockForUpdate()->first();
                if ($existingPayment !== null) {
                    abort_unless((int) $existingPayment->recharge_order_id === (int) $order->id
                        && $this->fixedAmount((string) $existingPayment->amount) === $amount
                        && strtoupper($existingPayment->currency_code) === $currency, 409,
                        'The sandbox transaction identifier was already used for a different settlement.');
                    abort_unless($existingPayment->status === 'captured' && $order->status === 'fulfilled', 409,
                        'The provider transaction is already recorded in a non-settled state.');

                    return ['order' => $order, 'duplicate' => true, 'wallet_transaction_id' => DB::table('wallet_transactions')
                        ->where('idempotency_scope', 'external:recharge_credit')
                        ->where('idempotency_key', $this->sandboxIdempotencyKey($data['provider_transaction_id']))->value('id')];
                }

                abort_unless($order->status === 'pending' && ($order->expires_at === null || $order->expires_at->isFuture()), 409,
                    'Only an unexpired pending recharge can be settled.');
                $wallet = DB::table('wallets')->where('user_id', $order->user_id)->where('wallet_type', 'coins')
                    ->where('unit_code', 'COIN')->where('status', 'active')->lockForUpdate()->first();
                abort_unless($wallet !== null, 409, 'The recharge coin wallet is unavailable.');

                $now = now('UTC');
                $coins = (int) $order->coin_amount + (int) $order->bonus_coin_amount;
                abort_if($coins < 1 || $coins > PHP_INT_MAX, 409, 'The recharge coin amount is invalid.');
                $walletTransaction = $walletService->creditExternalIssuance(
                    User::query()->findOrFail($order->user_id), (int) $wallet->id, $coins,
                    $this->sandboxIdempotencyKey($data['provider_transaction_id']), 'recharge_credit',
                    ['reference_type' => 'recharge_order', 'reference_id' => (int) $order->id,
                        'provider' => 'sandbox', 'provider_transaction_id' => $data['provider_transaction_id'],
                        'amount' => $amount, 'currency_code' => $currency],
                );
                DB::table('payment_transactions')->insert([
                    'recharge_order_id' => $order->id, 'provider' => 'sandbox',
                    'provider_transaction_id' => $data['provider_transaction_id'], 'provider_order_id' => $order->public_order_id,
                    'amount' => $amount, 'currency_code' => $currency, 'status' => 'captured',
                    'provider_payload' => json_encode(['event' => 'payment.succeeded', 'provider_transaction_id' => $data['provider_transaction_id']], JSON_THROW_ON_ERROR),
                    'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $order->forceFill(['status' => 'fulfilled', 'paid_at' => $now, 'fulfilled_at' => $now])->save();

                return ['order' => $order, 'duplicate' => false, 'wallet_transaction_id' => $walletTransaction->id];
            }, 3);

            return ApiResponse::success([
                'order_id' => $settlement['order']->public_order_id,
                'status' => 'fulfilled',
                'duplicate' => $settlement['duplicate'],
                'wallet_transaction_id' => $settlement['wallet_transaction_id'],
            ], $settlement['duplicate'] ? 'Duplicate signed sandbox settlement acknowledged' : 'Signed sandbox settlement recorded; no external money was moved');
        }

        DB::transaction(function () use ($data): void {
            $order = RechargeOrder::query()->where('public_order_id', $data['order_id'])->lockForUpdate()->firstOrFail();
            abort_if(in_array($order->status, ['paid', 'fulfilled'], true), 409, 'A settled order cannot be changed by this event.');
            $status = $data['event'] === 'payment.failed' ? 'failed' : 'expired';
            $order->forceFill(['status' => $status])->save();
            DB::table('payment_transactions')->where('recharge_order_id', $order->id)->where('provider', 'sandbox')->update([
                'status' => 'failed', 'verified_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
        });

        return ApiResponse::success(['accepted' => true], 'Verified sandbox status event recorded');
    }

    private function fixedAmount(string $amount): string
    {
        abort_unless(preg_match('/^\\d{1,10}(?:\\.\\d{1,2})?$/', $amount) === 1, 422, 'Invalid monetary amount.');
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (ltrim($whole, '0') ?: '0').'.'.str_pad($fraction, 2, '0');
    }

    private function sandboxIdempotencyKey(string $providerTransactionId): string
    {
        return 'sandbox:'.hash('sha256', $providerTransactionId);
    }

    /**
     * Update the specified resource in storage.
     */
    public function show(Request $request, string $publicOrderId): JsonResponse
    {
        $order = RechargeOrder::query()->where('public_order_id', $publicOrderId)->where('user_id', $request->user()->id)->firstOrFail();

        return ApiResponse::success([
            'order_id' => $order->public_order_id,
            'status' => $order->status,
            'coin_amount' => (int) $order->coin_amount,
            'bonus_coin_amount' => (int) $order->bonus_coin_amount,
            'price_amount' => $order->price_amount,
            'currency_code' => $order->currency_code,
            'created_at' => $order->created_at?->toISOString(),
        ]);
    }
}
