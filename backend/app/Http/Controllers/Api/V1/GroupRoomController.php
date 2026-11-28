<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Streaming\StreamingProvider;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GroupRoomController extends Controller
{
    public function __construct(private readonly StreamingProvider $streamingProvider) {}

    public function index(Request $request): JsonResponse
    {
        $rooms = DB::table('group_rooms')->leftJoin('users', 'users.id', '=', 'group_rooms.owner_user_id')
            ->leftJoin('user_profiles', 'user_profiles.user_id', '=', 'users.id')
            ->where('group_rooms.status', 'live')->where('group_rooms.is_public', true)
            ->orderByDesc('group_rooms.started_at')->paginate(min(30, max(1, $request->integer('per_page', 15))), [
                'group_rooms.id', 'group_rooms.title', 'group_rooms.room_type', 'group_rooms.max_participants', 'group_rooms.started_at',
                'users.id AS owner_user_id', 'users.username', 'user_profiles.display_name', 'user_profiles.avatar_url',
            ]);

        return ApiResponse::success($rooms->items(), meta: ApiResponse::pagination($rooms));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'room_type' => ['required', 'in:audio,video'],
            'max_participants' => ['sometimes', 'integer', 'min:2', 'max:20'],
            'is_public' => ['sometimes', 'boolean'],
        ]);
        $channelId = 'group-'.(string) Str::ulid();
        $this->streamingProvider->createRoom($channelId);
        $roomId = DB::transaction(function () use ($request, $data, $channelId): int {
            $now = now('UTC');
            $roomId = DB::table('group_rooms')->insertGetId([
                'owner_user_id' => $request->user()->id, 'title' => $data['title'], 'room_type' => $data['room_type'],
                'status' => 'live', 'provider' => 'livekit', 'provider_channel_id' => $channelId,
                'max_participants' => $data['max_participants'] ?? 12, 'is_public' => $data['is_public'] ?? true,
                'started_at' => $now, 'ended_at' => null, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('group_room_participants')->insert([
                'room_id' => $roomId, 'user_id' => $request->user()->id, 'joined_at' => $now, 'left_at' => null,
                'microphone_muted' => true, 'camera_enabled' => false,
            ]);
            for ($seat = 1; $seat <= (int) ($data['max_participants'] ?? 12); $seat++) {
                DB::table('group_room_seats')->insert([
                    'room_id' => $roomId, 'seat_number' => $seat, 'user_id' => null,
                    'microphone_enabled' => false, 'camera_enabled' => false, 'assigned_at' => null,
                ]);
            }

            return $roomId;
        });
        $token = $this->streamingProvider->createToken($channelId, (string) $request->user()->id, true);

        return ApiResponse::success(['room' => DB::table('group_rooms')->where('id', $roomId)->first(), 'stream_token' => $token, 'provider_mode' => $this->streamingProvider->mode()], 'Group room created', 201);
    }

    public function join(Request $request, int $roomId): JsonResponse
    {
        $room = DB::transaction(function () use ($request, $roomId): object {
            $room = DB::table('group_rooms')->where('id', $roomId)->lockForUpdate()->first();
            abort_unless($room !== null && $room->status === 'live', 404);
            abort_unless($room->is_public || (int) $room->owner_user_id === (int) $request->user()->id, 403);
            abort_if(DB::table('group_room_user_bans')->where('room_id', $roomId)->where('user_id', $request->user()->id)
                ->whereNull('revoked_at')->where(static function ($query): void {
                    $query->whereNull('banned_until')->orWhere('banned_until', '>', now('UTC'));
                })->exists(), 403, 'You are not allowed to join this group room.');
            $exists = DB::table('group_room_participants')->where('room_id', $roomId)->where('user_id', $request->user()->id)->whereNull('left_at')->exists();
            abort_if($exists, 409, 'You are already in this room.');
            $activeCount = DB::table('group_room_participants')->where('room_id', $roomId)->whereNull('left_at')->count();
            abort_if($activeCount >= $room->max_participants, 409, 'This room has reached its participant limit.');
            DB::table('group_room_participants')->insert([
                'room_id' => $roomId, 'user_id' => $request->user()->id, 'joined_at' => now('UTC'), 'left_at' => null,
                'microphone_muted' => true, 'camera_enabled' => false,
            ]);

            return $room;
        }, 3);
        $token = $this->streamingProvider->createToken($room->provider_channel_id, (string) $request->user()->id, false);

        return ApiResponse::success(['room_id' => $roomId, 'stream_token' => $token, 'provider_mode' => $this->streamingProvider->mode()], 'Joined group room');
    }

    public function refreshToken(Request $request, int $roomId): JsonResponse
    {
        $room = DB::table('group_rooms')->where('id', $roomId)->where('status', 'live')->first();
        abort_unless($room !== null, 404);

        $participant = DB::table('group_room_participants')->where('room_id', $roomId)
            ->where('user_id', $request->user()->id)->whereNull('left_at')->exists();
        abort_unless($participant, 403);

        $seat = DB::table('group_room_seats')->where('room_id', $roomId)->where('user_id', $request->user()->id)->first();
        $canPublish = (int) $room->owner_user_id === (int) $request->user()->id
            || ($seat !== null && ((bool) $seat->microphone_enabled || (bool) $seat->camera_enabled));

        return ApiResponse::success([
            'room_id' => $roomId,
            'stream_token' => $this->streamingProvider->createToken($room->provider_channel_id, (string) $request->user()->id, $canPublish),
            'provider_mode' => $this->streamingProvider->mode(),
            'can_publish' => $canPublish,
        ], 'Streaming token refreshed');
    }

    public function leave(Request $request, int $roomId): JsonResponse
    {
        $participant = DB::table('group_room_participants')->where('room_id', $roomId)->where('user_id', $request->user()->id)->whereNull('left_at')->first();
        abort_unless($participant !== null, 404);
        abort_if(DB::table('group_rooms')->where('id', $roomId)->where('owner_user_id', $request->user()->id)->exists(), 409, 'The owner must end the room instead of leaving it.');
        DB::transaction(function () use ($roomId, $request): void {
            DB::table('group_room_participants')->where('room_id', $roomId)->where('user_id', $request->user()->id)->whereNull('left_at')->update(['left_at' => now('UTC')]);
            DB::table('group_room_seats')->where('room_id', $roomId)->where('user_id', $request->user()->id)->update([
                'user_id' => null, 'microphone_enabled' => false, 'camera_enabled' => false, 'assigned_at' => null,
            ]);
        });

        return ApiResponse::success(null, 'Left group room');
    }

    public function takeSeat(Request $request, int $roomId, int $seatNumber): JsonResponse
    {
        $updated = DB::transaction(function () use ($request, $roomId, $seatNumber): int {
            $room = DB::table('group_rooms')->where('id', $roomId)->where('status', 'live')->lockForUpdate()->first();
            abort_unless($room !== null, 404);
            abort_unless(DB::table('group_room_participants')->where('room_id', $roomId)->where('user_id', $request->user()->id)->whereNull('left_at')->exists(), 403);
            $seat = DB::table('group_room_seats')->where('room_id', $roomId)->where('seat_number', $seatNumber)->lockForUpdate()->first();
            abort_unless($seat !== null, 404);
            abort_if($seat->user_id !== null && (int) $seat->user_id !== (int) $request->user()->id, 409, 'This seat is occupied.');
            abort_if(DB::table('group_room_seats')->where('room_id', $roomId)->where('user_id', $request->user()->id)->where('seat_number', '<>', $seatNumber)->exists(), 409, 'Leave your current seat before taking another one.');

            return DB::table('group_room_seats')->where('room_id', $roomId)->where('seat_number', $seatNumber)->update([
                'user_id' => $request->user()->id, 'microphone_enabled' => false,
                'camera_enabled' => false, 'assigned_at' => now('UTC'),
            ]);
        }, 3);

        return ApiResponse::success(['room_id' => $roomId, 'seat_number' => $seatNumber, 'assigned' => $updated > 0], 'Seat requested; microphone remains muted until the host enables it');
    }

    public function moderateSeat(Request $request, int $roomId, int $userId): JsonResponse
    {
        $data = $request->validate(['microphone_enabled' => ['required', 'boolean'], 'camera_enabled' => ['sometimes', 'boolean']]);
        abort_unless(DB::table('group_rooms')->where('id', $roomId)->where('owner_user_id', $request->user()->id)->where('status', 'live')->exists(), 403);
        $updated = DB::table('group_room_seats')->where('room_id', $roomId)->where('user_id', $userId)->update([
            'microphone_enabled' => $data['microphone_enabled'], 'camera_enabled' => (bool) ($data['camera_enabled'] ?? false),
        ]);
        abort_unless($updated > 0, 404, 'The participant does not hold a seat in this room.');

        return ApiResponse::success(['user_id' => $userId, 'microphone_enabled' => $data['microphone_enabled'], 'camera_enabled' => (bool) ($data['camera_enabled'] ?? false)], 'Seat permissions updated');
    }

    public function end(Request $request, int $roomId): JsonResponse
    {
        $room = DB::table('group_rooms')->where('id', $roomId)->where('owner_user_id', $request->user()->id)->where('status', 'live')->first();
        abort_unless($room !== null, 404);
        $this->streamingProvider->endRoom($room->provider_channel_id);
        DB::transaction(function () use ($roomId): void {
            $now = now('UTC');
            DB::table('group_rooms')->where('id', $roomId)->update(['status' => 'ended', 'ended_at' => $now, 'updated_at' => $now]);
            DB::table('group_room_participants')->where('room_id', $roomId)->whereNull('left_at')->update(['left_at' => $now]);
            DB::table('group_room_seats')->where('room_id', $roomId)->update(['user_id' => null, 'microphone_enabled' => false, 'camera_enabled' => false, 'assigned_at' => null]);
        });

        return ApiResponse::success(['room_id' => $roomId, 'status' => 'ended'], 'Group room ended');
    }
}
