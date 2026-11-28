<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreateLiveRoomRequest;
use App\Http\Resources\Api\V1\LiveRoomResource;
use App\Models\LiveRoom;
use App\Services\FeatureFlags;
use App\Services\Live\LiveBroadcastEligibility;
use App\Services\Streaming\StreamingProvider;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LiveRoomController extends Controller
{
    public function __construct(
        private readonly StreamingProvider $streamingProvider,
        private readonly FeatureFlags $features,
        private readonly LiveBroadcastEligibility $eligibility,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'filter' => ['sometimes', 'string', 'in:explore,following,for_you,new,nearby'],
            'country_code' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha:ascii'],
            'category_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:30'],
        ]);
        $filter = $data['filter'] ?? 'explore';
        $user = $request->user();
        $userId = $user?->id;

        if (in_array($filter, ['following', 'for_you', 'nearby'], true)) {
            abort_unless($userId !== null, 401, 'Sign in to use this live filter.');
        }

        $query = LiveRoom::query()
            ->where('status', 'live')
            ->with(['host.profile']);

        if ($filter === 'following') {
            $query->whereIn('visibility', ['public', 'followers'])
                ->whereExists(static function ($followers) use ($userId): void {
                    $followers->selectRaw('1')->from('user_followers')
                        ->whereColumn('user_followers.followed_user_id', 'live_rooms.host_user_id')
                        ->where('user_followers.follower_user_id', $userId);
                });
        } else {
            $query->where('visibility', 'public');
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        if ($filter === 'nearby') {
            $user?->loadMissing('profile');
            $countryCode = strtoupper((string) $user?->profile?->country_code);
            $city = trim((string) $user?->profile?->city);

            if ($countryCode === '') {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('host.profile', static function ($profile) use ($countryCode, $city): void {
                    $profile->where('country_code', $countryCode);
                    if ($city !== '') {
                        $profile->where('city', $city);
                    }
                });
            }
        } elseif ($request->filled('country_code')) {
            $countryCode = strtoupper($request->string('country_code')->toString());
            $query->whereHas('host.profile', static fn ($profile) => $profile->where('country_code', $countryCode));
        }

        if ($filter === 'new') {
            $query->where('started_at', '>=', now('UTC')->subDay())
                ->orderByDesc('started_at')
                ->orderByDesc('current_viewer_count');
        } elseif ($filter === 'for_you' && $userId !== null) {
            $preferredCategories = DB::table('live_room_viewers')
                ->join('live_rooms as watched_rooms', 'watched_rooms.id', '=', 'live_room_viewers.room_id')
                ->where('live_room_viewers.user_id', $userId)
                ->where('live_room_viewers.watch_seconds', '>', 0)
                ->whereNotNull('watched_rooms.category_id')
                ->groupBy('watched_rooms.category_id')
                ->orderByRaw('SUM(live_room_viewers.watch_seconds) DESC')
                ->limit(3)
                ->pluck('watched_rooms.category_id')
                ->map(static fn ($categoryId): int => (int) $categoryId)
                ->all();

            if ($preferredCategories !== []) {
                $placeholders = implode(', ', array_fill(0, count($preferredCategories), '?'));
                $query->orderByRaw("CASE WHEN live_rooms.category_id IN ($placeholders) THEN 0 ELSE 1 END", $preferredCategories);
            }

            $query->orderByDesc('current_viewer_count')->orderByDesc('started_at');
        } else {
            $query->orderByDesc('current_viewer_count')->orderByDesc('started_at');
        }

        $rooms = $query->paginate($data['per_page'] ?? 20);

        return ApiResponse::success(LiveRoomResource::collection($rooms)->response()->getData(true)['data'], meta: ApiResponse::pagination($rooms));
    }

    public function store(CreateLiveRoomRequest $request): JsonResponse
    {
        $this->ensureEnabled();
        $requirements = $this->eligibility->assertEligible($request->user());
        $roomName = 'live-'.(string) Str::ulid();
        $room = LiveRoom::query()->create([
            'host_user_id' => $request->user()->id,
            'category_id' => $request->validated('category_id'),
            'title' => $request->validated('title'),
            'cover_url' => $requirements['cover_image']['url'],
            'status' => 'scheduled',
            'provider' => 'livekit',
            'provider_channel_id' => $roomName,
            'provider_metadata' => ['mode' => $this->streamingProvider->mode()],
            'visibility' => $request->validated('visibility', 'public'),
        ]);

        return ApiResponse::success(new LiveRoomResource($room->load('host.profile')), 'Room created; it must be started before viewers can join', 201);
    }

    public function start(Request $request, LiveRoom $room): JsonResponse
    {
        $this->ensureEnabled();
        abort_unless($room->host_user_id === $request->user()->id, 403);
        $this->eligibility->assertEligible($request->user());
        $token = DB::transaction(function () use ($request, $room): string {
            $lockedRoom = LiveRoom::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedRoom->status === 'scheduled', 409, 'This room cannot be started in its current state.');
            $this->streamingProvider->createRoom($lockedRoom->provider_channel_id);
            $lockedRoom->forceFill(['status' => 'live', 'started_at' => now('UTC')])->save();
            DB::table('live_room_participants')->insert([
                'room_id' => $lockedRoom->id,
                'user_id' => $request->user()->id,
                'role' => 'host',
                'joined_at' => now('UTC'),
                'left_at' => null,
                'metadata' => json_encode(['provider' => $this->streamingProvider->mode()], JSON_THROW_ON_ERROR),
            ]);

            return $this->streamingProvider->createToken($lockedRoom->provider_channel_id, (string) $request->user()->id, true);
        }, 3);

        return ApiResponse::success(['room' => new LiveRoomResource($room->fresh()->load('host.profile')), 'stream_token' => $token, 'provider_mode' => $this->streamingProvider->mode()], 'Live stream started');
    }

    public function join(Request $request, LiveRoom $room): JsonResponse
    {
        $this->ensureEnabled();
        $viewer = DB::transaction(function () use ($request, $room): object {
            $lockedRoom = LiveRoom::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedRoom->status === 'live', 409, 'This room is not live.');
            abort_if(DB::table('live_room_user_bans')->where('room_id', $lockedRoom->id)->where('user_id', $request->user()->id)
                ->whereNull('revoked_at')->where(static function ($query): void {
                    $query->whereNull('banned_until')->orWhere('banned_until', '>', now('UTC'));
                })->exists(), 403, 'You are not allowed to join this live room.');
            abort_if($lockedRoom->host_user_id !== $request->user()->id && DB::table('user_blocks')->where(static function ($query) use ($request, $lockedRoom): void {
                $query->where('blocker_user_id', $lockedRoom->host_user_id)->where('blocked_user_id', $request->user()->id);
            })->orWhere(static function ($query) use ($request, $lockedRoom): void {
                $query->where('blocker_user_id', $request->user()->id)->where('blocked_user_id', $lockedRoom->host_user_id);
            })->exists(), 403, 'This room is unavailable.');
            abort_if($lockedRoom->visibility === 'private' && $lockedRoom->host_user_id !== $request->user()->id, 403);
            abort_if($lockedRoom->visibility === 'followers' && $lockedRoom->host_user_id !== $request->user()->id && ! DB::table('user_followers')->where('follower_user_id', $request->user()->id)->where('followed_user_id', $lockedRoom->host_user_id)->exists(), 403);

            $sessionId = (string) Str::uuid();
            DB::table('live_room_viewers')->insert([
                'room_id' => $lockedRoom->id,
                'user_id' => $request->user()->id,
                'session_uuid' => $sessionId,
                'joined_at' => now('UTC'),
                'left_at' => null,
            ]);
            $viewerCount = (int) $lockedRoom->current_viewer_count + 1;
            $lockedRoom->forceFill([
                'current_viewer_count' => $viewerCount,
                'peak_viewer_count' => max((int) $lockedRoom->peak_viewer_count, $viewerCount),
            ])->save();

            return (object) ['session_id' => $sessionId, 'provider_channel_id' => $lockedRoom->provider_channel_id];
        }, 3);
        $token = $this->streamingProvider->createToken($viewer->provider_channel_id, (string) $request->user()->id, false);

        return ApiResponse::success(['session_id' => $viewer->session_id, 'stream_token' => $token, 'provider_mode' => $this->streamingProvider->mode()], 'Joined live room');
    }

    public function leave(Request $request, LiveRoom $room): JsonResponse
    {
        $data = $request->validate(['session_id' => ['required', 'uuid']]);
        DB::transaction(function () use ($request, $room, $data): void {
            $viewer = DB::table('live_room_viewers')->where('room_id', $room->id)->where('user_id', $request->user()->id)
                ->where('session_uuid', $data['session_id'])->whereNull('left_at')->lockForUpdate()->first();
            abort_unless($viewer !== null, 404);
            $now = now('UTC');
            $updated = DB::table('live_room_viewers')->where('id', $viewer->id)->whereNull('left_at')->update([
                'left_at' => $now,
                'watch_seconds' => max(0, $now->getTimestamp() - strtotime((string) $viewer->joined_at)),
            ]);

            if ($updated === 1) {
                DB::table('live_rooms')->where('id', $room->id)->update([
                    'current_viewer_count' => DB::raw('GREATEST(current_viewer_count - 1, 0)'),
                    'updated_at' => $now,
                ]);
            }
        }, 3);

        return ApiResponse::success(null, 'Left live room');
    }

    public function end(Request $request, LiveRoom $room): JsonResponse
    {
        abort_unless($room->host_user_id === $request->user()->id, 403);
        abort_unless($room->status === 'live', 409, 'This room is not live.');
        $this->streamingProvider->endRoom($room->provider_channel_id);
        $now = now('UTC');
        DB::transaction(function () use ($room, $now): void {
            DB::table('live_rooms')->where('id', $room->id)->where('status', 'live')->update([
                'status' => 'ended', 'ended_at' => $now, 'current_viewer_count' => 0, 'updated_at' => $now,
            ]);
            DB::table('live_room_viewers')->where('room_id', $room->id)->whereNull('left_at')->update(['left_at' => $now]);
            DB::table('live_room_participants')->where('room_id', $room->id)->whereNull('left_at')->update(['left_at' => $now]);
        });

        return ApiResponse::success(new LiveRoomResource($room->fresh()), 'Live stream ended');
    }

    private function ensureEnabled(): void
    {
        abort_unless($this->features->enabled('live_rooms'), 503, 'Live rooms are temporarily unavailable.');
    }
}
