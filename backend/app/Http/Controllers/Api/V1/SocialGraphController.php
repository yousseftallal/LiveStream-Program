<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SocialGraphController extends Controller
{
    public function follow(Request $request, int $userId): JsonResponse
    {
        abort_if($request->user()->id === $userId, 422, 'You cannot follow your own account.');
        abort_unless(DB::table('users')->where('id', $userId)->where('account_status', 'active')->exists(), 404);
        abort_if(DB::table('user_blocks')->where('blocker_user_id', $userId)->where('blocked_user_id', $request->user()->id)->exists(), 403, 'This account is unavailable.');

        DB::table('user_followers')->insertOrIgnore([
            'follower_user_id' => $request->user()->id,
            'followed_user_id' => $userId,
            'created_at' => now('UTC'),
        ]);

        return ApiResponse::success(['following' => true], 'Followed account');
    }

    public function unfollow(Request $request, int $userId): JsonResponse
    {
        DB::table('user_followers')->where('follower_user_id', $request->user()->id)->where('followed_user_id', $userId)->delete();

        return ApiResponse::success(['following' => false], 'Unfollowed account');
    }

    public function block(Request $request, int $userId): JsonResponse
    {
        abort_if($request->user()->id === $userId, 422, 'You cannot block your own account.');
        abort_unless(DB::table('users')->where('id', $userId)->exists(), 404);

        DB::transaction(function () use ($request, $userId): void {
            DB::table('user_blocks')->insertOrIgnore([
                'blocker_user_id' => $request->user()->id,
                'blocked_user_id' => $userId,
                'created_at' => now('UTC'),
            ]);
            DB::table('user_followers')->where(static function ($query) use ($request, $userId): void {
                $query->where('follower_user_id', $request->user()->id)->where('followed_user_id', $userId);
            })->orWhere(static function ($query) use ($request, $userId): void {
                $query->where('follower_user_id', $userId)->where('followed_user_id', $request->user()->id);
            })->delete();
            $lowId = min((int) $request->user()->id, $userId);
            $highId = max((int) $request->user()->id, $userId);
            DB::table('user_friends')->where('user_low_id', $lowId)->where('user_high_id', $highId)
                ->whereIn('status', ['pending', 'accepted'])->update(['status' => 'cancelled', 'responded_at' => now('UTC')]);
        });

        return ApiResponse::success(['blocked' => true], 'Account blocked');
    }

    public function unblock(Request $request, int $userId): JsonResponse
    {
        DB::table('user_blocks')->where('blocker_user_id', $request->user()->id)->where('blocked_user_id', $userId)->delete();

        return ApiResponse::success(['blocked' => false], 'Account unblocked');
    }

    public function report(Request $request, int $userId): JsonResponse
    {
        abort_if($request->user()->id === $userId, 422, 'You cannot report your own account.');
        abort_unless(DB::table('users')->where('id', $userId)->exists(), 404);
        $data = $request->validate([
            'reason_code' => ['required', 'string', 'max:48', Rule::in(['spam', 'harassment', 'impersonation', 'inappropriate_content', 'other'])],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);
        $reportId = DB::table('user_reports')->insertGetId([
            'reporter_user_id' => $request->user()->id,
            'reported_user_id' => $userId,
            'context_type' => null,
            'context_id' => null,
            'reason_code' => $data['reason_code'],
            'details' => $data['details'] ?? null,
            'status' => 'open',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        return ApiResponse::success(['report_id' => $reportId], 'Report submitted', 201);
    }
}
