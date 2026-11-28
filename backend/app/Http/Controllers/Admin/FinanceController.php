<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\FinancialAdjustmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['pending', 'authorized', 'captured', 'failed', 'refunded', 'disputed'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'wallet_q' => ['nullable', 'string', 'max:120'],
        ]);
        $totals = [
            'wallets' => DB::table('wallets')->count(),
            'ledger_entries' => DB::table('wallet_ledger_entries')->count(),
            'recharge_orders' => DB::table('recharge_orders')->count(),
            'captured_payments' => DB::table('payment_transactions')->where('status', 'captured')->count(),
            'pending_withdrawals' => DB::table('withdrawal_requests')->whereIn('status', ['requested', 'under_review'])->count(),
        ];
        $ledgerQuery = DB::table('wallet_ledger_entries')->join('wallet_transactions', 'wallet_transactions.id', '=', 'wallet_ledger_entries.wallet_transaction_id')
            ->leftJoin('users', 'users.id', '=', 'wallet_transactions.actor_user_id')->orderByDesc('wallet_ledger_entries.id');
        $paymentsQuery = DB::table('payment_transactions')->join('recharge_orders', 'recharge_orders.id', '=', 'payment_transactions.recharge_order_id')
            ->join('users', 'users.id', '=', 'recharge_orders.user_id')->orderByDesc('payment_transactions.id');
        if (isset($filters['q']) && $filters['q'] !== '') {
            $term = '%'.addcslashes($filters['q'], '%_\\').'%';
            $ledgerQuery->where(static function ($query) use ($term): void {
                $query->where('users.username', 'like', $term)
                    ->orWhere('wallet_ledger_entries.wallet_id', 'like', $term)
                    ->orWhere('wallet_transactions.id', 'like', $term)
                    ->orWhere('wallet_transactions.operation_type', 'like', $term);
            });
            $paymentsQuery->where(static function ($query) use ($term): void {
                $query->where('users.username', 'like', $term)
                    ->orWhere('recharge_orders.public_order_id', 'like', $term)
                    ->orWhere('payment_transactions.provider_transaction_id', 'like', $term)
                    ->orWhere('payment_transactions.provider_order_id', 'like', $term);
            });
        }
        if (isset($filters['status'])) {
            $paymentsQuery->where('payment_transactions.status', $filters['status']);
        }
        foreach (['from' => '>=', 'to' => '<='] as $field => $operator) {
            if (isset($filters[$field])) {
                $ledgerQuery->whereDate('wallet_ledger_entries.created_at', $operator, $filters[$field]);
                $paymentsQuery->whereDate('payment_transactions.created_at', $operator, $filters[$field]);
            }
        }
        $ledger = $ledgerQuery->select(['wallet_ledger_entries.*', 'wallet_transactions.id AS transaction_id',
            'wallet_transactions.operation_type', 'wallet_transactions.status', 'users.username'])
            ->paginate(25, ['*'], 'ledger_page')->withQueryString();
        $payments = $paymentsQuery->select(['payment_transactions.id', 'payment_transactions.recharge_order_id',
            'payment_transactions.provider', 'payment_transactions.amount', 'payment_transactions.currency_code',
            'payment_transactions.status', 'payment_transactions.created_at', 'recharge_orders.public_order_id',
            'recharge_orders.user_id', 'users.username'])
            ->paginate(15, ['*'], 'payments_page')->withQueryString();
        $walletQuery = DB::table('wallets')->join('users', 'users.id', '=', 'wallets.user_id')
            ->whereIn('wallets.wallet_type', ['coins', 'host_earnings'])->where('wallets.status', 'active')
            ->orderByDesc('wallets.id');
        if (isset($filters['wallet_q']) && $filters['wallet_q'] !== '') {
            $term = '%'.addcslashes($filters['wallet_q'], '%_\\').'%';
            $walletQuery->where(static function ($query) use ($term): void {
                $query->where('users.username', 'like', $term)->orWhere('wallets.id', 'like', $term);
            });
        }
        $wallets = $walletQuery->paginate(25, ['wallets.id', 'wallets.wallet_type', 'wallets.available_balance', 'wallets.held_balance',
            'wallets.unit_code', 'users.username'], 'wallets_page')->withQueryString();
        $adjustments = DB::table('financial_adjustments')->join('wallets', 'wallets.id', '=', 'financial_adjustments.wallet_id')
            ->leftJoin('users', 'users.id', '=', 'wallets.user_id')->leftJoin('admin_users', 'admin_users.id', '=', 'financial_adjustments.admin_user_id')
            ->orderByDesc('financial_adjustments.id')->limit(15)
            ->get(['financial_adjustments.*', 'users.username', 'admin_users.name AS admin_name']);
        $packages = DB::table('coin_packages')->orderBy('sort_order')->orderBy('id')->get();

        return view('admin.finance.index', compact('totals', 'ledger', 'payments', 'wallets', 'adjustments', 'packages', 'filters'));
    }

    public function payment(int $paymentId): View
    {
        $payment = DB::table('payment_transactions')->join('recharge_orders', 'recharge_orders.id', '=', 'payment_transactions.recharge_order_id')
            ->join('users', 'users.id', '=', 'recharge_orders.user_id')->where('payment_transactions.id', $paymentId)
            ->first(['payment_transactions.id', 'payment_transactions.recharge_order_id', 'payment_transactions.provider',
                'payment_transactions.provider_transaction_id', 'payment_transactions.provider_order_id', 'payment_transactions.amount',
                'payment_transactions.currency_code', 'payment_transactions.status', 'payment_transactions.verified_at',
                'payment_transactions.created_at', 'recharge_orders.public_order_id', 'recharge_orders.user_id',
                'recharge_orders.coin_amount', 'recharge_orders.bonus_coin_amount', 'recharge_orders.price_amount AS order_price_amount',
                'recharge_orders.currency_code AS order_currency_code', 'recharge_orders.status AS order_status',
                'recharge_orders.paid_at', 'recharge_orders.fulfilled_at', 'users.username']);
        abort_unless($payment !== null, 404);
        $walletTransaction = DB::table('wallet_transactions')->where('reference_type', 'recharge_order')
            ->where('reference_id', $payment->recharge_order_id)->where('operation_type', 'recharge_credit')->first();
        $ledger = $walletTransaction === null ? collect() : DB::table('wallet_ledger_entries')->join('wallets', 'wallets.id', '=', 'wallet_ledger_entries.wallet_id')
            ->where('wallet_ledger_entries.wallet_transaction_id', $walletTransaction->id)
            ->orderBy('wallet_ledger_entries.line_number')->get(['wallet_ledger_entries.*', 'wallets.wallet_type', 'wallets.user_id']);

        return view('admin.finance.payment', compact('payment', 'walletTransaction', 'ledger'));
    }

    public function transaction(int $transactionId): View
    {
        $transaction = DB::table('wallet_transactions')->leftJoin('users', 'users.id', '=', 'wallet_transactions.actor_user_id')
            ->leftJoin('admin_users', 'admin_users.id', '=', 'wallet_transactions.actor_admin_user_id')
            ->where('wallet_transactions.id', $transactionId)->first([
                'wallet_transactions.*', 'users.username AS actor_username', 'admin_users.name AS actor_admin_name',
            ]);
        abort_unless($transaction !== null, 404);
        $ledger = DB::table('wallet_ledger_entries')->join('wallets', 'wallets.id', '=', 'wallet_ledger_entries.wallet_id')
            ->leftJoin('users', 'users.id', '=', 'wallets.user_id')->where('wallet_ledger_entries.wallet_transaction_id', $transactionId)
            ->orderBy('wallet_ledger_entries.line_number')->get([
                'wallet_ledger_entries.*', 'wallets.wallet_type', 'wallets.account_code', 'wallets.user_id', 'users.username',
            ]);

        return view('admin.finance.transaction', compact('transaction', 'ledger'));
    }

    public function storePackage(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:48', 'alpha_dash:ascii', 'unique:coin_packages,code'],
            'display_name' => ['required', 'string', 'max:100'],
            'coin_amount' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'bonus_coin_amount' => ['required', 'integer', 'min:0', 'max:1000000000000'],
            'price_amount' => ['required', 'regex:/^\\d{1,10}(?:\\.\\d{1,2})?$/'],
            'currency_code' => ['required', 'regex:/^[A-Za-z]{3}$/'],
            'store_product_id' => ['nullable', 'string', 'max:191', 'unique:coin_packages,store_product_id'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $auditLogger, $data): void {
            $packageId = DB::table('coin_packages')->insertGetId([
                'code' => $data['code'], 'display_name' => trim($data['display_name']), 'coin_amount' => $data['coin_amount'],
                'bonus_coin_amount' => $data['bonus_coin_amount'], 'price_amount' => $data['price_amount'],
                'currency_code' => strtoupper($data['currency_code']), 'store_product_id' => isset($data['store_product_id']) ? trim($data['store_product_id']) : null,
                'sort_order' => $data['sort_order'], 'is_active' => $request->boolean('is_active'), 'available_from' => null,
                'available_until' => null, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            $auditLogger->record($request->user('admin'), 'coin_packages.created', 'coin_package', $packageId, null, $data);
        }, 3);

        return back()->with('status', 'Recharge package created. Existing orders retain their stored price and coin snapshots.');
    }

    public function updatePackage(Request $request, int $packageId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:100'],
            'coin_amount' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'bonus_coin_amount' => ['required', 'integer', 'min:0', 'max:1000000000000'],
            'price_amount' => ['required', 'regex:/^\\d{1,10}(?:\\.\\d{1,2})?$/'],
            'currency_code' => ['required', 'regex:/^[A-Za-z]{3}$/'],
            'store_product_id' => ['nullable', 'string', 'max:191', Rule::unique('coin_packages', 'store_product_id')->ignore($packageId)],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['required', 'boolean'],
        ]);
        $after = [
            'display_name' => trim($data['display_name']), 'coin_amount' => $data['coin_amount'],
            'bonus_coin_amount' => $data['bonus_coin_amount'], 'price_amount' => $data['price_amount'],
            'currency_code' => strtoupper($data['currency_code']),
            'store_product_id' => isset($data['store_product_id']) ? trim($data['store_product_id']) : null,
            'sort_order' => $data['sort_order'], 'is_active' => (bool) $data['is_active'], 'updated_at' => now('UTC'),
        ];
        DB::transaction(function () use ($request, $packageId, $auditLogger, $after): void {
            $package = DB::table('coin_packages')->where('id', $packageId)->lockForUpdate()->first();
            abort_unless($package !== null, 404);
            DB::table('coin_packages')->where('id', $packageId)->update($after);
            $auditLogger->record($request->user('admin'), 'coin_packages.updated', 'coin_package', $packageId,
                ['display_name' => $package->display_name, 'coin_amount' => (int) $package->coin_amount,
                    'bonus_coin_amount' => (int) $package->bonus_coin_amount, 'price_amount' => $package->price_amount,
                    'currency_code' => $package->currency_code, 'is_active' => (bool) $package->is_active], $after);
        }, 3);

        return back()->with('status', 'Recharge package updated. Existing order snapshots are unchanged.');
    }

    public function adjust(Request $request, FinancialAdjustmentService $adjustmentService, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'wallet_id' => ['required', 'integer', 'exists:wallets,id'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'direction' => ['required', Rule::in(['credit', 'debit'])],
            'adjustment_type' => ['required', Rule::in(['correction', 'reversal', 'chargeback', 'support_case', 'other'])],
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
            'case_reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['required', 'string', 'min:12', 'max:128'],
        ]);
        $adjustmentService->create($request->user('admin'), (int) $data['wallet_id'], (int) $data['amount'],
            $data['direction'], $data['adjustment_type'], trim($data['reason']), isset($data['case_reference']) ? trim($data['case_reference']) : null,
            $data['idempotency_key'], $auditLogger);

        return back()->with('status', 'Balanced, audited wallet adjustment posted to the immutable ledger.');
    }
}
