<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreatePostRequest;
use App\Http\Resources\Api\V1\PostResource;
use App\Models\SocialPost;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FeedController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $blockedIds = DB::table('user_blocks')->where('blocker_user_id', $userId)->select('blocked_user_id')
            ->union(DB::table('user_blocks')->where('blocked_user_id', $userId)->select('blocker_user_id'));
        $query = SocialPost::query()
            ->where('social_posts.status', 'published')
            ->where(static function ($visibility) use ($userId): void {
                $visibility->where('visibility', 'public')
                    ->orWhere(static function ($followers) use ($userId): void {
                        $followers->where('visibility', 'followers')
                            ->whereExists(static function ($following) use ($userId): void {
                                $following->selectRaw('1')->from('user_followers')
                                    ->whereColumn('user_followers.followed_user_id', 'social_posts.user_id')
                                    ->where('user_followers.follower_user_id', $userId);
                            });
                    })
                    ->orWhere('user_id', $userId);
            })
            ->whereNotIn('social_posts.user_id', $blockedIds)
            ->with(['user.profile', 'media', 'poll.options'])
            ->addSelect([
                'like_count' => DB::table('post_likes')->selectRaw('COUNT(*)')->whereColumn('post_likes.post_id', 'social_posts.id'),
                'comment_count' => DB::table('post_comments')->selectRaw('COUNT(*)')->whereColumn('post_comments.post_id', 'social_posts.id')->whereNull('post_comments.deleted_at'),
                'liked_by_me' => DB::table('post_likes')->selectRaw('COUNT(*)')->whereColumn('post_likes.post_id', 'social_posts.id')->where('post_likes.user_id', $userId),
            ])
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        $posts = $query->paginate(min(30, max(1, $request->integer('per_page', 15))));

        return ApiResponse::success(PostResource::collection($posts)->response()->getData(true)['data'], meta: ApiResponse::pagination($posts));
    }

    public function store(CreatePostRequest $request): JsonResponse
    {
        $data = $request->validated();
        $post = DB::transaction(function () use ($request, $data): SocialPost {
            $post = SocialPost::query()->create([
                'user_id' => $request->user()->id,
                'content_text' => $data['content_text'] ?? null,
                'content_format' => 'post',
                'visibility' => $data['visibility'] ?? 'public',
                'status' => 'published',
                'published_at' => now('UTC'),
            ]);

            if (isset($data['poll'])) {
                $poll = $post->poll()->create([
                    'question' => $data['poll']['question'],
                    'allows_multiple' => (bool) ($data['poll']['allows_multiple'] ?? false),
                    'status' => 'open',
                    'closes_at' => $data['poll']['closes_at'] ?? null,
                ]);

                foreach ($data['poll']['options'] as $index => $option) {
                    $poll->options()->create(['option_text' => $option, 'sort_order' => $index]);
                }
            }

            return $post;
        });

        $post->load(['user.profile', 'media', 'poll.options']);

        return ApiResponse::success(new PostResource($post), 'Post created', 201);
    }

    public function like(Request $request, int $postId): JsonResponse
    {
        abort_unless(DB::table('social_posts')->where('id', $postId)->where('status', 'published')->exists(), 404);
        $liked = DB::table('post_likes')->where('post_id', $postId)->where('user_id', $request->user()->id)->exists();

        if ($liked) {
            DB::table('post_likes')->where('post_id', $postId)->where('user_id', $request->user()->id)->delete();
        } else {
            DB::table('post_likes')->insertOrIgnore(['post_id' => $postId, 'user_id' => $request->user()->id, 'created_at' => now('UTC')]);
        }

        return ApiResponse::success(['liked' => ! $liked], $liked ? 'Post unliked' : 'Post liked');
    }

    public function comment(Request $request, int $postId): JsonResponse
    {
        abort_unless(DB::table('social_posts')->where('id', $postId)->where('status', 'published')->exists(), 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $commentId = DB::table('post_comments')->insertGetId([
            'post_id' => $postId, 'user_id' => $request->user()->id, 'parent_comment_id' => null,
            'body' => $data['body'], 'status' => 'visible', 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
        ]);

        return ApiResponse::success(['id' => $commentId], 'Comment added', 201);
    }

    public function share(Request $request, int $postId): JsonResponse
    {
        abort_unless(DB::table('social_posts')->where('id', $postId)->where('status', 'published')->exists(), 404);
        $shareId = DB::table('post_shares')->insertGetId([
            'post_id' => $postId, 'user_id' => $request->user()->id, 'share_target' => 'internal', 'created_at' => now('UTC'),
        ]);

        return ApiResponse::success(['id' => $shareId], 'Post shared', 201);
    }
}
