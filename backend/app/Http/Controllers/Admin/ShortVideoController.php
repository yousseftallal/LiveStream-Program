<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShortVideoController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'published', 'hidden', 'removed'])],
            'q' => ['nullable', 'string', 'max:120'],
            'category_id' => ['nullable', 'integer', Rule::exists('video_categories', 'id')],
        ]);
        $query = DB::table('social_posts')->join('users', 'users.id', '=', 'social_posts.user_id')
            ->leftJoin('video_categories', 'video_categories.id', '=', 'social_posts.category_id')
            ->where('social_posts.content_format', 'short_video')->whereNull('social_posts.deleted_at');

        if (isset($filters['status'])) {
            $query->where('social_posts.status', $filters['status']);
        }
        if (isset($filters['category_id'])) {
            $query->where('social_posts.category_id', $filters['category_id']);
        }

        if (isset($filters['q'])) {
            $term = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(static function ($builder) use ($term): void {
                $builder->where('users.username', 'like', $term)->orWhere('social_posts.content_text', 'like', $term);
            });
        }

        $videos = $query->orderByRaw("CASE WHEN social_posts.status = 'draft' THEN 0 WHEN social_posts.status = 'published' THEN 1 ELSE 2 END")
            ->orderByDesc('social_posts.id')
            ->select([
                'social_posts.id', 'social_posts.user_id', 'social_posts.content_text', 'social_posts.visibility',
                'social_posts.category_id', 'video_categories.name AS category_name', 'social_posts.status',
                'social_posts.published_at', 'social_posts.created_at', 'users.username',
                DB::raw('(SELECT COUNT(*) FROM post_media WHERE post_media.post_id = social_posts.id AND post_media.media_type = \'video\') AS video_asset_count'),
                DB::raw('(SELECT COALESCE(SUM(post_media.byte_size), 0) FROM post_media WHERE post_media.post_id = social_posts.id AND post_media.media_type = \'video\') AS video_bytes'),
                DB::raw('(SELECT post_media.processing_status FROM post_media WHERE post_media.post_id = social_posts.id AND post_media.media_type = \'video\' ORDER BY post_media.id LIMIT 1) AS processing_status'),
            ])->paginate(25)->withQueryString();

        $videoCategories = DB::table('video_categories')->orderBy('sort_order')->orderBy('name')->get();

        return view('admin.videos.index', compact('videos', 'videoCategories'));
    }

    public function show(int $postId): View
    {
        $video = DB::table('social_posts')->join('users', 'users.id', '=', 'social_posts.user_id')
            ->leftJoin('video_categories', 'video_categories.id', '=', 'social_posts.category_id')
            ->where('social_posts.id', $postId)->where('social_posts.content_format', 'short_video')
            ->whereNull('social_posts.deleted_at')->first([
                'social_posts.id', 'social_posts.user_id', 'social_posts.content_text', 'social_posts.visibility',
                'social_posts.status', 'social_posts.category_id', 'video_categories.name AS category_name',
                'social_posts.published_at', 'social_posts.created_at', 'users.username',
            ]);
        abort_unless($video !== null, 404);
        $media = DB::table('post_media')->where('post_id', $postId)->where('media_type', 'video')->orderBy('sort_order')
            ->get(['id', 'mime_type', 'byte_size', 'duration_ms', 'width_px', 'height_px', 'processing_status', 'created_at']);
        $reports = DB::table('user_reports')->join('users AS reporter', 'reporter.id', '=', 'user_reports.reporter_user_id')
            ->where('user_reports.context_type', 'short_video')->where('user_reports.context_id', $postId)
            ->orderByRaw("CASE WHEN user_reports.status = 'open' THEN 0 ELSE 1 END")->orderByDesc('user_reports.id')
            ->paginate(25, ['user_reports.id', 'user_reports.reason_code', 'user_reports.details', 'user_reports.status',
                'user_reports.created_at', 'reporter.username AS reporter_username'], 'reports_page')->withQueryString();
        $moderation = DB::table('moderation_actions')->leftJoin('admin_users', 'admin_users.id', '=', 'moderation_actions.admin_user_id')
            ->where('target_type', 'short_video')->where('target_id', $postId)->orderByDesc('moderation_actions.id')->limit(25)
            ->get(['moderation_actions.action_type', 'moderation_actions.reason', 'moderation_actions.created_at', 'admin_users.name AS admin_name']);

        return view('admin.videos.show', compact('video', 'media', 'reports', 'moderation'));
    }

    public function media(Request $request, int $postId, int $mediaId): StreamedResponse
    {
        $media = DB::table('post_media')->join('social_posts', 'social_posts.id', '=', 'post_media.post_id')
            ->where('social_posts.id', $postId)->where('post_media.id', $mediaId)->where('post_media.media_type', 'video')
            ->where('post_media.processing_status', 'processed')->where('social_posts.content_format', 'short_video')
            ->whereNull('social_posts.deleted_at')->where('social_posts.status', '!=', 'removed')
            ->first(['post_media.storage_key', 'post_media.mime_type', 'post_media.byte_size']);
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
            'Content-Type' => $media->mime_type, 'Content-Length' => (string) $length, 'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="video-'.$postId.'.mp4"',
        ];
        if ($status === 206) {
            $headers['Content-Range'] = 'bytes '.$start.'-'.$end.'/'.$size;
        }

        return response()->stream(static function () use ($stream, $length): void {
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

    public function storeCategory(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'slug' => ['required', 'alpha_dash:ascii', 'max:64', 'unique:video_categories,slug'],
            'name' => ['required', 'string', 'max:100'], 'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $data, $auditLogger): void {
            $categoryId = (int) DB::table('video_categories')->insertGetId([
                'slug' => strtolower($data['slug']), 'name' => trim($data['name']), 'sort_order' => $data['sort_order'],
                'is_active' => $request->boolean('is_active'), 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            $auditLogger->record($request->user('admin'), 'video_categories.created', 'video_category', $categoryId, null, $data);
        }, 3);

        return back()->with('status', 'Short-video category created and audited.');
    }

    public function updateCategory(Request $request, int $categoryId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $categoryId, $data, $auditLogger): void {
            $category = DB::table('video_categories')->where('id', $categoryId)->lockForUpdate()->first();
            abort_unless($category !== null, 404);
            DB::table('video_categories')->where('id', $categoryId)->update([
                'name' => trim($data['name']), 'sort_order' => $data['sort_order'],
                'is_active' => (bool) $data['is_active'], 'updated_at' => now('UTC'),
            ]);
            $auditLogger->record($request->user('admin'), 'video_categories.updated', 'video_category', $categoryId,
                ['name' => $category->name, 'sort_order' => (int) $category->sort_order, 'is_active' => (bool) $category->is_active],
                ['name' => trim($data['name']), 'sort_order' => (int) $data['sort_order'], 'is_active' => (bool) $data['is_active']]);
        }, 3);

        return back()->with('status', 'Short-video category updated and audited.');
    }

    public function moderate(Request $request, int $postId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['publish', 'hide', 'remove'])],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $postId, $data, $auditLogger): void {
            $post = DB::table('social_posts')->where('id', $postId)->where('content_format', 'short_video')
                ->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($post !== null, 404);
            abort_if($post->status === 'removed', 409, 'Removed videos cannot be restored from this screen.');
            if ($data['action'] === 'publish') {
                abort_unless(DB::table('post_media')->where('post_id', $postId)->where('media_type', 'video')
                    ->where('processing_status', 'processed')->exists(), 409,
                    'A short video can be published only after a configured processor marks its video asset as processed.');
            }

            $status = match ($data['action']) {
                'publish' => 'published',
                'hide' => 'hidden',
                'remove' => 'removed',
            };
            $moderationAction = match ($data['action']) {
                'publish' => 'video_published',
                'hide' => 'video_hidden',
                'remove' => 'video_removed',
            };
            $now = now('UTC');
            DB::table('social_posts')->where('id', $postId)->update([
                'status' => $status,
                'published_at' => $status === 'published' ? ($post->published_at ?? $now) : $post->published_at,
                'updated_at' => $now,
            ]);
            DB::table('moderation_actions')->insert([
                'admin_user_id' => $request->user('admin')->id,
                'report_id' => null,
                'target_type' => 'short_video',
                'target_id' => $postId,
                'action_type' => $moderationAction,
                'reason' => $data['reason'],
                'duration_seconds' => null,
                'metadata' => null,
                'created_at' => $now,
            ]);
            $auditLogger->record($request->user('admin'), 'short_videos.moderated', 'short_video', $postId,
                ['status' => $post->status], ['status' => $status, 'reason' => $data['reason']]);
        }, 3);

        return back()->with('status', 'Short video moderation action recorded.');
    }
}
