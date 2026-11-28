<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AgencyController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['pending', 'active', 'suspended', 'closed'])],
        ]);
        $agenciesQuery = DB::table('agencies')->join('users', 'users.id', '=', 'agencies.owner_user_id')
            ->whereNull('agencies.deleted_at')
            ->orderByRaw("CASE WHEN agencies.status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('agencies.id')
            ->select([
                'agencies.id', 'agencies.name', 'agencies.code', 'agencies.status', 'agencies.country_code',
                'agencies.contact_email', 'agencies.created_at', 'users.username AS owner_username',
                DB::raw('(SELECT COUNT(*) FROM agency_members WHERE agency_members.agency_id = agencies.id AND agency_members.status = \'active\') AS active_member_count'),
            ]);
        if (isset($filters['status'])) {
            $agenciesQuery->where('agencies.status', $filters['status']);
        }
        if (isset($filters['q']) && $filters['q'] !== '') {
            $term = '%'.addcslashes($filters['q'], '%_\\').'%';
            $agenciesQuery->where(static function ($query) use ($term): void {
                $query->where('agencies.name', 'like', $term)->orWhere('agencies.code', 'like', $term)
                    ->orWhere('users.username', 'like', $term)->orWhere('agencies.contact_email', 'like', $term);
            });
        }
        $agencies = $agenciesQuery->paginate(25, ['*'], 'agencies_page')->withQueryString();

        $members = DB::table('agency_members')->join('agencies', 'agencies.id', '=', 'agency_members.agency_id')
            ->join('users', 'users.id', '=', 'agency_members.user_id')
            ->where('agency_members.status', 'pending')->where('agencies.status', 'active')
            ->whereNull('agencies.deleted_at')->orderBy('agency_members.id')
            ->select([
                'agency_members.id', 'agency_members.agency_id', 'agency_members.user_id', 'agency_members.created_at',
                'agencies.name AS agency_name', 'users.username',
            ])->paginate(25, ['*'], 'members_page');

        $agencyIds = $agencies->getCollection()->pluck('id');
        $commissionTotals = DB::table('agency_commissions')->whereIn('agency_id', $agencyIds)
            ->select('agency_id')->selectRaw('SUM(amount_coins) AS commission_total_coins')->groupBy('agency_id')->get()->keyBy('agency_id');
        $walletBalances = DB::table('wallets')->whereIn('account_code', $agencyIds->map(fn ($id): string => 'agency:'.$id))
            ->get(['account_code', 'available_balance'])->keyBy('account_code');
        $agencies->getCollection()->transform(function (object $agency) use ($commissionTotals, $walletBalances): object {
            $agency->commission_total_coins = (int) ($commissionTotals->get($agency->id)->commission_total_coins ?? 0);
            $agency->available_earnings_coins = (int) ($walletBalances->get('agency:'.$agency->id)->available_balance ?? 0);

            return $agency;
        });

        return view('admin.agencies.index', compact('agencies', 'members', 'filters'));
    }

    public function show(int $agencyId): View
    {
        $agency = DB::table('agencies')->join('users', 'users.id', '=', 'agencies.owner_user_id')
            ->where('agencies.id', $agencyId)->whereNull('agencies.deleted_at')
            ->select(['agencies.*', 'users.username AS owner_username'])->first();
        abort_unless($agency !== null, 404);

        $members = DB::table('agency_members')->join('users', 'users.id', '=', 'agency_members.user_id')
            ->leftJoin('host_profiles', 'host_profiles.user_id', '=', 'agency_members.user_id')
            ->where('agency_members.agency_id', $agencyId)->orderByRaw("CASE WHEN agency_members.status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('agency_members.id')
            ->select([
                'agency_members.id', 'agency_members.user_id', 'agency_members.member_role', 'agency_members.status',
                'agency_members.joined_at', 'agency_members.left_at', 'users.username', 'host_profiles.host_status',
            ])->paginate(25, ['*'], 'members_page')->withQueryString();
        $earnings = DB::table('agency_commissions')->join('users', 'users.id', '=', 'agency_commissions.host_user_id')
            ->join('host_earnings', 'host_earnings.id', '=', 'agency_commissions.host_earning_id')
            ->join('wallet_transactions', 'wallet_transactions.id', '=', 'agency_commissions.wallet_transaction_id')
            ->where('agency_commissions.agency_id', $agencyId)->orderByDesc('agency_commissions.id')
            ->select([
                'agency_commissions.id', 'agency_commissions.host_user_id', 'agency_commissions.host_earning_id',
                'agency_commissions.commission_bps', 'agency_commissions.amount_coins', 'agency_commissions.created_at',
                'host_earnings.source_type', 'host_earnings.source_id', 'wallet_transactions.status AS transaction_status',
                'users.username AS host_username',
            ])->paginate(20, ['*'], 'earnings_page')->withQueryString();
        $wallet = DB::table('wallets')->where('account_code', 'agency:'.$agencyId)
            ->where('wallet_type', 'agency_earnings')->first(['id', 'available_balance', 'held_balance', 'unit_code', 'status']);
        $totals = DB::table('agency_commissions')->where('agency_id', $agencyId)
            ->selectRaw('COALESCE(SUM(amount_coins), 0) AS lifetime_commissions, COUNT(*) AS commission_count')->first();

        return view('admin.agencies.show', compact('agency', 'members', 'earnings', 'wallet', 'totals'));
    }

    public function review(Request $request, int $agencyId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'review_note' => ['required', 'string', 'max:1000']]);

        DB::transaction(function () use ($request, $agencyId, $data, $auditLogger): void {
            $agency = DB::table('agencies')->where('id', $agencyId)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($agency !== null, 404);
            abort_unless($agency->status === 'pending', 409, 'This agency application has already been reviewed.');
            $status = $data['decision'] === 'approved' ? 'active' : 'closed';
            $now = now('UTC');

            DB::table('agencies')->where('id', $agencyId)->update(['status' => $status, 'updated_at' => $now]);
            DB::table('agency_members')->where('agency_id', $agencyId)->where('user_id', $agency->owner_user_id)->update([
                'status' => $data['decision'] === 'approved' ? 'active' : 'rejected',
                'joined_at' => $data['decision'] === 'approved' ? $now : null,
                'left_at' => null,
                'updated_at' => $now,
            ]);

            if ($status === 'active') {
                DB::table('wallets')->insertOrIgnore([
                    'user_id' => null,
                    'account_code' => 'agency:'.$agencyId,
                    'wallet_type' => 'agency_earnings',
                    'unit_code' => 'COIN',
                    'available_balance' => 0,
                    'held_balance' => 0,
                    'version' => 0,
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $auditLogger->record($request->user('admin'), 'agencies.application_reviewed', 'agency', $agencyId,
                ['status' => $agency->status], ['status' => $status, 'review_note' => $data['review_note']]);
        }, 3);

        return back()->with('status', 'Agency application '.$data['decision'].'.');
    }

    public function reviewMember(Request $request, int $membershipId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'review_note' => ['required', 'string', 'max:1000']]);

        DB::transaction(function () use ($request, $membershipId, $data, $auditLogger): void {
            $membership = DB::table('agency_members')->where('id', $membershipId)->lockForUpdate()->first();
            abort_unless($membership !== null, 404);
            abort_unless($membership->status === 'pending', 409, 'This membership request has already been reviewed.');
            abort_unless(DB::table('agencies')->where('id', $membership->agency_id)->where('status', 'active')->exists(), 409, 'The agency is not active.');
            $now = now('UTC');
            $status = $data['decision'] === 'approved' ? 'active' : 'rejected';

            DB::table('agency_members')->where('id', $membershipId)->update([
                'status' => $status,
                'joined_at' => $status === 'active' ? $now : null,
                'updated_at' => $now,
            ]);

            if ($status === 'active' && $membership->member_role === 'host') {
                DB::table('host_profiles')->where('user_id', $membership->user_id)->update([
                    'agency_id' => $membership->agency_id,
                    'updated_at' => $now,
                ]);
            }

            $auditLogger->record($request->user('admin'), 'agencies.membership_reviewed', 'agency_member', $membershipId,
                ['status' => $membership->status], ['status' => $status, 'agency_id' => $membership->agency_id, 'user_id' => $membership->user_id, 'review_note' => $data['review_note']]);
        }, 3);

        return back()->with('status', 'Agency membership '.$data['decision'].'.');
    }
}
