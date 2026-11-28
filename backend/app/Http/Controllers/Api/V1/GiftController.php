<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\LiveRoomGiftSent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SendGiftRequest;
use App\Models\Gift;
use App\Models\GiftTransaction;
use App\Services\FeatureFlags;
use App\Services\NotificationService;
use App\Services\PlatformSettings;
use App\Services\WalletService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class GiftController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(FeatureFlags $features): JsonResponse
    {
        abort_unless($features->enabled('gifts'), 503, 'Gifts are temporarily unavailable.');

        return ApiResponse::success(Gift::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(['id', 'category_id', 'code', 'name', 'icon_url', 'price_coins']));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function send(SendGiftRequest $request, WalletService $walletService, NotificationService $notificationService, PlatformSettings $platformSettings, FeatureFlags $features): JsonResponse
    {
        abort_unless($features->enabled('gifts'), 503, 'Gifts are temporarily unavailable.');
        $data = $request->validated();
        $gift = Gift::query()->whereKey($data['gift_id'])->where('is_active', true)->firstOrFail();
        abort_if((int) $data['receiver_user_id'] === (int) $request->user()->id, 422, 'You cannot send a gift to your own account.');
        $recipientWallet = DB::table('wallets')->where('user_id', $data['receiver_user_id'])->where('wallet_type', 'host_earnings')->where('unit_code', 'COIN')->where('status', 'active')->first();
        $senderWallet = DB::table('wallets')->where('user_id', $request->user()->id)->where('wallet_type', 'coins')->where('unit_code', 'COIN')->where('status', 'active')->first();
        $treasuryWallet = DB::table('wallets')->where('account_code', config('wallet.platform_treasury_account_code'))->where('wallet_type', 'platform_treasury')->where('unit_code', 'COIN')->where('status', 'active')->first();
        abort_if($senderWallet === null || $recipientWallet === null || $treasuryWallet === null, 503, 'Wallets for this transfer are not configured.');

        $quantity = (int) ($data['quantity'] ?? 1);
        $unitPrice = (int) $gift->price_coins;
        abort_if($unitPrice > intdiv(PHP_INT_MAX, $quantity), 422, 'The gift total is too large.');
        $total = $unitPrice * $quantity;
        $hostProfile = DB::table('host_profiles')->where('user_id', $data['receiver_user_id'])->where('host_status', 'active')->first(['revenue_share_bps', 'agency_id']);
        $shareBps = (int) ($hostProfile->revenue_share_bps ?? ((int) config('streaming.host_share_percent') * 100));
        abort_if($shareBps < 0 || $shareBps > 10000, 500, 'Host revenue share configuration is invalid.');
        $hostPool = intdiv($total, 10000) * $shareBps + intdiv(($total % 10000) * $shareBps, 10000);
        $agencyId = $this->activeAgencyId((int) $data['receiver_user_id'], $hostProfile?->agency_id);
        $commissionBps = $agencyId === null ? 0 : $platformSettings->agencyCommissionBps();
        abort_if($commissionBps < 0 || $commissionBps > 10000, 500, 'Agency commission configuration is invalid.');
        $agencyCommission = intdiv($hostPool, 10000) * $commissionBps + intdiv(($hostPool % 10000) * $commissionBps, 10000);
        $hostEarning = $hostPool - $agencyCommission;
        $platformRevenue = $total - $hostPool;
        $agencyWallet = $agencyId === null || $agencyCommission === 0
            ? null
            : DB::table('wallets')->where('account_code', 'agency:'.$agencyId)->where('wallet_type', 'agency_earnings')->where('unit_code', 'COIN')->where('status', 'active')->first();
        abort_if($agencyCommission > 0 && $agencyWallet === null, 503, 'The active agency earnings wallet is not configured.');
        $deltas = array_filter([
            (int) $senderWallet->id => -$total,
            (int) $recipientWallet->id => $hostEarning,
            $agencyWallet === null ? 0 : (int) $agencyWallet->id => $agencyCommission,
            (int) $treasuryWallet->id => $platformRevenue,
        ], static fn (int $delta): bool => $delta !== 0);

        $result = DB::transaction(function () use ($request, $walletService, $data, $gift, $quantity, $unitPrice, $total, $hostEarning, $agencyCommission, $commissionBps, $agencyId, $platformRevenue, $deltas): array {
            $walletTransaction = $walletService->postTransfer($request->user(), $deltas, $data['idempotency_key'], 'gift_send', [
                'reference_type' => 'gift', 'reference_id' => (int) $gift->id,
                'receiver_user_id' => (int) $data['receiver_user_id'], 'room_id' => isset($data['room_id']) ? (int) $data['room_id'] : null,
                'quantity' => $quantity,
            ]);
            $existing = GiftTransaction::query()->where('wallet_transaction_id', $walletTransaction->id)->first();

            if ($existing !== null) {
                return ['transaction' => $existing, 'created' => false];
            }

            $giftId = DB::table('gift_transactions')->insertGetId([
                'gift_batch_id' => null, 'gift_id' => $gift->id, 'sender_user_id' => $request->user()->id,
                'receiver_user_id' => $data['receiver_user_id'], 'room_id' => $data['room_id'] ?? null,
                'wallet_transaction_id' => $walletTransaction->id, 'quantity' => $quantity, 'unit_price_coins' => $unitPrice,
                'total_price_coins' => $total, 'host_earning_coins' => $hostEarning,
                'agency_commission_coins' => $agencyCommission, 'platform_revenue_coins' => $platformRevenue,
                'created_at' => now('UTC'),
            ]);

            $giftTransaction = GiftTransaction::query()->findOrFail($giftId);
            $hostEarningId = DB::table('host_earnings')->insertGetId([
                'host_user_id' => $data['receiver_user_id'],
                'agency_id' => $agencyId,
                'wallet_transaction_id' => $walletTransaction->id,
                'source_type' => 'gift',
                'source_id' => $giftTransaction->id,
                'gross_coins' => $total,
                'host_coins' => $hostEarning,
                'agency_coins' => $agencyCommission,
                'platform_coins' => $platformRevenue,
                'earned_at' => now('UTC'),
                'earnings_period_id' => null,
            ]);

            if ($agencyId !== null && $agencyCommission > 0) {
                DB::table('agency_commissions')->insert([
                    'agency_id' => $agencyId,
                    'host_user_id' => $data['receiver_user_id'],
                    'host_earning_id' => $hostEarningId,
                    'wallet_transaction_id' => $walletTransaction->id,
                    'commission_bps' => $commissionBps,
                    'amount_coins' => $agencyCommission,
                    'created_at' => now('UTC'),
                ]);
            }

            DB::table('gift_events')->insert([
                'gift_transaction_id' => $giftTransaction->id,
                'room_id' => $data['room_id'] ?? null,
                'recipient_user_id' => $data['receiver_user_id'],
                'animation_id' => $gift->animation_id,
                'event_payload' => json_encode([
                    'gift_id' => $gift->id,
                    'gift_name' => $gift->name,
                    'quantity' => $quantity,
                    'total_coin_cost' => $total,
                    'host_earning_coins' => $hostEarning,
                ], JSON_THROW_ON_ERROR),
                'created_at' => now('UTC'),
            ]);

            if (isset($data['room_id'])) {
                $battle = DB::table('pk_participants')->join('pk_battles', 'pk_battles.id', '=', 'pk_participants.battle_id')
                    ->where('pk_participants.room_id', $data['room_id'])
                    ->where('pk_participants.user_id', $data['receiver_user_id'])
                    ->where('pk_battles.status', 'active')
                    ->first(['pk_participants.battle_id']);

                if ($battle !== null) {
                    DB::table('pk_scores')->where('battle_id', $battle->battle_id)->where('user_id', $data['receiver_user_id'])->update([
                        'score' => DB::raw('score + '.$total),
                        'gift_coin_value' => DB::raw('gift_coin_value + '.$total),
                        'updated_at' => now('UTC'),
                    ]);
                    DB::table('pk_events')->insert([
                        'battle_id' => $battle->battle_id,
                        'actor_user_id' => $request->user()->id,
                        'event_type' => 'gift_score',
                        'score_delta' => $total,
                        'payload' => json_encode(['gift_transaction_id' => $giftTransaction->id, 'recipient_user_id' => $data['receiver_user_id']], JSON_THROW_ON_ERROR),
                        'occurred_at' => now('UTC'),
                    ]);
                }
            }

            return ['transaction' => $giftTransaction, 'created' => true];
        }, 3);
        $giftTransaction = $result['transaction'];

        if ($result['created']) {
            $notificationService->sendToUser((int) $data['receiver_user_id'], 'gift_received', 'You received a gift', $gift->name.' × '.$quantity, [
                'gift_transaction_id' => (int) $giftTransaction->id,
                'sender_user_id' => (int) $request->user()->id,
                'room_id' => isset($data['room_id']) ? (int) $data['room_id'] : null,
            ]);

            if (isset($data['room_id'])) {
                event(new LiveRoomGiftSent((int) $data['room_id'], [
                    'gift_transaction_id' => (int) $giftTransaction->id,
                    'gift_id' => (int) $gift->id,
                    'sender_user_id' => (int) $request->user()->id,
                    'receiver_user_id' => (int) $data['receiver_user_id'],
                    'quantity' => $quantity,
                    'coin_cost' => $total,
                ]));
            }
        }

        return ApiResponse::success([
            'gift_transaction_id' => $giftTransaction->id,
            'wallet_transaction_id' => $giftTransaction->wallet_transaction_id,
            'gift_id' => $giftTransaction->gift_id,
            'quantity' => (int) $giftTransaction->quantity,
            'total_coin_cost' => (int) $giftTransaction->total_price_coins,
            'host_earning_coins' => (int) $giftTransaction->host_earning_coins,
            'agency_commission_coins' => (int) $giftTransaction->agency_commission_coins,
            'platform_revenue_coins' => (int) $giftTransaction->platform_revenue_coins,
        ], 'Gift sent', 201);
    }

    private function activeAgencyId(int $hostUserId, ?int $agencyId): ?int
    {
        if ($agencyId === null) {
            return null;
        }

        $isActiveMember = DB::table('agencies')->join('agency_members', 'agency_members.agency_id', '=', 'agencies.id')
            ->where('agencies.id', $agencyId)->where('agencies.status', 'active')->whereNull('agencies.deleted_at')
            ->where('agency_members.user_id', $hostUserId)->where('agency_members.status', 'active')->exists();

        return $isActiveMember ? $agencyId : null;
    }
}
