<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendAdminNotification;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['delivery_status' => ['nullable', 'in:queued,sent,failed,skipped']]);
        $notifications = DB::table('notifications')->join('users', 'users.id', '=', 'notifications.user_id')
            ->orderByDesc('notifications.id')
            ->select(['notifications.id', 'notifications.user_id', 'notifications.notification_type', 'notifications.title',
                'notifications.body', 'notifications.read_at', 'notifications.created_at', 'users.username'])
            ->paginate(30)
            ->withQueryString();
        $deliveryStats = DB::table('notification_delivery_attempts')->selectRaw(
            "COUNT(*) AS total, SUM(status = 'queued') AS queued, SUM(status = 'sent') AS sent, "
            ."SUM(status = 'failed') AS failed, SUM(status = 'skipped') AS skipped"
        )->first();
        $deliveryQuery = DB::table('notification_delivery_attempts')->join('users', 'users.id', '=', 'notification_delivery_attempts.user_id')
            ->leftJoin('notifications', 'notifications.id', '=', 'notification_delivery_attempts.notification_id')
            ->leftJoin('user_devices', 'user_devices.id', '=', 'notification_delivery_attempts.device_id')
            ->orderByDesc('notification_delivery_attempts.id');
        if (isset($filters['delivery_status'])) {
            $deliveryQuery->where('notification_delivery_attempts.status', $filters['delivery_status']);
        }
        $deliveryAttempts = $deliveryQuery->paginate(30, [
            'notification_delivery_attempts.id', 'notification_delivery_attempts.user_id', 'notification_delivery_attempts.device_id',
            'notification_delivery_attempts.status', 'notification_delivery_attempts.attempt_count', 'notification_delivery_attempts.queued_at',
            'notification_delivery_attempts.attempted_at', 'notification_delivery_attempts.delivered_at',
            'notification_delivery_attempts.last_error_code', 'users.username', 'notifications.title AS notification_title',
            'user_devices.platform',
        ], 'delivery_page')->withQueryString();
        $users = DB::table('users')->where('account_status', 'active')->whereNull('deleted_at')
            ->orderByDesc('id')->limit(200)->get(['id', 'username']);
        $countries = DB::table('user_profiles')->join('users', 'users.id', '=', 'user_profiles.user_id')
            ->where('users.account_status', 'active')->whereNull('users.deleted_at')->whereNotNull('user_profiles.country_code')
            ->distinct()->orderBy('user_profiles.country_code')->pluck('user_profiles.country_code');

        return view('admin.notifications.index', compact('notifications', 'deliveryStats', 'deliveryAttempts', 'filters', 'users', 'countries'));
    }

    public function send(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'audience' => ['required', 'in:all_active,single_user,country,active_hosts'],
            'user_id' => ['required_if:audience,single_user', 'nullable', 'integer', 'exists:users,id'],
            'country_code' => ['required_if:audience,country', 'nullable', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:1000'],
        ]);
        abort_if(trim($data['title']) === '' || trim($data['body']) === '', 422, 'Title and message must contain text.');
        $userId = $data['audience'] === 'single_user' ? (int) $data['user_id'] : null;
        if ($userId !== null) {
            abort_unless(DB::table('users')->where('id', $userId)->where('account_status', 'active')->whereNull('deleted_at')->exists(), 422,
                'Choose an active user account.');
        }
        $countryCode = $data['audience'] === 'country' ? strtoupper($data['country_code']) : null;
        if ($countryCode !== null) {
            abort_unless(DB::table('user_profiles')->join('users', 'users.id', '=', 'user_profiles.user_id')
                ->where('user_profiles.country_code', $countryCode)->where('users.account_status', 'active')
                ->whereNull('users.deleted_at')->exists(), 422, 'Choose a country with active user accounts.');
        }
        if ($data['audience'] === 'active_hosts') {
            abort_unless(DB::table('host_profiles')->join('users', 'users.id', '=', 'host_profiles.user_id')
                ->where('host_profiles.host_status', 'active')->where('users.account_status', 'active')
                ->whereNull('users.deleted_at')->exists(), 422, 'There are no active hosts to notify.');
        }

        SendAdminNotification::dispatch($data['audience'], trim($data['title']), trim($data['body']), $userId, $countryCode)->afterCommit();
        $auditLogger->record($request->user('admin'), 'notifications.broadcast_queued', 'notification', null, null, [
            'audience' => $data['audience'], 'user_id' => $userId, 'country_code' => $countryCode,
            'title' => trim($data['title']), 'body_hash' => hash('sha256', trim($data['body'])),
        ]);

        return back()->with('status', 'Notification delivery was queued. In-app records and push delivery follow user preferences and provider availability.');
    }
}
