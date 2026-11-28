<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WalletController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function show(Request $request): JsonResponse
    {
        $wallets = DB::table('wallets')->where('user_id', $request->user()->id)->where('status', 'active')->get(['id', 'wallet_type', 'unit_code', 'available_balance', 'held_balance', 'updated_at']);

        return ApiResponse::success($wallets);
    }

    /**
     * Display the specified resource.
     */
    public function transactions(Request $request): JsonResponse
    {
        $walletIds = DB::table('wallets')->where('user_id', $request->user()->id)->pluck('id');
        $entries = DB::table('wallet_ledger_entries')->join('wallet_transactions', 'wallet_transactions.id', '=', 'wallet_ledger_entries.wallet_transaction_id')
            ->whereIn('wallet_ledger_entries.wallet_id', $walletIds)
            ->orderByDesc('wallet_ledger_entries.id')
            ->paginate(min(50, max(1, $request->integer('per_page', 20))), [
                'wallet_ledger_entries.id', 'wallet_ledger_entries.wallet_id', 'wallet_ledger_entries.unit_code', 'wallet_ledger_entries.available_delta',
                'wallet_ledger_entries.held_delta', 'wallet_ledger_entries.available_balance_after', 'wallet_ledger_entries.entry_type',
                'wallet_ledger_entries.created_at', 'wallet_transactions.operation_type', 'wallet_transactions.status', 'wallet_transactions.reference_type',
            ]);

        return ApiResponse::success($entries->items(), meta: ApiResponse::pagination($entries));
    }
}
