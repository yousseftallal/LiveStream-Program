<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:80'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $viewerId = (int) $request->user()->id;
        $term = trim($data['q']);
        $pattern = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
        $users = DB::table('users')->leftJoin('user_profiles', 'user_profiles.user_id', '=', 'users.id')
            ->where('users.account_status', 'active')->whereNull('users.deleted_at')->where('users.id', '<>', $viewerId)
            ->where(static function ($query) use ($pattern): void {
                $query->where('users.username', 'like', $pattern)->orWhere('user_profiles.display_name', 'like', $pattern);
            })
            ->where(static function ($query) use ($viewerId): void {
                $query->where(static fn ($visible) => $visible->where('user_profiles.profile_visibility', 'public')
                    ->orWhereNull('user_profiles.profile_visibility'))
                    ->orWhere(static function ($followers) use ($viewerId): void {
                        $followers->where('user_profiles.profile_visibility', 'followers')
                            ->whereExists(static function ($follow) use ($viewerId): void {
                                $follow->selectRaw('1')->from('user_followers')
                                    ->whereColumn('user_followers.followed_user_id', 'users.id')
                                    ->where('user_followers.follower_user_id', $viewerId);
                            });
                    });
            })
            ->whereNotExists(static function ($blocked) use ($viewerId): void {
                $blocked->selectRaw('1')->from('user_blocks')->where(static function ($outgoing) use ($viewerId): void {
                    $outgoing->where('blocker_user_id', $viewerId)->whereColumn('blocked_user_id', 'users.id');
                })->orWhere(static function ($incoming) use ($viewerId): void {
                    $incoming->where('blocked_user_id', $viewerId)->whereColumn('blocker_user_id', 'users.id');
                });
            })
            ->orderBy('users.username')
            ->paginate(min(50, max(1, (int) ($data['per_page'] ?? 20))), [
                'users.id', 'users.username', 'user_profiles.display_name', 'user_profiles.avatar_url', 'user_profiles.country_code',
            ]);

        return ApiResponse::success($users->items(), meta: ApiResponse::pagination($users));
    }

    public function show(Request $request, User $user): JsonResponse
    {
        abort_unless($user->account_status === 'active', 404);
        $viewerId = (int) $request->user()->id;
        $blocked = DB::table('user_blocks')->where(static function ($query) use ($viewerId, $user): void {
            $query->where('blocker_user_id', $viewerId)->where('blocked_user_id', $user->id);
        })->orWhere(static function ($query) use ($viewerId, $user): void {
            $query->where('blocker_user_id', $user->id)->where('blocked_user_id', $viewerId);
        })->exists();
        abort_if($blocked, 404);
        $user->load('profile');
        $visibility = $user->profile?->profile_visibility ?? 'public';
        if ($viewerId !== (int) $user->id && $visibility !== 'public') {
            $canView = $visibility === 'followers' && DB::table('user_followers')
                ->where('follower_user_id', $viewerId)->where('followed_user_id', $user->id)->exists();
            abort_unless($canView, 404);
        }

        return ApiResponse::success([
            'user' => new UserResource($user),
            'stats' => [
                'following' => DB::table('user_followers')->where('follower_user_id', $user->id)->count(),
                'followers' => DB::table('user_followers')->where('followed_user_id', $user->id)->count(),
                'posts' => DB::table('social_posts')->where('user_id', $user->id)->where('status', 'published')->count(),
            ],
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $profile = $request->user()->profile()->firstOrCreate(
            ['user_id' => $request->user()->id],
            ['display_name' => $request->user()->username],
        );
        $profile->fill($request->validated())->save();

        return ApiResponse::success(new UserResource($request->user()->fresh()->load('profile')), 'Profile updated');
    }
}
