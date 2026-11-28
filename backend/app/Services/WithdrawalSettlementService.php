<?php

namespace App\Services;

use App\Models\AdminUser;
use Illuminate\Support\Facades\DB;

class WithdrawalSettlementService
{
    public function settle(AdminUser $admin, int $withdrawalId, string $settlementReference, string $adminNote, AuditLogger $auditLogger): int
    {
        return DB::transaction(function () use ($admin, $withdrawalId, $settlementReference, $adminNote, $auditLogger): int {
            $withdrawal = DB::table('withdrawal_requests')->where('id', $withdrawalId)->lockForUpdate()->first();
            abort_unless($withdrawal !== null, 404);
            abort_unless(in_array($withdrawal->status, ['approved', 'processing'], true), 409,
                'Only an approved or processing withdrawal can be settled.');
            abort_if(DB::table('host_withdrawals')->where('withdrawal_request_id', $withdrawalId)->exists(), 409,
                'This withdrawal already has a settlement record.');

            $wallet = DB::table('wallets')->where('id', $withdrawal->wallet_id)->lockForUpdate()->first();
            abort_unless($wallet !== null && $wallet->unit_code === $withdrawal->unit_code, 409,
                'The withdrawal wallet is unavailable.');
            $heldAmount = (int) DB::table('wallet_ledger_entries')->where('wallet_transaction_id', $withdrawal->wallet_transaction_id)
                ->where('wallet_id', $withdrawal->wallet_id)->sum('held_delta');
            abort_unless($heldAmount === (int) $withdrawal->coin_amount && (int) $wallet->held_balance >= $heldAmount, 409,
                'The original withdrawal hold does not match the requested amount.');
            abort_if(DB::table('host_withdrawals')->where('settlement_reference', $settlementReference)->exists(), 409,
                'This settlement reference has already been recorded.');

            $now = now('UTC');
            $transactionId = DB::table('wallet_transactions')->insertGetId([
                'actor_user_id' => null, 'actor_admin_user_id' => $admin->id,
                'idempotency_scope' => 'admin:'.$admin->id,
                'idempotency_key' => 'withdrawal-settlement:'.$withdrawalId,
                'operation_type' => 'withdrawal_settlement', 'unit_code' => $withdrawal->unit_code,
                'status' => 'posted', 'reference_type' => 'withdrawal', 'reference_id' => $withdrawalId,
                'request_hash' => hash('sha256', json_encode([
                    'withdrawal_id' => $withdrawalId, 'reference' => $settlementReference, 'note' => $adminNote,
                ], JSON_THROW_ON_ERROR), true),
                'metadata' => json_encode(['settlement_reference' => $settlementReference, 'admin_note' => $adminNote], JSON_THROW_ON_ERROR),
                'created_at' => $now, 'posted_at' => $now,
            ]);
            $heldAfter = (int) $wallet->held_balance - $heldAmount;
            DB::table('wallets')->where('id', $wallet->id)->update([
                'held_balance' => $heldAfter, 'version' => DB::raw('version + 1'), 'updated_at' => $now,
            ]);
            DB::table('wallet_ledger_entries')->insert([
                'wallet_transaction_id' => $transactionId, 'wallet_id' => $wallet->id, 'unit_code' => $wallet->unit_code,
                'line_number' => 1, 'available_delta' => 0, 'held_delta' => -$heldAmount,
                'available_balance_after' => $wallet->available_balance, 'held_balance_after' => $heldAfter,
                'entry_type' => 'withdrawal_settlement', 'created_at' => $now,
            ]);
            DB::table('host_withdrawals')->insert([
                'withdrawal_request_id' => $withdrawalId, 'host_user_id' => $withdrawal->user_id,
                'earnings_period_id' => null, 'earnings_coins' => $heldAmount,
                'settlement_reference' => $settlementReference, 'settled_at' => $now, 'created_at' => $now,
            ]);
            DB::table('withdrawal_requests')->where('id', $withdrawalId)->update([
                'status' => 'paid', 'paid_at' => $now, 'updated_at' => $now,
            ]);
            $auditLogger->record($admin, 'withdrawals.settled', 'withdrawal', $withdrawalId,
                ['status' => $withdrawal->status, 'coin_amount' => (int) $withdrawal->coin_amount],
                ['status' => 'paid', 'settlement_reference' => $settlementReference,
                    'wallet_transaction_id' => $transactionId, 'admin_note' => $adminNote]);

            return $transactionId;
        }, 3);
    }
}
