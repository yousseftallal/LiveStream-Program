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

class GroupRoomController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['live', 'ended', 'suspended'])],
            'room_type' => ['nullable', Rule::in(['audio', 'video'])],
        ]);
        $roomsQuery = DB::table('group_rooms')->join('users', 'users.id', '=', 'group_rooms.owner_user_id')
            ->orderByRaw("CASE WHEN group_rooms.status = 'live' THEN 0 ELSE 1 END")->orderByDesc('group_rooms.id')
            ->select(['group_rooms.*', 'users.username AS owner_username',
                DB::raw('(SELECT COUNT(*) FROM group_room_participants WHERE group_room_participants.room_id = group_rooms.id AND group_room_participants.left_at IS NULL) AS active_participants')]);
        if (isset($filters['status'])) {
            $roomsQuery->where('group_rooms.status', $filters['status']);
        }
        if (isset($filters['room_type'])) {
            $roomsQuery->where('group_rooms.room_type', $filters['room_type']);
        }
        if (isset($filters['q']) && $filters['q'] !== '') {
            $term = '%'.addcslashes($filters['q'], '%_\\').'%';
            $roomsQuery->where(static function ($query) use ($term): void {
                $query->where('group_rooms.title', 'like', $term)->orWhere('users.username', 'like', $term)
                    ->orWhere('group_rooms.id', 'like', $term);
            });
        }
        $rooms = $roomsQuery->paginate(25)->withQueryString();

        return view('admin.group-rooms.index', compact('rooms', 'filters'));
    }

    public function show(int $roomId): View
    {
        $room = DB::table('group_rooms')->join('users', 'users.id', '=', 'group_rooms.owner_user_id')
            ->where('group_rooms.id', $roomId)->select(['group_rooms.*', 'users.username AS owner_username'])->first();
        abort_unless($room !== null, 404);
        $activeParticipantCount = DB::table('group_room_participants')->where('room_id', $roomId)->whereNull('left_at')->count();

        $participants = DB::table('group_room_participants')->join('users', 'users.id', '=', 'group_room_participants.user_id')
            ->where('group_room_participants.room_id', $roomId)->orderByDesc('group_room_participants.id')
            ->select([
                'group_room_participants.id', 'group_room_participants.user_id', 'group_room_participants.joined_at',
                'group_room_participants.left_at', 'group_room_participants.microphone_muted', 'group_room_participants.camera_enabled',
                'users.username',
            ])->paginate(25, ['*'], 'participants_page')->withQueryString();
        $seats = DB::table('group_room_seats')->leftJoin('users', 'users.id', '=', 'group_room_seats.user_id')
            ->where('group_room_seats.room_id', $roomId)->orderBy('group_room_seats.seat_number')
            ->get(['group_room_seats.seat_number', 'group_room_seats.user_id', 'group_room_seats.microphone_enabled',
                'group_room_seats.camera_enabled', 'group_room_seats.assigned_at', 'users.username']);
        $roles = DB::table('group_room_roles')->join('users', 'users.id', '=', 'group_room_roles.user_id')
            ->where('group_room_roles.room_id', $roomId)->orderBy('group_room_roles.role')->orderBy('users.username')
            ->get(['group_room_roles.user_id', 'group_room_roles.role', 'group_room_roles.granted_by', 'group_room_roles.expires_at', 'users.username']);
        $events = DB::table('group_room_events')->leftJoin('users', 'users.id', '=', 'group_room_events.actor_user_id')
            ->where('group_room_events.room_id', $roomId)->orderByDesc('group_room_events.id')
            ->select(['group_room_events.id', 'group_room_events.event_type', 'group_room_events.payload', 'group_room_events.occurred_at', 'users.username'])
            ->paginate(20, ['*'], 'events_page')->withQueryString();
        $participantBans = DB::table('group_room_user_bans')->join('users', 'users.id', '=', 'group_room_user_bans.user_id')
            ->leftJoin('admin_users', 'admin_users.id', '=', 'group_room_user_bans.admin_user_id')
            ->where('group_room_user_bans.room_id', $roomId)->whereNull('group_room_user_bans.revoked_at')
            ->orderByDesc('group_room_user_bans.id')->limit(100)->get([
                'group_room_user_bans.id', 'group_room_user_bans.user_id', 'group_room_user_bans.reason',
                'group_room_user_bans.banned_until', 'group_room_user_bans.created_at', 'users.username', 'admin_users.name AS admin_name',
            ]);

        return view('admin.group-rooms.show', compact('room', 'activeParticipantCount', 'participants', 'seats', 'roles', 'events', 'participantBans'));
    }

    public function moderate(Request $request, int $roomId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['end', 'suspend'])], 'reason' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($request, $roomId, $data, $auditLogger): void {
            $room = DB::table('group_rooms')->where('id', $roomId)->lockForUpdate()->first();
            abort_unless($room !== null, 404);
            abort_unless($room->status === 'live', 409, 'Only an active group room can be moderated.');
            $now = now('UTC');
            $status = $data['action'] === 'suspend' ? 'suspended' : 'ended';
            DB::table('group_rooms')->where('id', $roomId)->update(['status' => $status, 'ended_at' => $now, 'updated_at' => $now]);
            DB::table('group_room_participants')->where('room_id', $roomId)->whereNull('left_at')->update(['left_at' => $now]);
            DB::table('group_room_seats')->where('room_id', $roomId)->update([
                'user_id' => null, 'microphone_enabled' => false, 'camera_enabled' => false, 'assigned_at' => null,
            ]);
            DB::table('group_room_events')->insert([
                'room_id' => $roomId, 'actor_user_id' => null, 'event_type' => 'admin_'.$data['action'],
                'payload' => json_encode(['admin_user_id' => $request->user('admin')->id, 'reason' => $data['reason']], JSON_THROW_ON_ERROR),
                'occurred_at' => $now,
            ]);
            DB::table('moderation_actions')->insert([
                'admin_user_id' => $request->user('admin')->id, 'report_id' => null, 'target_type' => 'group_room',
                'target_id' => $roomId, 'action_type' => 'group_room_'.$data['action'], 'reason' => $data['reason'],
                'duration_seconds' => null, 'metadata' => null, 'created_at' => $now,
            ]);
            $auditLogger->record($request->user('admin'), 'group_rooms.moderated', 'group_room', $roomId,
                ['status' => $room->status], ['status' => $status, 'reason' => $data['reason']]);
        }, 3);

        return back()->with('status', 'Group room was closed and its active seats were cleared. Existing media-provider tokens expire independently.');
    }

    public function moderateParticipant(
        Request $request,
        int $roomId,
        int $userId,
        StreamingProvider $streamingProvider,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        $data = $request->validate([
            'action' => ['required', Rule::in(['kick', 'ban', 'unban', 'mute', 'unmute'])], 'reason' => ['required', 'string', 'min:8', 'max:1000'],
            'ban_minutes' => ['nullable', 'integer', 'min:1', 'max:525600'],
        ]);
        $admin = $request->user('admin');
        DB::transaction(function () use ($data, $roomId, $userId, $streamingProvider, $auditLogger, $admin): void {
            $room = DB::table('group_rooms')->where('id', $roomId)->lockForUpdate()->first();
            abort_unless($room !== null, 404);
            abort_unless($room->status === 'live', 409, 'Only an active group room can be moderated.');
            abort_if((int) $room->owner_user_id === $userId, 422, 'The room owner cannot be moderated as a participant.');
            $now = now('UTC');
            $before = null;
            $bannedUntil = null;

            if ($data['action'] === 'unban') {
                $bans = DB::table('group_room_user_bans')->where('room_id', $roomId)->where('user_id', $userId)
                    ->whereNull('revoked_at')->lockForUpdate()->get(['id', 'banned_until', 'reason']);
                abort_if($bans->isEmpty(), 404, 'No group room ban exists for this user.');
                $before = ['bans' => $bans->map(static fn (object $ban): array => [
                    'id' => (int) $ban->id, 'banned_until' => $ban->banned_until, 'reason' => $ban->reason,
                ])->all()];
                DB::table('group_room_user_bans')->whereIn('id', $bans->pluck('id'))->update([
                    'revoked_at' => $now, 'revoked_by_admin_id' => $admin->id, 'updated_at' => $now,
                ]);
            } else {
                $participant = DB::table('group_room_participants')->where('room_id', $roomId)->where('user_id', $userId)
                    ->whereNull('left_at')->lockForUpdate()->first(['id', 'joined_at', 'microphone_muted']);
                abort_unless($participant !== null, 409, 'This user is not an active participant in the group room.');

                if (in_array($data['action'], ['mute', 'unmute'], true)) {
                    $shouldMute = $data['action'] === 'mute';
                    abort_if((bool) $participant->microphone_muted === $shouldMute, 409, 'The participant microphone is already in the requested state.');
                    $before = ['microphone_muted' => (bool) $participant->microphone_muted];
                    $streamingProvider->setParticipantMicrophoneMuted($room->provider_channel_id, (string) $userId, $shouldMute);
                    DB::table('group_room_participants')->where('id', $participant->id)->update(['microphone_muted' => $shouldMute]);
                }

                if ($data['action'] === 'ban') {
                    $bannedUntil = isset($data['ban_minutes']) ? $now->copy()->addMinutes((int) $data['ban_minutes']) : null;
                    $existingBan = DB::table('group_room_user_bans')->where('room_id', $roomId)->where('user_id', $userId)
                        ->whereNull('revoked_at')->where(static function ($query) use ($now): void {
                            $query->whereNull('banned_until')->orWhere('banned_until', '>', $now);
                        })->lockForUpdate()->first();
                    $before = $existingBan === null ? null : ['banned_until' => $existingBan->banned_until, 'reason' => $existingBan->reason];
                    if ($existingBan === null) {
                        DB::table('group_room_user_bans')->insert([
                            'room_id' => $roomId, 'user_id' => $userId, 'admin_user_id' => $admin->id,
                            'revoked_by_admin_id' => null, 'reason' => $data['reason'], 'banned_until' => $bannedUntil,
                            'revoked_at' => null, 'created_at' => $now, 'updated_at' => $now,
                        ]);
                    } else {
                        DB::table('group_room_user_bans')->where('id', $existingBan->id)->update([
                            'admin_user_id' => $admin->id, 'reason' => $data['reason'], 'banned_until' => $bannedUntil, 'updated_at' => $now,
                        ]);
                    }
                }

                if (in_array($data['action'], ['kick', 'ban'], true)) {
                    // Provider rejection rolls back local removal, ban, event, and audit state.
                    $streamingProvider->removeParticipant($room->provider_channel_id, (string) $userId);
                    DB::table('group_room_participants')->where('id', $participant->id)->whereNull('left_at')->update(['left_at' => $now]);
                    DB::table('group_room_seats')->where('room_id', $roomId)->where('user_id', $userId)->update([
                        'user_id' => null, 'microphone_enabled' => false, 'camera_enabled' => false, 'assigned_at' => null,
                    ]);
                }
            }

            $eventType = match ($data['action']) {
                'kick' => 'admin_participant_kicked',
                'ban' => 'admin_participant_banned',
                'mute' => 'admin_participant_muted',
                'unmute' => 'admin_participant_unmuted',
                default => 'admin_participant_unbanned',
            };
            $actionType = match ($data['action']) {
                'kick' => 'group_room_participant_kicked',
                'ban' => 'group_room_participant_banned',
                'mute' => 'group_room_participant_muted',
                'unmute' => 'group_room_participant_unmuted',
                default => 'group_room_participant_unbanned',
            };
            DB::table('group_room_events')->insert([
                'room_id' => $roomId, 'actor_user_id' => null, 'event_type' => $eventType,
                'payload' => json_encode([
                    'admin_user_id' => $admin->id, 'target_user_id' => $userId, 'reason' => $data['reason'],
                    'banned_until' => $bannedUntil?->toIso8601String(),
                    'microphone_muted' => in_array($data['action'], ['mute', 'unmute'], true) ? $data['action'] === 'mute' : null,
                ], JSON_THROW_ON_ERROR),
                'occurred_at' => $now,
            ]);
            DB::table('moderation_actions')->insert([
                'admin_user_id' => $admin->id, 'report_id' => null, 'target_type' => 'group_room_participant',
                'target_id' => $roomId, 'action_type' => $actionType, 'reason' => $data['reason'],
                'duration_seconds' => $data['action'] === 'ban' && isset($data['ban_minutes']) ? (int) $data['ban_minutes'] * 60 : null,
                'metadata' => json_encode([
                    'user_id' => $userId, 'banned_until' => $bannedUntil?->toIso8601String(),
                    'microphone_muted' => in_array($data['action'], ['mute', 'unmute'], true) ? $data['action'] === 'mute' : null,
                ], JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);
            $auditLogger->record($admin, 'group_room_participant.'.$data['action'], 'group_room_participant', $roomId,
                $before, [
                    'user_id' => $userId, 'reason' => $data['reason'], 'banned_until' => $bannedUntil?->toIso8601String(),
                    'microphone_muted' => in_array($data['action'], ['mute', 'unmute'], true) ? $data['action'] === 'mute' : null,
                ]);
        }, 1);

        $message = match ($data['action']) {
            'kick' => 'Participant was removed from the group room.',
            'ban' => 'Participant was removed and blocked from rejoining until the ban expires or is lifted.',
            'mute' => 'The participant microphone track was muted by the streaming provider.',
            'unmute' => 'The participant microphone track was unmuted by the streaming provider.',
            default => 'Group room ban was lifted; the participant can request a fresh token.',
        };

        return back()->with('status', $message);
    }
}
