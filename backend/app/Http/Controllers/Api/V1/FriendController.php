<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FriendController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $friendships = DB::table('user_friends')->where('status', 'accepted')
            ->where(static fn ($query) => $query->where('user_low_id', $userId)->orWhere('user_high_id', $userId))
            ->orderByDesc('responded_at')
            ->paginate(min(100, max(1, $request->integer('per_page', 30))));

        return ApiResponse::success($this->withOtherUsers($friendships, $userId), meta: ApiResponse::pagination($friendships));
    }

    public function requests(Request $request): JsonResponse
    {
        $data = $request->validate(['direction' => ['required', 'in:incoming,outgoing']]);
        $userId = (int) $request->user()->id;
        $query = DB::table('user_friends')->where('status', 'pending')
            ->where(static fn ($query) => $query->where('user_low_id', $userId)->orWhere('user_high_id', $userId));
        $data['direction'] === 'incoming'
            ? $query->where('requested_by', '<>', $userId)
            : $query->where('requested_by', $userId);
        $friendships = $query->orderByDesc('requested_at')->paginate(min(100, max(1, $request->integer('per_page', 30))));

        return ApiResponse::success($this->withOtherUsers($friendships, $userId), meta: ApiResponse::pagination($friendships));
    }

    public function sendRequest(Request $request, int $userId): JsonResponse
    {
        $actorId = (int) $request->user()->id;
        abort_if($actorId === $userId, 422, 'You cannot send a friend request to yourself.');
        $result = DB::transaction(function () use ($actorId, $userId): array {
            $lockedUsers = DB::table('users')->whereIn('id', [$actorId, $userId])->orderBy('id')->lockForUpdate()->get(['id', 'account_status']);
            abort_unless($lockedUsers->count() === 2 && $lockedUsers->every(static fn (object $user): bool => $user->account_status === 'active'), 404);
            [$lowId, $highId] = $actorId < $userId ? [$actorId, $userId] : [$userId, $actorId];
            $this->assertNotBlocked($lowId, $highId);
            $existing = DB::table('user_friends')->where('user_low_id', $lowId)->where('user_high_id', $highId)->lockForUpdate()->first();
            if ($existing !== null) {
                abort_if($existing->status === 'accepted', 409, 'These accounts are already friends.');
                if ($existing->status === 'pending') {
                    abort_if((int) $existing->requested_by !== $actorId, 409, 'An incoming friend request is waiting for your response.');

                    return ['friendship_id' => (int) $existing->id, 'status' => 'pending', 'duplicate' => true];
                }
                DB::table('user_friends')->where('id', $existing->id)->update([
                    'requested_by' => $actorId, 'status' => 'pending', 'requested_at' => now('UTC'), 'responded_at' => null,
                ]);

                return ['friendship_id' => (int) $existing->id, 'status' => 'pending', 'duplicate' => false];
            }

            $friendshipId = (int) DB::table('user_friends')->insertGetId([
                'user_low_id' => $lowId, 'user_high_id' => $highId, 'requested_by' => $actorId,
                'status' => 'pending', 'requested_at' => now('UTC'), 'responded_at' => null,
            ]);

            return ['friendship_id' => $friendshipId, 'status' => 'pending', 'duplicate' => false];
        }, 3);

        return ApiResponse::success($result, $result['duplicate'] ? 'Friend request already sent' : 'Friend request sent', $result['duplicate'] ? 200 : 201);
    }

    public function accept(Request $request, int $friendshipId): JsonResponse
    {
        return $this->respond($request, $friendshipId, 'accepted');
    }

    public function decline(Request $request, int $friendshipId): JsonResponse
    {
        return $this->respond($request, $friendshipId, 'declined');
    }

    public function cancel(Request $request, int $friendshipId): JsonResponse
    {
        $userId = (int) $request->user()->id;
        DB::transaction(function () use ($friendshipId, $userId): void {
            $friendship = DB::table('user_friends')->where('id', $friendshipId)->lockForUpdate()->first();
            abort_unless($friendship !== null && (int) $friendship->requested_by === $userId, 404);
            abort_unless($friendship->status === 'pending', 409, 'Only a pending friend request can be cancelled.');
            DB::table('user_friends')->where('id', $friendshipId)->update(['status' => 'cancelled', 'responded_at' => now('UTC')]);
        }, 3);

        return ApiResponse::success(['friendship_id' => $friendshipId, 'status' => 'cancelled'], 'Friend request cancelled');
    }

    public function remove(Request $request, int $userId): JsonResponse
    {
        $actorId = (int) $request->user()->id;
        abort_if($actorId === $userId, 422, 'You cannot remove yourself as a friend.');
        [$lowId, $highId] = $actorId < $userId ? [$actorId, $userId] : [$userId, $actorId];
        DB::transaction(function () use ($lowId, $highId): void {
            $friendship = DB::table('user_friends')->where('user_low_id', $lowId)->where('user_high_id', $highId)->lockForUpdate()->first();
            abort_unless($friendship !== null && $friendship->status === 'accepted', 404);
            DB::table('user_friends')->where('id', $friendship->id)->update(['status' => 'cancelled', 'responded_at' => now('UTC')]);
        }, 3);

        return ApiResponse::success(['friend_user_id' => $userId, 'status' => 'removed'], 'Friend removed');
    }

    private function respond(Request $request, int $friendshipId, string $status): JsonResponse
    {
        $userId = (int) $request->user()->id;
        DB::transaction(function () use ($friendshipId, $userId, $status): void {
            $friendship = DB::table('user_friends')->where('id', $friendshipId)->lockForUpdate()->first();
            abort_unless($friendship !== null && ($userId === (int) $friendship->user_low_id || $userId === (int) $friendship->user_high_id), 404);
            abort_unless($friendship->status === 'pending' && (int) $friendship->requested_by !== $userId, 409, 'Only the recipient may respond to this pending request.');
            $this->assertNotBlocked((int) $friendship->user_low_id, (int) $friendship->user_high_id);
            DB::table('user_friends')->where('id', $friendshipId)->update(['status' => $status, 'responded_at' => now('UTC')]);
        }, 3);

        return ApiResponse::success(['friendship_id' => $friendshipId, 'status' => $status], $status === 'accepted' ? 'Friend request accepted' : 'Friend request declined');
    }

    private function withOtherUsers(object $friendships, int $userId): array
    {
        $rows = collect($friendships->items());
        $otherIds = $rows->map(static fn (object $friendship): int => (int) ((int) $friendship->user_low_id === $userId ? $friendship->user_high_id : $friendship->user_low_id));
        $blockedIds = DB::table('user_blocks')->where('blocker_user_id', $userId)->pluck('blocked_user_id')
            ->merge(DB::table('user_blocks')->where('blocked_user_id', $userId)->pluck('blocker_user_id'))->map(static fn (mixed $id): int => (int) $id);
        $users = DB::table('users')->leftJoin('user_profiles', 'user_profiles.user_id', '=', 'users.id')
            ->whereIn('users.id', $otherIds)->whereNotIn('users.id', $blockedIds)->where('users.account_status', 'active')->whereNull('users.deleted_at')
            ->get(['users.id', 'users.username', 'user_profiles.display_name', 'user_profiles.avatar_url'])->keyBy('id');

        return $rows->filter(fn (object $friendship): bool => $users->has((int) $friendship->user_low_id === $userId ? $friendship->user_high_id : $friendship->user_low_id))
            ->map(static function (object $friendship) use ($users, $userId): array {
                $otherId = (int) ((int) $friendship->user_low_id === $userId ? $friendship->user_high_id : $friendship->user_low_id);

                return [
                    'friendship_id' => (int) $friendship->id,
                    'status' => $friendship->status,
                    'requested_by' => (int) $friendship->requested_by,
                    'requested_at' => $friendship->requested_at,
                    'responded_at' => $friendship->responded_at,
                    'user' => $users->get($otherId),
                ];
            })->values()->all();
    }

    private function assertNotBlocked(int $lowId, int $highId): void
    {
        $blocked = DB::table('user_blocks')->where(static function ($query) use ($lowId, $highId): void {
            $query->where('blocker_user_id', $lowId)->where('blocked_user_id', $highId);
        })->orWhere(static function ($query) use ($lowId, $highId): void {
            $query->where('blocker_user_id', $highId)->where('blocked_user_id', $lowId);
        })->exists();
        abort_if($blocked, 403, 'This account is unavailable.');
    }
}
