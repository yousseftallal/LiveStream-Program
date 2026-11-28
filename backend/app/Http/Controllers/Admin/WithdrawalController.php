<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WithdrawalSettlementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WithdrawalController extends Controller
{
    public function index(): View
    {
        $withdrawals = DB::table('withdrawal_requests')->join('users', 'users.id', '=', 'withdrawal_requests.user_id')
            ->orderByRaw("CASE WHEN withdrawal_requests.status IN ('requested','under_review') THEN 0 ELSE 1 END")
            ->orderByDesc('withdrawal_requests.id')->paginate(25);

        return view('admin.withdrawals.index', compact('withdrawals'));
    }

    public function review(Request $request, int $withdrawalId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'review_note' => ['required', 'string', 'max:1000']]);
        $result = DB::transaction(function () use ($request, $data, $withdrawalId, $auditLogger): string {
            $withdrawal = DB::table('withdrawal_requests')->where('id', $withdrawalId)->lockForUpdate()->first();
            abort_unless($withdrawal !== null, 404);
            abort_unless(in_array($withdrawal->status, ['requested', 'under_review'], true), 409, 'This withdrawal has already been reviewed.');
            $status = $data['decision'];

            if ($status === 'rejected') {
                $wallet = DB::table('wallets')->where('id', $withdrawal->wallet_id)->lockForUpdate()->first();
                abort_unless($wallet !== null && $wallet->unit_code === $withdrawal->unit_code, 409, 'The withdrawal wallet is unavailable.');
                $heldAmount = (int) DB::table('wallet_ledger_entries')->where('wallet_transaction_id', $withdrawal->wallet_transaction_id)
                    ->where('wallet_id', $withdrawal->wallet_id)->sum('held_delta');
                abort_unless($heldAmount === (int) $withdrawal->coin_amount && (int) $wallet->held_balance >= $heldAmount, 409, 'The original hold does not match the withdrawal amount.');
                $now = now('UTC');
                $requestHash = hash('sha256', 'withdrawal-release:'.$withdrawalId.':'.$withdrawal->wallet_transaction_id, true);
                $releaseId = DB::table('wallet_transactions')->insertGetId([
                    'actor_user_id' => null, 'actor_admin_user_id' => $request->user('admin')->id,
                    'idempotency_scope' => 'admin:'.$request->user('admin')->id,
                    'idempotency_key' => 'withdrawal-release:'.$withdrawalId,
                    'operation_type' => 'withdrawal_release', 'unit_code' => $withdrawal->unit_code,
                    'status' => 'posted', 'reference_type' => 'withdrawal', 'reference_id' => $withdrawalId,
                    'request_hash' => $requestHash, 'reversal_of_transaction_id' => $withdrawal->wallet_transaction_id,
                    'metadata' => json_encode(['reason' => $data['review_note']], JSON_THROW_ON_ERROR),
                    'created_at' => $now, 'posted_at' => $now,
                ]);
                $newAvailable = (int) $wallet->available_balance + $heldAmount;
                $newHeld = (int) $wallet->held_balance - $heldAmount;
                DB::table('wallets')->where('id', $wallet->id)->update([
                    'available_balance' => $newAvailable, 'held_balance' => $newHeld,
                    'version' => DB::raw('version + 1'), 'updated_at' => $now,
                ]);
                DB::table('wallet_ledger_entries')->insert([
                    'wallet_transaction_id' => $releaseId, 'wallet_id' => $wallet->id, 'unit_code' => $wallet->unit_code,
                    'line_number' => 1, 'available_delta' => $heldAmount, 'held_delta' => -$heldAmount,
                    'available_balance_after' => $newAvailable, 'held_balance_after' => $newHeld,
                    'entry_type' => 'withdrawal_release', 'created_at' => $now,
                ]);
            }

            DB::table('withdrawal_requests')->where('id', $withdrawalId)->update([
                'status' => $status, 'reviewed_by' => $request->user('admin')->id, 'review_note' => $data['review_note'],
                'reviewed_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            $auditLogger->record($request->user('admin'), 'withdrawals.reviewed', 'withdrawal', $withdrawalId,
                ['status' => $withdrawal->status], ['status' => $status, 'review_note' => $data['review_note']]);

            return $status;
        }, 3);

        return back()->with('status', 'Withdrawal marked '.$result.'. A rejected request has been returned to the available wallet balance. Approved requests still require verified payout settlement.');
    }

    public function settle(Request $request, int $withdrawalId, WithdrawalSettlementService $settlementService, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'settlement_reference' => ['required', 'string', 'min:4', 'max:191'],
            'admin_note' => ['required', 'string', 'max:1000'],
        ]);

        $settlementService->settle($request->user('admin'), $withdrawalId,
            trim($data['settlement_reference']), trim($data['admin_note']), $auditLogger);

        return back()->with('status', 'Payout settlement reference recorded and held coins cleared from the host wallet.');
    }
}
