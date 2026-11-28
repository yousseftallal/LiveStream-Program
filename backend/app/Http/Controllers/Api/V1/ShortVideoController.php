<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessShortVideoUpload;
use App\Services\FeatureFlags;
use App\Support\ApiResponse;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ShortVideoController extends Controller
{
    public function __construct(private readonly FeatureFlags $features) {}

    public function index(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $filters = $request->validate([
            'category_id' => ['nullable', 'integer', Rule::exists('video_categories', 'id')->where(static fn ($query) => $query->where('is_active', true))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:30'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $userId = (int) $request->user()->id;
        $blockedIds = DB::table('user_blocks')->where('blocker_user_id', $userId)->select('blocked_user_id')
            ->union(DB::table('user_blocks')->where('blocked_user_id', $userId)->select('blocker_user_id'));
        $videos = $this->visiblePostsQuery($userId)
            ->whereNotIn('social_posts.user_id', $blockedIds)
            ->when(isset($filters['category_id']), static fn ($query) => $query->where('social_posts.category_id', $filters['category_id']))
            ->orderByDesc('social_posts.published_at')->orderByDesc('social_posts.id')
            ->paginate((int) ($filters['per_page'] ?? 15));

        return ApiResponse::success(collect($videos->items())->map(fn (object $post): array => $this->present($post, $userId)),
            meta: ApiResponse::pagination($videos));
    }

    public function categories(): JsonResponse
    {
        $this->ensureEnabled();

        return ApiResponse::success(DB::table('video_categories')->where('is_active', true)->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'slug', 'name', 'sort_order'])->map(static fn (object $category): array => [
                'id' => (int) $category->id, 'slug' => $category->slug, 'name' => $category->name, 'sort_order' => (int) $category->sort_order,
            ]));
    }

    public function show(Request $request, int $postId): JsonResponse
    {
        $this->ensureEnabled();
        $post = $this->findVisiblePost($request, $postId);

        return ApiResponse::success($this->present($post, (int) $request->user()->id));
    }

    public function upload(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        abort_unless($request->user()->account_status === 'active', 403, 'An active account is required to upload videos.');
        $data = $request->validate([
            'video' => ['required', 'file', 'mimes:mp4,mov,webm', 'mimetypes:video/mp4,video/quicktime,video/webm',
                'max:'.max(1, (int) config('videos.max_upload_kilobytes', 102400))],
            'description' => ['nullable', 'string', 'max:2000'],
            'visibility' => ['nullable', Rule::in(['public', 'followers', 'private'])],
            'category_id' => ['nullable', 'integer', Rule::exists('video_categories', 'id')->where(static fn ($query) => $query->where('is_active', true))],
        ]);

        $file = $data['video'];
        $disk = (string) config('videos.disk', 'local');
        $extension = strtolower($file->extension() ?: 'mp4');
        $storageKey = 'short-videos/'.$request->user()->id.'/'.Str::uuid().'.'.$extension;
        abort_unless(Storage::disk($disk)->putFileAs(dirname($storageKey), $file, basename($storageKey)), 503,
            'The private video storage could not accept this upload.');

        try {
            $mediaId = DB::transaction(function () use ($request, $data, $file, $storageKey): int {
                $now = now('UTC');
                $postId = DB::table('social_posts')->insertGetId([
                    'user_id' => $request->user()->id, 'content_text' => $data['description'] ?? null,
                    'content_format' => 'short_video', 'visibility' => $data['visibility'] ?? 'public',
                    'category_id' => $data['category_id'] ?? null,
                    'status' => 'draft', 'published_at' => null, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null,
                ]);
                $mediaId = (int) DB::table('post_media')->insertGetId([
                    'post_id' => $postId, 'media_type' => 'video', 'processing_status' => 'queued',
                    'storage_key' => $storageKey, 'thumbnail_key' => null,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream', 'byte_size' => $file->getSize(),
                    'duration_ms' => null, 'width_px' => null, 'height_px' => null, 'sort_order' => 0, 'created_at' => $now,
                ]);

                ProcessShortVideoUpload::dispatch($mediaId)
                    ->onConnection('video_database')
                    ->onQueue('videos')
                    ->afterCommit();

                return $mediaId;
            }, 3);
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($storageKey);
            throw $exception;
        }

        $media = DB::table('post_media')->where('id', $mediaId)->first();
        $postId = (int) $media->post_id;

        return ApiResponse::success([
            'id' => $postId, 'status' => 'draft', 'category_id' => $data['category_id'] ?? null,
            'processing_status' => $media->processing_status,
            'message' => $media->processing_status === 'unavailable'
                ? 'Video stored privately. Configure a video processor before it can be reviewed for publication.'
                : 'Video stored privately and queued for processing.',
        ], 'Video uploaded to private storage', 201);
    }

    public function comments(Request $request, int $postId): JsonResponse
    {
        $this->ensureEnabled();
        $this->findVisiblePost($request, $postId);
        $comments = DB::table('post_comments')->join('users', 'users.id', '=', 'post_comments.user_id')
            ->where('post_comments.post_id', $postId)->where('post_comments.status', 'visible')
            ->whereNull('post_comments.deleted_at')->orderBy('post_comments.id')
            ->select(['post_comments.id', 'post_comments.user_id', 'users.username', 'post_comments.body', 'post_comments.created_at'])
            ->paginate(min(50, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success($comments->items(), meta: ApiResponse::pagination($comments));
    }

    public function comment(Request $request, int $postId): JsonResponse
    {
        $this->ensureEnabled();
        $this->findVisiblePost($request, $postId);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $now = now('UTC');
        $commentId = DB::table('post_comments')->insertGetId([
            'post_id' => $postId, 'user_id' => $request->user()->id, 'parent_comment_id' => null,
            'body' => trim($data['body']), 'status' => 'visible', 'created_at' => $now, 'updated_at' => $now,
            'deleted_at' => null,
        ]);

        return ApiResponse::success(['id' => $commentId], 'Video comment added', 201);
    }

    public function like(Request $request, int $postId): JsonResponse
    {
        $this->ensureEnabled();
        $this->findVisiblePost($request, $postId);
        DB::table('post_likes')->insertOrIgnore(['post_id' => $postId, 'user_id' => $request->user()->id, 'created_at' => now('UTC')]);

        return ApiResponse::success(['liked' => true, 'like_count' => DB::table('post_likes')->where('post_id', $postId)->count()]);
    }

    public function unlike(Request $request, int $postId): JsonResponse
    {
        $this->ensureEnabled();
        $this->findVisiblePost($request, $postId);
        DB::table('post_likes')->where('post_id', $postId)->where('user_id', $request->user()->id)->delete();

        return ApiResponse::success(['liked' => false, 'like_count' => DB::table('post_likes')->where('post_id', $postId)->count()]);
    }

    public function view(Request $request, int $postId): JsonResponse
    {
        $this->ensureEnabled();
        $this->findVisiblePost($request, $postId);
        $inserted = DB::table('post_views')->insertOrIgnore([
            'post_id' => $postId, 'user_id' => $request->user()->id, 'viewed_at' => now('UTC'),
        ]);

        return ApiResponse::success([
            'counted' => $inserted === 1,
            'view_count' => DB::table('post_views')->where('post_id', $postId)->count(),
        ]);
    }

    public function share(Request $request, int $postId): JsonResponse
    {
        $this->ensureEnabled();
        $this->findVisiblePost($request, $postId);
        $shareId = DB::table('post_shares')->insertGetId([
            'post_id' => $postId, 'user_id' => $request->user()->id,
            'share_target' => 'internal', 'created_at' => now('UTC'),
        ]);

        return ApiResponse::success(['id' => $shareId], 'Video shared', 201);
    }

    public function report(Request $request, int $postId): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'reason_code' => ['required', Rule::in(['spam', 'sexual_content', 'violence', 'harassment', 'copyright', 'other'])],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);
        $result = DB::transaction(function () use ($request, $postId, $data): array {
            $locked = DB::table('social_posts')->where('id', $postId)->where('content_format', 'short_video')
                ->where('status', 'published')->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($locked !== null, 404);
            $post = $this->findVisiblePost($request, $postId);
            abort_unless((int) $post->user_id !== (int) $request->user()->id, 409, 'You cannot report your own video.');
            $existing = DB::table('user_reports')->where('reporter_user_id', $request->user()->id)
                ->where('context_type', 'short_video')->where('context_id', $postId)->where('status', 'open')->first();
            if ($existing !== null) {
                return ['report_id' => (int) $existing->id, 'duplicate' => true];
            }

            $reportId = DB::table('user_reports')->insertGetId([
                'reporter_user_id' => $request->user()->id, 'reported_user_id' => $post->user_id,
                'context_type' => 'short_video', 'context_id' => $postId, 'reason_code' => $data['reason_code'],
                'details' => $data['details'] ?? null, 'status' => 'open', 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);

            return ['report_id' => $reportId, 'duplicate' => false];
        }, 3);

        return ApiResponse::success($result, $result['duplicate'] ? 'An open report already exists' : 'Video report submitted', $result['duplicate'] ? 200 : 201);
    }

    public function destroy(Request $request, int $postId): JsonResponse
    {
        $this->ensureEnabled();
        $keys = DB::transaction(function () use ($request, $postId): Collection {
            $post = DB::table('social_posts')->where('id', $postId)->where('content_format', 'short_video')
                ->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($post !== null && (int) $post->user_id === (int) $request->user()->id, 404);
            $keys = DB::table('post_media')->where('post_id', $postId)->pluck('storage_key');
            DB::table('social_posts')->where('id', $postId)->update([
                'status' => 'removed', 'deleted_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);

            return $keys;
        }, 3);
        foreach ($keys as $key) {
            Storage::disk((string) config('videos.disk'))->delete($key);
        }

        return ApiResponse::success(['id' => $postId, 'status' => 'removed'], 'Video deleted');
    }

    public function media(Request $request, int $postId, int $mediaId): StreamedResponse
    {
        $this->ensureEnabled();
        $this->findVisiblePost($request, $postId);
        return $this->streamMedia($request, $postId, $mediaId);
    }

    public function playback(Request $request, int $postId, int $mediaId): StreamedResponse
    {
        $this->ensureEnabled();
        $data = $request->validate(['viewer_id' => ['required', 'integer', 'min:1']]);
        $viewerId = (int) $data['viewer_id'];
        $post = DB::table('social_posts')->where('id', $postId)->where('content_format', 'short_video')
            ->where('status', 'published')->whereNull('deleted_at')->first(['user_id', 'visibility']);
        abort_unless($post !== null, 404);
        abort_if(DB::table('user_blocks')->where('blocker_user_id', $viewerId)->where('blocked_user_id', $post->user_id)->exists()
            || DB::table('user_blocks')->where('blocker_user_id', $post->user_id)->where('blocked_user_id', $viewerId)->exists(), 404);
        abort_if($post->visibility === 'private' && (int) $post->user_id !== $viewerId, 404);
        if ($post->visibility === 'followers' && (int) $post->user_id !== $viewerId) {
            abort_unless(DB::table('user_followers')->where('follower_user_id', $viewerId)
                ->where('followed_user_id', $post->user_id)->exists(), 404);
        }

        return $this->streamMedia($request, $postId, $mediaId);
    }

    private function streamMedia(Request $request, int $postId, int $mediaId): StreamedResponse
    {
        $media = DB::table('post_media')->where('id', $mediaId)->where('post_id', $postId)
            ->where('media_type', 'video')->where('processing_status', 'processed')->first();
        abort_unless($media !== null, 404);
        $disk = Storage::disk((string) config('videos.disk'));
        abort_unless($disk->exists($media->storage_key), 404);
        $stream = $disk->readStream($media->storage_key);
        abort_unless(is_resource($stream), 404);
        $size = (int) $media->byte_size;
        $start = 0;
        $end = max(0, $size - 1);
        $status = 200;
        $range = $request->header('Range');
        if (is_string($range) && $range !== '') {
            abort_unless(preg_match('/^bytes=(\\d*)-(\\d*)$/', $range, $matches) === 1 && $size > 0, 416,
                'The requested video byte range is invalid.');
            if ($matches[1] === '') {
                $suffix = (int) $matches[2];
                abort_unless($suffix > 0, 416, 'The requested video byte range is invalid.');
                $start = max(0, $size - $suffix);
            } else {
                $start = (int) $matches[1];
                $end = $matches[2] === '' ? $end : min($end, (int) $matches[2]);
            }
            abort_unless($start <= $end && $start < $size && fseek($stream, $start) === 0, 416,
                'The requested video byte range is not satisfiable.');
            $status = 206;
        }
        $length = $size === 0 ? 0 : $end - $start + 1;
        $headers = [
            'Content-Type' => $media->mime_type, 'Content-Length' => (string) $length,
            'Accept-Ranges' => 'bytes', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ];
        if ($status === 206) {
            $headers['Content-Range'] = 'bytes '.$start.'-'.$end.'/'.$size;
        }

        return response()->stream(function () use ($stream, $length): void {
            $remaining = $length;
            while ($remaining > 0 && ! feof($stream)) {
                $chunk = fread($stream, min(1024 * 1024, $remaining));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                echo $chunk;
                $remaining -= strlen($chunk);
            }
            fclose($stream);
        }, $status, $headers);
    }

    private function findVisiblePost(Request $request, int $postId): object
    {
        $userId = (int) $request->user()->id;
        $post = $this->visiblePostsQuery($userId)->where('social_posts.id', $postId)->first();
        abort_unless($post !== null, 404);
        $blocked = DB::table('user_blocks')->where('blocker_user_id', $userId)->where('blocked_user_id', $post->user_id)->exists()
            || DB::table('user_blocks')->where('blocker_user_id', $post->user_id)->where('blocked_user_id', $userId)->exists();
        abort_if($blocked, 404);

        return $post;
    }

    private function ensureEnabled(): void
    {
        abort_unless($this->features->enabled('short_videos'), 503, 'Short videos are temporarily unavailable.');
    }

    private function visiblePostsQuery(int $userId): Builder
    {
        return DB::table('social_posts')->join('users', 'users.id', '=', 'social_posts.user_id')
            ->leftJoin('video_categories', 'video_categories.id', '=', 'social_posts.category_id')
            ->where('social_posts.content_format', 'short_video')->where('social_posts.status', 'published')
            ->whereNull('social_posts.deleted_at')
            ->whereExists(static function ($media): void {
                $media->selectRaw('1')->from('post_media')->whereColumn('post_media.post_id', 'social_posts.id')
                    ->where('post_media.media_type', 'video')->where('post_media.processing_status', 'processed');
            })
            ->where(static function ($visibility) use ($userId): void {
                $visibility->where('social_posts.visibility', 'public')
                    ->orWhere(static function ($followers) use ($userId): void {
                        $followers->where('social_posts.visibility', 'followers')
                            ->whereExists(static function ($following) use ($userId): void {
                                $following->selectRaw('1')->from('user_followers')
                                    ->whereColumn('user_followers.followed_user_id', 'social_posts.user_id')
                                    ->where('user_followers.follower_user_id', $userId);
                            });
                    })->orWhere('social_posts.user_id', $userId);
            })
            ->select(['social_posts.id', 'social_posts.user_id', 'users.username', 'social_posts.content_text',
                'social_posts.category_id', 'video_categories.name AS category_name', 'social_posts.visibility',
                'social_posts.status', 'social_posts.published_at', 'social_posts.created_at']);
    }

    /** @return array<string, mixed> */
    private function present(object $post, int $userId): array
    {
        $mediaRows = DB::table('post_media')->where('post_id', $post->id)->where('media_type', 'video')
            ->where('processing_status', 'processed')->orderBy('sort_order')->get();

        return [
            'id' => (int) $post->id, 'user_id' => (int) $post->user_id, 'username' => $post->username,
            'description' => $post->content_text, 'category' => $post->category_id === null ? null : [
                'id' => (int) $post->category_id, 'name' => $post->category_name,
            ], 'visibility' => $post->visibility, 'published_at' => $post->published_at,
            'media' => $mediaRows->map(fn (object $media): array => [
                'id' => (int) $media->id, 'mime_type' => $media->mime_type, 'byte_size' => (int) $media->byte_size,
                'duration_ms' => $media->duration_ms === null ? null : (int) $media->duration_ms,
                'width_px' => $media->width_px === null ? null : (int) $media->width_px,
                'height_px' => $media->height_px === null ? null : (int) $media->height_px,
                'playback_url' => URL::temporarySignedRoute(
                    'api.v1.videos.playback', now()->addMinutes(30),
                    ['postId' => $post->id, 'mediaId' => $media->id, 'viewer_id' => $userId], false,
                ),
            ])->all(),
            'like_count' => (int) DB::table('post_likes')->where('post_id', $post->id)->count(),
            'liked_by_me' => DB::table('post_likes')->where('post_id', $post->id)->where('user_id', $userId)->exists(),
            'comment_count' => (int) DB::table('post_comments')->where('post_id', $post->id)
                ->where('status', 'visible')->whereNull('deleted_at')->count(),
            'view_count' => (int) DB::table('post_views')->where('post_id', $post->id)->count(),
        ];
    }
}
