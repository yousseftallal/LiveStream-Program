<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PlatformSettings;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class WithdrawalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $withdrawals = DB::table('withdrawal_requests')->where('user_id', $request->user()->id)->orderByDesc('id')
            ->paginate(min(50, max(1, $request->integer('per_page', 20))));

        $data = collect($withdrawals->items())->map(fn (object $withdrawal): array => $this->formatRequest($withdrawal));

        return ApiResponse::success($data, meta: ApiResponse::pagination($withdrawals));
    }

    public function store(Request $request, WalletService $walletService, WithdrawalService $withdrawalService, PlatformSettings $platformSettings): JsonResponse
    {
        $data = $request->validate([
            'withdrawal_method_id' => ['required', 'integer'],
            'coin_amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'idempotency_key' => ['required', 'string', 'min:12', 'max:128'],
        ]);
        $hostProfile = DB::table('host_profiles')->where('user_id', $request->user()->id)->where('host_status', 'active')->first();
        abort_unless($hostProfile !== null, 403, 'An approved active host profile is required.');
        abort_if((int) $data['coin_amount'] < (int) $hostProfile->payout_minimum_coins, 422, 'The request is below the host payout minimum.');
        $method = DB::table('withdrawal_methods')->where('id', $data['withdrawal_method_id'])->where('user_id', $request->user()->id)
            ->where('status', 'verified')->whereNull('deleted_at')->first();
        abort_unless($method !== null, 422, 'Choose a verified payout method.');
        $fiatPerCoin = $platformSettings->withdrawalFiatPerCoin();
        $currencyCode = $platformSettings->withdrawalCurrencyCode();
        abort_unless(is_string($fiatPerCoin) && $fiatPerCoin !== '' && preg_match('/^[A-Z]{3}$/', $currencyCode) === 1, 503, 'Withdrawal conversion is not configured.');

        try {
            $quote = $withdrawalService->quote((int) $data['coin_amount'], $fiatPerCoin);
        } catch (InvalidArgumentException) {
            abort(503, 'Withdrawal conversion is not configured correctly.');
        }

        $wallet = DB::table('wallets')->where('user_id', $request->user()->id)->where('wallet_type', 'host_earnings')->where('unit_code', 'COIN')->where('status', 'active')->first();
        abort_unless($wallet !== null, 409, 'Host earnings wallet is unavailable.');
        $metadata = [
            'reference_type' => 'withdrawal',
            'withdrawal_method_id' => (int) $method->id,
            'coin_amount' => (int) $data['coin_amount'],
        ];

        $result = DB::transaction(function () use ($request, $walletService, $wallet, $data, $metadata, $method, $quote, $currencyCode): array {
            $transaction = $walletService->placeHold(
                $request->user(),
                (int) $wallet->id,
                (int) $data['coin_amount'],
                $data['idempotency_key'],
                'withdrawal_hold',
                $metadata,
            );
            $existing = DB::table('withdrawal_requests')->where('wallet_transaction_id', $transaction->id)->first();

            if ($existing !== null) {
                return ['request' => $existing, 'created' => false];
            }

            $now = now('UTC');
            $requestId = DB::table('withdrawal_requests')->insertGetId([
                'user_id' => $request->user()->id,
                'wallet_id' => $wallet->id,
                'wallet_type' => $wallet->wallet_type,
                'unit_code' => $wallet->unit_code,
                'withdrawal_method_id' => $method->id,
                'public_request_id' => (string) Str::ulid(),
                'coin_amount' => (int) $data['coin_amount'],
                'fiat_amount' => $quote['amount'],
                'currency_code' => $currencyCode,
                'exchange_rate' => $quote['exchange_rate'],
                'fee_amount' => '0.00',
                'status' => 'requested',
                'wallet_transaction_id' => $transaction->id,
                'reviewed_by' => null,
                'review_note' => null,
                'requested_at' => $now,
                'reviewed_at' => null,
                'paid_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return ['request' => DB::table('withdrawal_requests')->where('id', $requestId)->first(), 'created' => true];
        }, 3);

        return ApiResponse::success(
            $this->formatRequest($result['request']),
            $result['created'] ? 'Withdrawal requested; funds are held pending review' : 'Existing withdrawal request returned',
            $result['created'] ? 201 : 200,
        );
    }

    /** @return array<string, mixed> */
    private function formatRequest(object $withdrawal): array
    {
        return [
            'id' => (int) $withdrawal->id,
            'public_request_id' => $withdrawal->public_request_id,
            'coin_amount' => (int) $withdrawal->coin_amount,
            'fiat_amount' => $this->fixedDecimal($withdrawal->fiat_amount, 2),
            'currency_code' => $withdrawal->currency_code,
            'exchange_rate' => $this->fixedDecimal($withdrawal->exchange_rate, 8),
            'fee_amount' => $this->fixedDecimal($withdrawal->fee_amount, 2),
            'status' => $withdrawal->status,
            'requested_at' => $withdrawal->requested_at,
            'reviewed_at' => $withdrawal->reviewed_at,
            'paid_at' => $withdrawal->paid_at,
            'review_note' => $withdrawal->review_note,
        ];
    }

    private function fixedDecimal(mixed $value, int $scale): string
    {
        $decimal = (string) $value;
        [$integer, $fraction] = array_pad(explode('.', $decimal, 2), 2, '');

        return $integer.'.'.str_pad(substr($fraction, 0, $scale), $scale, '0');
    }
}
