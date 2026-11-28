<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Streaming\StreamingProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LiveRoomController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['scheduled', 'live', 'ended', 'cancelled', 'suspended'])],
            'q' => ['nullable', 'string', 'max:120'],
        ]);
        $query = DB::table('live_rooms')->join('users', 'users.id', '=', 'live_rooms.host_user_id')
            ->leftJoin('user_profiles', 'user_profiles.user_id', '=', 'users.id');

        if (isset($filters['status'])) {
            $query->where('live_rooms.status', $filters['status']);
        }
        if (! empty($filters['q'])) {
            $term = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(static function ($filter) use ($term): void {
                $filter->where('live_rooms.title', 'like', $term)->orWhere('users.username', 'like', $term)
                    ->orWhere('user_profiles.display_name', 'like', $term)->orWhere('live_rooms.id', 'like', $term);
            });
        }

        $rooms = $query->select([
            'live_rooms.id', 'live_rooms.title', 'live_rooms.status', 'live_rooms.provider', 'live_rooms.visibility',
            'live_rooms.current_viewer_count', 'live_rooms.peak_viewer_count', 'live_rooms.started_at', 'live_rooms.created_at',
            'users.username AS host_username', 'users.id AS host_user_id', 'user_profiles.display_name AS host_display_name',
        ])->orderByDesc('live_rooms.id')->paginate(25)->withQueryString();

        return view('admin.live-rooms.index', compact('rooms', 'filters'));
    }

    public function show(int $roomId): View
    {
        $room = DB::table('live_rooms')->join('users', 'users.id', '=', 'live_rooms.host_user_id')
            ->leftJoin('user_profiles', 'user_profiles.user_id', '=', 'users.id')
            ->leftJoin('live_room_categories', 'live_room_categories.id', '=', 'live_rooms.category_id')
            ->where('live_rooms.id', $roomId)->first([
                'live_rooms.id', 'live_rooms.host_user_id', 'live_rooms.title', 'live_rooms.status', 'live_rooms.provider',
                'live_rooms.visibility', 'live_rooms.started_at', 'live_rooms.ended_at', 'live_rooms.current_viewer_count',
                'live_rooms.peak_viewer_count', 'live_rooms.created_at', 'users.username AS host_username',
                'user_profiles.display_name AS host_display_name', 'live_room_categories.name AS category_name',
            ]);
        abort_unless($room !== null, 404);
        $statistics = DB::table('live_room_statistics')->where('room_id', $roomId)->selectRaw(
            'COALESCE(SUM(viewer_count), 0) AS viewer_samples, COALESCE(SUM(unique_viewers), 0) AS unique_viewer_samples, '
            .'COALESCE(SUM(messages_count), 0) AS messages, COALESCE(SUM(gifts_coin_value), 0) AS gifts_coin_value, '
            .'COALESCE(SUM(watch_seconds), 0) AS watch_seconds'
        )->first();
        $participants = DB::table('live_room_participants')->join('users', 'users.id', '=', 'live_room_participants.user_id')
            ->where('live_room_participants.room_id', $roomId)->whereNull('live_room_participants.left_at')
            ->orderBy('live_room_participants.joined_at')->get([
                'live_room_participants.user_id', 'live_room_participants.role', 'live_room_participants.joined_at', 'users.username',
            ]);
        $viewers = DB::table('live_room_viewers')->leftJoin('users', 'users.id', '=', 'live_room_viewers.user_id')
            ->where('live_room_viewers.room_id', $roomId)->orderByDesc('live_room_viewers.joined_at')
            ->paginate(25, ['live_room_viewers.id', 'live_room_viewers.session_uuid', 'live_room_viewers.joined_at',
                'live_room_viewers.left_at', 'live_room_viewers.watch_seconds', 'live_room_viewers.country_code',
                'live_room_viewers.user_id', 'users.username'], 'viewers_page')->withQueryString();
        $cohosts = DB::table('live_room_hosts')->join('users', 'users.id', '=', 'live_room_hosts.user_id')
            ->where('live_room_hosts.room_id', $roomId)->orderBy('live_room_hosts.host_role')
            ->get(['live_room_hosts.host_role', 'live_room_hosts.joined_at', 'live_room_hosts.left_at', 'users.id', 'users.username']);
        $moderators = DB::table('live_room_moderators')->join('users', 'users.id', '=', 'live_room_moderators.user_id')
            ->where('live_room_moderators.room_id', $roomId)->orderBy('users.username')
            ->get(['live_room_moderators.user_id', 'live_room_moderators.created_at', 'users.username']);
        $events = DB::table('live_room_events')->where('room_id', $roomId)->orderByDesc('occurred_at')->limit(25)->get();
        $moderationActions = DB::table('moderation_actions')->leftJoin('admin_users', 'admin_users.id', '=', 'moderation_actions.admin_user_id')
            ->whereIn('target_type', ['live_room', 'live_room_viewer'])->where('target_id', $roomId)->orderByDesc('moderation_actions.id')->limit(25)
            ->get(['moderation_actions.action_type', 'moderation_actions.reason', 'moderation_actions.metadata', 'moderation_actions.created_at', 'admin_users.name AS admin_name']);
        $viewerBans = DB::table('live_room_user_bans')->join('users', 'users.id', '=', 'live_room_user_bans.user_id')
            ->leftJoin('admin_users', 'admin_users.id', '=', 'live_room_user_bans.admin_user_id')
            ->leftJoin('admin_users as revokers', 'revokers.id', '=', 'live_room_user_bans.revoked_by_admin_id')
            ->where('live_room_user_bans.room_id', $roomId)->whereNull('live_room_user_bans.revoked_at')
            ->orderByDesc('live_room_user_bans.id')->limit(100)->get([
                'live_room_user_bans.id', 'live_room_user_bans.user_id', 'live_room_user_bans.reason',
                'live_room_user_bans.banned_until', 'live_room_user_bans.created_at', 'users.username',
                'admin_users.name AS admin_name', 'revokers.name AS revoker_name',
            ]);

        return view('admin.live-rooms.show', compact('room', 'statistics', 'participants', 'viewers', 'cohosts', 'moderators', 'events', 'moderationActions', 'viewerBans'));
    }

    public function moderate(Request $request, int $roomId, StreamingProvider $streamingProvider, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:end,suspend'], 'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        $room = DB::table('live_rooms')->where('id', $roomId)->first();
        abort_unless($room !== null, 404);
        abort_unless(in_array($room->status, ['scheduled', 'live'], true), 409);
        if ($room->status === 'live') {
            // External termination happens before the database state changes. If
            // the provider rejects it, the room remains live in the database.
            $streamingProvider->endRoom($room->provider_channel_id);
        }

        DB::transaction(function () use ($request, $data, $roomId, $auditLogger): void {
            $locked = DB::table('live_rooms')->where('id', $roomId)->lockForUpdate()->first();
            abort_unless($locked !== null, 404);
            abort_unless(in_array($locked->status, ['scheduled', 'live'], true), 409, 'This room has already ended or been moderated.');
            $now = now('UTC');
            $status = $data['action'] === 'suspend' ? 'suspended' : 'ended';
            DB::table('live_rooms')->where('id', $roomId)->update([
                'status' => $status, 'ended_at' => $locked->status === 'live' || $status === 'ended' ? $now : null,
                'current_viewer_count' => 0, 'updated_at' => $now,
            ]);
            DB::table('live_room_viewers')->where('room_id', $roomId)->whereNull('left_at')->update(['left_at' => $now]);
            DB::table('live_room_participants')->where('room_id', $roomId)->whereNull('left_at')->update(['left_at' => $now]);
            DB::table('live_room_events')->insert([
                'room_id' => $roomId, 'actor_user_id' => null, 'event_type' => 'admin_'.$data['action'],
                'payload' => json_encode(['admin_user_id' => $request->user('admin')->id, 'reason' => $data['reason']], JSON_THROW_ON_ERROR),
                'occurred_at' => $now,
            ]);
            DB::table('moderation_actions')->insert([
                'admin_user_id' => $request->user('admin')->id, 'report_id' => null, 'target_type' => 'live_room',
                'target_id' => $roomId, 'action_type' => 'live_room_'.$data['action'].'ed', 'reason' => $data['reason'],
                'duration_seconds' => null, 'metadata' => null, 'created_at' => $now,
            ]);
            $auditLogger->record($request->user('admin'), 'live_rooms.moderated', 'live_room', $roomId,
                ['status' => $locked->status], ['status' => $status, 'reason' => $data['reason']]);
        });

        return back()->with('status', 'Live room ended and its active audience was closed.');
    }

    public function moderateViewer(Request $request, int $roomId, int $userId, StreamingProvider $streamingProvider, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:kick,ban,unban'], 'reason' => ['required', 'string', 'min:8', 'max:1000'],
            'ban_minutes' => ['nullable', 'integer', 'min:1', 'max:525600'],
        ]);
        $admin = $request->user('admin');
        DB::transaction(function () use ($data, $roomId, $userId, $streamingProvider, $auditLogger, $admin): void {
            $room = DB::table('live_rooms')->where('id', $roomId)->lockForUpdate()->first();
            abort_unless($room !== null, 404);
            abort_unless($room->status === 'live', 409, 'Only a live room can be moderated.');
            abort_if((int) $room->host_user_id === $userId, 422, 'The room host cannot be moderated as a viewer.');
            $now = now('UTC');
            $before = null;
            $bannedUntil = null;

            if ($data['action'] === 'unban') {
                $activeBans = DB::table('live_room_user_bans')->where('room_id', $roomId)->where('user_id', $userId)
                    ->whereNull('revoked_at')->lockForUpdate()->get(['id', 'banned_until', 'reason']);
                abort_if($activeBans->isEmpty(), 404, 'No room ban exists for this user.');
                $before = ['bans' => $activeBans->map(static fn (object $ban): array => [
                    'id' => (int) $ban->id, 'banned_until' => $ban->banned_until, 'reason' => $ban->reason,
                ])->all()];
                DB::table('live_room_user_bans')->whereIn('id', $activeBans->pluck('id'))->update([
                    'revoked_at' => $now, 'revoked_by_admin_id' => $admin->id, 'updated_at' => $now,
                ]);
            } else {
                $activeViewers = DB::table('live_room_viewers')->where('room_id', $roomId)->where('user_id', $userId)
                    ->whereNull('left_at')->orderBy('id')->lockForUpdate()->get(['id', 'joined_at']);
                abort_if($activeViewers->isEmpty(), 409, 'This user has no active viewer session in the room.');
                if ($data['action'] === 'ban') {
                    $bannedUntil = isset($data['ban_minutes']) ? $now->copy()->addMinutes((int) $data['ban_minutes']) : null;
                    $existingBan = DB::table('live_room_user_bans')->where('room_id', $roomId)->where('user_id', $userId)
                        ->whereNull('revoked_at')->where(static function ($query) use ($now): void {
                            $query->whereNull('banned_until')->orWhere('banned_until', '>', $now);
                        })->lockForUpdate()->first();
                    $before = $existingBan === null ? null : ['banned_until' => $existingBan->banned_until, 'reason' => $existingBan->reason];
                    if ($existingBan === null) {
                        DB::table('live_room_user_bans')->insert([
                            'room_id' => $roomId, 'user_id' => $userId, 'admin_user_id' => $admin->id,
                            'revoked_by_admin_id' => null, 'reason' => $data['reason'], 'banned_until' => $bannedUntil,
                            'revoked_at' => null, 'created_at' => $now, 'updated_at' => $now,
                        ]);
                    } else {
                        DB::table('live_room_user_bans')->where('id', $existingBan->id)->update([
                            'admin_user_id' => $admin->id, 'reason' => $data['reason'], 'banned_until' => $bannedUntil, 'updated_at' => $now,
                        ]);
                    }
                }

                // With a real provider, fail closed if it cannot remove the media participant.
                // The room state and moderation audit commit only after provider acceptance.
                $streamingProvider->removeParticipant($room->provider_channel_id, (string) $userId);
                foreach ($activeViewers as $viewer) {
                    DB::table('live_room_viewers')->where('id', $viewer->id)->whereNull('left_at')->update([
                        'left_at' => $now,
                        'watch_seconds' => max(0, $now->getTimestamp() - strtotime((string) $viewer->joined_at)),
                    ]);
                }
                DB::table('live_room_participants')->where('room_id', $roomId)->where('user_id', $userId)->whereNull('left_at')
                    ->update(['left_at' => $now]);
                $newViewerCount = max(0, (int) $room->current_viewer_count - $activeViewers->count());
                DB::table('live_rooms')->where('id', $roomId)->update(['current_viewer_count' => $newViewerCount, 'updated_at' => $now]);
            }

            $eventType = match ($data['action']) {
                'kick' => 'admin_viewer_kicked',
                'ban' => 'admin_viewer_banned',
                default => 'admin_viewer_unbanned',
            };
            $actionType = match ($data['action']) {
                'kick' => 'live_room_viewer_kicked',
                'ban' => 'live_room_viewer_banned',
                default => 'live_room_viewer_unbanned',
            };
            DB::table('live_room_events')->insert([
                'room_id' => $roomId, 'actor_user_id' => null, 'event_type' => $eventType,
                'payload' => json_encode([
                    'admin_user_id' => $admin->id, 'target_user_id' => $userId, 'reason' => $data['reason'],
                    'banned_until' => $bannedUntil?->toIso8601String(),
                ], JSON_THROW_ON_ERROR),
                'occurred_at' => $now,
            ]);
            DB::table('moderation_actions')->insert([
                'admin_user_id' => $admin->id, 'report_id' => null, 'target_type' => 'live_room_viewer',
                'target_id' => $roomId, 'action_type' => $actionType, 'reason' => $data['reason'],
                'duration_seconds' => $data['action'] === 'ban' && isset($data['ban_minutes']) ? (int) $data['ban_minutes'] * 60 : null,
                'metadata' => json_encode(['user_id' => $userId, 'banned_until' => $bannedUntil?->toIso8601String()], JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);
            $auditLogger->record($admin, 'live_room_viewer.'.$data['action'], 'live_room_viewer', $roomId,
                $before, ['user_id' => $userId, 'reason' => $data['reason'], 'banned_until' => $bannedUntil?->toIso8601String()]);
        }, 1);

        $message = match ($data['action']) {
            'kick' => 'Viewer was removed from the room.',
            'ban' => 'Viewer was removed and blocked from rejoining until the ban expires or is lifted.',
            default => 'Viewer ban was lifted; a new room token can now be issued.',
        };

        return back()->with('status', $message);
    }
}
