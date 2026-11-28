<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $query = DB::table('users')->leftJoin('user_profiles', 'user_profiles.user_id', '=', 'users.id')->whereNull('users.deleted_at');

        if ($request->filled('q')) {
            $search = '%'.addcslashes($request->string('q')->toString(), '%_\\').'%';
            $query->where(static function ($builder) use ($search): void {
                $builder->where('users.username', 'like', $search)
                    ->orWhere('users.email', 'like', $search)
                    ->orWhere('users.phone_e164', 'like', $search)
                    ->orWhere('user_profiles.display_name', 'like', $search);
            });
        }

        if ($request->filled('status') && in_array($request->string('status')->toString(), ['active', 'pending', 'suspended', 'banned', 'deactivated'], true)) {
            $query->where('users.account_status', $request->string('status')->toString());
        }

        $users = $query->orderByDesc('users.id')->paginate(25)->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function show(int $userId): View
    {
        $user = DB::table('users')->leftJoin('user_profiles', 'user_profiles.user_id', '=', 'users.id')
            ->where('users.id', $userId)->whereNull('users.deleted_at')
            ->first(['users.*', 'user_profiles.display_name', 'user_profiles.bio', 'user_profiles.avatar_url',
                'user_profiles.country_code', 'user_profiles.region', 'user_profiles.city']);
        abort_unless($user !== null, 404);
        $wallets = DB::table('wallets')->where('user_id', $userId)->get();
        $reports = DB::table('user_reports')->where('reported_user_id', $userId)->orderByDesc('id')->limit(10)->get();
        $devices = DB::table('user_devices')->where('user_id', $userId)->orderByDesc('last_seen_at')->limit(10)
            ->get(['id', 'device_uuid', 'platform', 'app_version', 'last_seen_at', 'revoked_at', 'created_at']);
        $sessions = DB::table('user_sessions')->where('user_id', $userId)->orderByDesc('created_at')->limit(10)
            ->get(['id', 'device_id', 'expires_at', 'revoked_at', 'created_at']);
        $activity = collect()
            ->merge(DB::table('user_sessions')->where('user_id', $userId)->orderByDesc('created_at')->limit(20)
                ->get(['id', 'created_at'])->map(static fn (object $row): object => (object) [
                    'type' => 'Session', 'detail' => 'Session #'.$row->id.' created', 'occurred_at' => $row->created_at,
                ]))
            ->merge(DB::table('social_posts')->where('user_id', $userId)->whereNull('deleted_at')->orderByDesc('created_at')->limit(20)
                ->get(['id', 'content_format', 'status', 'created_at'])->map(static fn (object $row): object => (object) [
                    'type' => $row->content_format === 'short_video' ? 'Short video' : 'Post',
                    'detail' => 'Content #'.$row->id.' · '.$row->status, 'occurred_at' => $row->created_at,
                ]))
            ->merge(DB::table('gift_transactions')->where(static function ($query) use ($userId): void {
                $query->where('sender_user_id', $userId)->orWhere('receiver_user_id', $userId);
            })->orderByDesc('created_at')->limit(20)
                ->get(['id', 'sender_user_id', 'receiver_user_id', 'total_price_coins', 'created_at'])
                ->map(static fn (object $row): object => (object) [
                    'type' => 'Gift',
                    'detail' => ((int) $row->sender_user_id === $userId ? 'Sent' : 'Received').' gift transaction #'.$row->id.' · '.$row->total_price_coins.' coins',
                    'occurred_at' => $row->created_at,
                ]))
            ->merge(DB::table('live_rooms')->where('host_user_id', $userId)->orderByDesc('created_at')->limit(20)
                ->get(['id', 'title', 'status', 'created_at'])->map(static fn (object $row): object => (object) [
                    'type' => 'Live room', 'detail' => 'Room #'.$row->id.' · '.$row->status.' · '.$row->title, 'occurred_at' => $row->created_at,
                ]))
            ->merge(DB::table('moderation_actions')->where('target_type', 'user')->where('target_id', $userId)
                ->orderByDesc('created_at')->limit(20)->get(['id', 'action_type', 'reason', 'created_at'])
                ->map(static fn (object $row): object => (object) [
                    'type' => 'Moderation', 'detail' => $row->action_type.' · '.$row->reason, 'occurred_at' => $row->created_at,
                ]))
            ->sortByDesc('occurred_at')->take(30)->values();

        return view('admin.users.show', compact('user', 'wallets', 'reports', 'devices', 'sessions', 'activity'));
    }

    public function updateProfile(Request $request, int $userId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:80'],
            'bio' => ['nullable', 'string', 'max:500'],
            'country_code' => ['nullable', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
            'region' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
        ]);
        abort_unless(DB::table('users')->where('id', $userId)->whereNull('deleted_at')->exists(), 404);

        DB::transaction(function () use ($request, $userId, $data, $auditLogger): void {
            $before = DB::table('user_profiles')->where('user_id', $userId)->lockForUpdate()->first([
                'display_name', 'bio', 'country_code', 'region', 'city',
            ]);
            $after = [
                'display_name' => trim($data['display_name']),
                'bio' => isset($data['bio']) ? trim($data['bio']) : null,
                'country_code' => isset($data['country_code']) ? strtoupper($data['country_code']) : null,
                'region' => isset($data['region']) ? trim($data['region']) : null,
                'city' => isset($data['city']) ? trim($data['city']) : null,
            ];
            if ($before === null) {
                DB::table('user_profiles')->insert($after + ['user_id' => $userId, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            } else {
                DB::table('user_profiles')->where('user_id', $userId)->update($after + ['updated_at' => now('UTC')]);
            }
            $auditLogger->record($request->user('admin'), 'users.profile_updated', 'user', $userId,
                $before === null ? null : (array) $before, $after);
        }, 3);

        return back()->with('status', 'Permitted profile fields updated and audited.');
    }

    public function updateStatus(Request $request, int $userId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate(['account_status' => ['required', Rule::in(['active', 'suspended', 'banned'])], 'reason' => ['required', 'string', 'max:1000']]);
        $user = DB::table('users')->where('id', $userId)->whereNull('deleted_at')->first();
        abort_unless($user !== null, 404);

        DB::transaction(function () use ($request, $data, $userId, $user, $auditLogger): void {
            DB::table('users')->where('id', $userId)->update(['account_status' => $data['account_status'], 'updated_at' => now('UTC')]);
            DB::table('moderation_actions')->insert([
                'admin_user_id' => $request->user('admin')->id, 'report_id' => null,
                'target_type' => 'user', 'target_id' => $userId, 'action_type' => $data['account_status'],
                'reason' => $data['reason'], 'duration_seconds' => null, 'metadata' => null, 'created_at' => now('UTC'),
            ]);
            $auditLogger->record($request->user('admin'), 'users.status_changed', 'user', $userId,
                ['account_status' => $user->account_status], ['account_status' => $data['account_status'], 'reason' => $data['reason']]);
        });

        return back()->with('status', 'User status updated.');
    }
}
