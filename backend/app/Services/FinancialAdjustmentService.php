<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\WalletTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class FinancialAdjustmentService
{
    public function create(
        AdminUser $admin,
        int $walletId,
        int $amount,
        string $direction,
        string $adjustmentType,
        string $reason,
        ?string $caseReference,
        string $idempotencyKey,
        AuditLogger $auditLogger,
    ): int {
        $scope = 'admin:'.$admin->id;
        $requestHash = hash('sha256', json_encode([
            'wallet_id' => $walletId, 'amount' => $amount, 'direction' => $direction,
            'adjustment_type' => $adjustmentType, 'reason' => $reason, 'case_reference' => $caseReference,
        ], JSON_THROW_ON_ERROR), true);

        try {
            return DB::transaction(function () use (
                $admin, $walletId, $amount, $direction, $adjustmentType, $reason, $caseReference,
                $idempotencyKey, $scope, $requestHash, $auditLogger,
            ): int {
                $existing = WalletTransaction::query()->where('idempotency_scope', $scope)
                    ->where('idempotency_key', $idempotencyKey)->first();
                if ($existing !== null) {
                    return $this->existingResult($existing, $requestHash);
                }

                $target = DB::table('wallets')->where('id', $walletId)->first();
                abort_unless($target !== null && $target->user_id !== null
                    && in_array($target->wallet_type, ['coins', 'host_earnings'], true)
                    && $target->unit_code === 'COIN' && $target->status === 'active', 422,
                    'Choose an active user coin or host earnings wallet.');
                $treasuryCode = (string) config('wallet.platform_treasury_account_code');
                DB::table('wallets')->insertOrIgnore([
                    'user_id' => null, 'account_code' => $treasuryCode, 'wallet_type' => 'platform_treasury',
                    'unit_code' => 'COIN', 'available_balance' => 0, 'held_balance' => 0,
                    'version' => 0, 'status' => 'active', 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
                ]);
                $treasury = DB::table('wallets')->where('account_code', $treasuryCode)->first();
                abort_unless($treasury !== null && $treasury->wallet_type === 'platform_treasury'
                    && $treasury->unit_code === 'COIN' && $treasury->status === 'active', 409,
                    'The platform treasury wallet is unavailable.');

                $deltas = $direction === 'credit'
                    ? [$walletId => $amount, (int) $treasury->id => -$amount]
                    : [$walletId => -$amount, (int) $treasury->id => $amount];
                ksort($deltas);
                $wallets = DB::table('wallets')->whereIn('id', array_keys($deltas))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                abort_unless($wallets->count() === 2, 409, 'An adjustment wallet could not be locked.');
                foreach ($deltas as $id => $delta) {
                    $wallet = $wallets->get($id);
                    abort_unless($wallet->status === 'active' && $wallet->unit_code === 'COIN', 409,
                        'An adjustment wallet is not available.');
                    if ((int) $id === $walletId) {
                        abort_unless($wallet->user_id !== null && in_array($wallet->wallet_type, ['coins', 'host_earnings'], true), 409,
                            'The selected wallet is no longer an eligible user wallet.');
                    }
                    if ((int) $wallet->available_balance + $delta < 0) {
                        abort(409, 'Insufficient available balance for this adjustment.');
                    }
                    abort_if((int) $wallet->available_balance + $delta > PHP_INT_MAX, 422,
                        'The adjustment exceeds the supported wallet balance.');
                }

                $now = now('UTC');
                $transactionId = DB::table('wallet_transactions')->insertGetId([
                    'actor_user_id' => null, 'actor_admin_user_id' => $admin->id,
                    'idempotency_scope' => $scope, 'idempotency_key' => $idempotencyKey,
                    'operation_type' => 'admin_adjustment', 'unit_code' => 'COIN', 'status' => 'posted',
                    'reference_type' => 'financial_adjustment', 'reference_id' => null,
                    'request_hash' => $requestHash,
                    'metadata' => json_encode(['wallet_id' => $walletId, 'amount' => $amount, 'direction' => $direction,
                        'adjustment_type' => $adjustmentType, 'reason' => $reason, 'case_reference' => $caseReference], JSON_THROW_ON_ERROR),
                    'created_at' => $now, 'posted_at' => $now,
                ]);
                foreach ($deltas as $line => $delta) {
                    $wallet = $wallets->get($line);
                    $balanceAfter = (int) $wallet->available_balance + $delta;
                    DB::table('wallets')->where('id', $wallet->id)->update([
                        'available_balance' => $balanceAfter, 'version' => DB::raw('version + 1'), 'updated_at' => $now,
                    ]);
                    DB::table('wallet_ledger_entries')->insert([
                        'wallet_transaction_id' => $transactionId, 'wallet_id' => $wallet->id,
                        'unit_code' => $wallet->unit_code, 'line_number' => $line === array_key_first($deltas) ? 1 : 2,
                        'available_delta' => $delta, 'held_delta' => 0, 'available_balance_after' => $balanceAfter,
                        'held_balance_after' => $wallet->held_balance, 'entry_type' => 'admin_adjustment', 'created_at' => $now,
                    ]);
                }
                $adjustmentId = DB::table('financial_adjustments')->insertGetId([
                    'wallet_id' => $walletId, 'wallet_transaction_id' => $transactionId, 'admin_user_id' => $admin->id,
                    'adjustment_type' => $adjustmentType, 'amount' => $amount, 'direction' => $direction,
                    'reason' => $reason, 'case_reference' => $caseReference, 'created_at' => $now,
                ]);
                $auditLogger->record($admin, 'financial_adjustments.created', 'financial_adjustment', $adjustmentId, null, [
                    'wallet_id' => $walletId, 'amount' => $amount, 'direction' => $direction,
                    'adjustment_type' => $adjustmentType, 'case_reference' => $caseReference,
                    'wallet_transaction_id' => $transactionId,
                ]);

                return $transactionId;
            }, 3);
        } catch (QueryException $exception) {
            $existing = WalletTransaction::query()->where('idempotency_scope', $scope)
                ->where('idempotency_key', $idempotencyKey)->first();
            if ($existing === null) {
                throw $exception;
            }

            return $this->existingResult($existing, $requestHash);
        }
    }

    private function existingResult(WalletTransaction $existing, string $requestHash): int
    {
        if (! is_string($existing->request_hash) || ! hash_equals($existing->request_hash, $requestHash)) {
            abort(409, 'This idempotency key has already been used for a different adjustment.');
        }

        return (int) $existing->id;
    }
}
