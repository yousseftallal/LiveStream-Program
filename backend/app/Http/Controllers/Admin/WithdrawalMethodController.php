<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WithdrawalMethodController extends Controller
{
    public function index(): View
    {
        $methods = DB::table('withdrawal_methods')->join('users', 'users.id', '=', 'withdrawal_methods.user_id')
            ->whereNull('withdrawal_methods.deleted_at')
            ->orderByRaw("CASE WHEN withdrawal_methods.status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('withdrawal_methods.id')
            ->select([
                'withdrawal_methods.id', 'withdrawal_methods.user_id', 'withdrawal_methods.method_type',
                'withdrawal_methods.provider', 'withdrawal_methods.account_holder_name', 'withdrawal_methods.is_default',
                'withdrawal_methods.status', 'withdrawal_methods.created_at', 'users.username',
            ])->paginate(25);

        return view('admin.withdrawal-methods.index', compact('methods'));
    }

    public function review(Request $request, int $methodId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:verified,rejected'], 'review_note' => ['required', 'string', 'max:1000']]);

        DB::transaction(function () use ($request, $methodId, $data, $auditLogger): void {
            $method = DB::table('withdrawal_methods')->where('id', $methodId)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($method !== null, 404);
            abort_unless($method->status === 'pending', 409, 'This payout method has already been reviewed.');
            $now = now('UTC');

            DB::table('withdrawal_methods')->where('id', $methodId)->update([
                'status' => $data['decision'],
                'verified_at' => $data['decision'] === 'verified' ? $now : null,
                'is_default' => $data['decision'] === 'verified' ? $method->is_default : false,
                'updated_at' => $now,
            ]);
            $auditLogger->record($request->user('admin'), 'withdrawal_methods.reviewed', 'withdrawal_method', $methodId,
                ['status' => $method->status], ['status' => $data['decision'], 'review_note' => $data['review_note'], 'user_id' => $method->user_id]);
        }, 3);

        return back()->with('status', 'Payout method marked '.$data['decision'].'.');
    }
}
