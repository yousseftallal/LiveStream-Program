<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $admin = $request->user('admin');
        $stats = [
            'users' => DB::table('users')->whereNull('deleted_at')->count(),
            'active_users' => DB::table('users')->where('account_status', 'active')->whereNull('deleted_at')->count(),
            'new_users' => DB::table('users')->where('registered_at', '>=', now('UTC')->startOfDay())->count(),
            'live_rooms' => DB::table('live_rooms')->where('status', 'live')->count(),
            'gift_transactions' => DB::table('gift_transactions')->count(),
            'gift_transactions_today' => DB::table('gift_transactions')->whereDate('created_at', now('UTC')->toDateString())->count(),
            'pending_withdrawals' => DB::table('withdrawal_requests')->whereIn('status', ['requested', 'under_review'])->count(),
            'host_applications' => DB::table('host_applications')->whereIn('status', ['submitted', 'under_review'])->count(),
            'active_hosts' => DB::table('host_profiles')->where('host_status', 'active')->count(),
            'agencies' => DB::table('agencies')->where('status', 'active')->count(),
            'open_reports' => DB::table('user_reports')->where('status', 'open')->count(),
        ];
        $rechargeRevenue = DB::table('payment_transactions')->where('status', 'captured')
            ->select('currency_code')->selectRaw('SUM(amount) AS total_amount, COUNT(*) AS payment_count')
            ->groupBy('currency_code')->orderBy('currency_code')->get();
        $revenue = DB::table('payment_transactions')->where('status', 'captured')->where('created_at', '>=', now('UTC')->subDays(6)->startOfDay())
            ->selectRaw('DATE(created_at) AS day, currency_code, SUM(amount) AS total')
            ->groupByRaw('DATE(created_at), currency_code')->orderByRaw('DATE(created_at)')->get();
        $recentActivity = DB::table('admin_activity_logs')->leftJoin('admin_users', 'admin_users.id', '=', 'admin_activity_logs.admin_user_id')
            ->orderByDesc('admin_activity_logs.id')->limit(8)
            ->get(['admin_activity_logs.action', 'admin_activity_logs.subject_type', 'admin_activity_logs.subject_id', 'admin_activity_logs.created_at', 'admin_users.name AS admin_name']);

        return view('admin.dashboard', compact('admin', 'stats', 'rechargeRevenue', 'revenue', 'recentActivity'));
    }
}
