<?php

namespace Tests\Feature;

use App\Jobs\ProcessShortVideoUpload;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShortVideoApiTest extends TestCase
{
    private User $author;

    private User $viewer;

    private int $videoId;

    private int $mediaId;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('username')->unique();
            $table->string('password_hash');
            $table->string('account_status')->default('active');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('video_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('social_posts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->text('content_text')->nullable();
            $table->string('content_format');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('visibility');
            $table->string('status');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('post_media', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('post_id');
            $table->string('media_type');
            $table->string('processing_status')->default('processed');
            $table->string('storage_key');
            $table->string('thumbnail_key')->nullable();
            $table->string('mime_type');
            $table->unsignedBigInteger('byte_size');
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedSmallInteger('width_px')->nullable();
            $table->unsignedSmallInteger('height_px')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('post_views', function (Blueprint $table): void {
            $table->unsignedBigInteger('post_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('viewed_at');
            $table->primary(['post_id', 'user_id']);
        });
        Schema::create('post_likes', function (Blueprint $table): void {
            $table->unsignedBigInteger('post_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('created_at')->nullable();
            $table->primary(['post_id', 'user_id']);
        });
        Schema::create('post_comments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('post_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('parent_comment_id')->nullable();
            $table->string('body', 2000);
            $table->string('status')->default('visible');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('post_shares', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('post_id');
            $table->unsignedBigInteger('user_id');
            $table->string('share_target')->default('internal');
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('user_reports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('reporter_user_id');
            $table->unsignedBigInteger('reported_user_id');
            $table->string('context_type')->nullable();
            $table->unsignedBigInteger('context_id')->nullable();
            $table->string('reason_code');
            $table->string('details', 2000)->nullable();
            $table->string('status')->default('open');
            $table->timestamps();
        });
        Schema::create('user_blocks', function (Blueprint $table): void {
            $table->unsignedBigInteger('blocker_user_id');
            $table->unsignedBigInteger('blocked_user_id');
            $table->primary(['blocker_user_id', 'blocked_user_id']);
        });
        Schema::create('user_followers', function (Blueprint $table): void {
            $table->unsignedBigInteger('follower_user_id');
            $table->unsignedBigInteger('followed_user_id');
        });

        $this->author = User::query()->create(['username' => 'video_author', 'password_hash' => 'test-pass', 'account_status' => 'active']);
        $this->viewer = User::query()->create(['username' => 'video_viewer', 'password_hash' => 'test-pass', 'account_status' => 'active']);
        $now = now('UTC');
        $this->videoId = (int) DB::table('social_posts')->insertGetId([
            'user_id' => $this->author->id, 'content_text' => 'A short clip', 'content_format' => 'short_video',
            'visibility' => 'public', 'status' => 'published', 'published_at' => $now,
            'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null,
        ]);
        $this->mediaId = (int) DB::table('post_media')->insertGetId([
            'post_id' => $this->videoId, 'media_type' => 'video', 'processing_status' => 'processed',
            'storage_key' => 'short-videos/author/clip.mp4', 'thumbnail_key' => null,
            'mime_type' => 'video/mp4', 'byte_size' => 4, 'duration_ms' => 1000,
            'width_px' => 320, 'height_px' => 240, 'sort_order' => 0, 'created_at' => $now,
        ]);
        config(['videos.disk' => 'local', 'videos.max_upload_kilobytes' => 1024]);
        Storage::fake('local');
        Storage::disk('local')->put('short-videos/author/clip.mp4', 'clip');
        Sanctum::actingAs($this->viewer);
    }

    protected function tearDown(): void
    {
        foreach (['user_followers', 'user_blocks', 'user_reports', 'post_shares', 'post_comments', 'post_likes', 'post_views', 'post_media', 'social_posts', 'video_categories', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_feed_detail_media_like_comment_and_unique_view_use_published_processed_videos(): void
    {
        $this->getJson('/api/v1/videos')->assertOk()->assertJsonPath('data.0.id', $this->videoId);
        $detail = $this->getJson('/api/v1/videos/'.$this->videoId)->assertOk()
            ->assertJsonPath('data.media.0.id', $this->mediaId);
        $playbackUrl = $detail->json('data.media.0.playback_url');
        $this->assertStringContainsString('/playback?', $playbackUrl);
        $this->get($playbackUrl, ['Range' => 'bytes=1-2'])
            ->assertStatus(206)->assertHeader('Content-Range', 'bytes 1-2/4');
        $this->get('/api/v1/videos/'.$this->videoId.'/media/'.$this->mediaId)
            ->assertOk()->assertHeader('Content-Type', 'video/mp4')->assertHeader('Accept-Ranges', 'bytes');
        $this->get('/api/v1/videos/'.$this->videoId.'/media/'.$this->mediaId, ['Range' => 'bytes=1-2'])
            ->assertStatus(206)->assertHeader('Content-Range', 'bytes 1-2/4');

        $query = [];
        parse_str((string) parse_url($playbackUrl, PHP_URL_QUERY), $query);
        $query['viewer_id'] = $this->author->id;
        $tamperedUrl = parse_url($playbackUrl, PHP_URL_PATH).'?'.http_build_query($query);
        $this->get($tamperedUrl)->assertForbidden();

        $this->postJson('/api/v1/videos/'.$this->videoId.'/likes')->assertOk()->assertJsonPath('data.liked', true);
        $this->postJson('/api/v1/videos/'.$this->videoId.'/likes')->assertOk();
        $this->assertSame(1, DB::table('post_likes')->where('post_id', $this->videoId)->count());
        $this->postJson('/api/v1/videos/'.$this->videoId.'/comments', ['body' => 'Nice video'])->assertCreated();
        $this->getJson('/api/v1/videos/'.$this->videoId.'/comments')->assertOk()->assertJsonPath('data.0.body', 'Nice video');

        $this->postJson('/api/v1/videos/'.$this->videoId.'/views')->assertOk()->assertJsonPath('data.counted', true);
        $this->postJson('/api/v1/videos/'.$this->videoId.'/views')->assertOk()->assertJsonPath('data.counted', false);
        $this->assertSame(1, DB::table('post_views')->where('post_id', $this->videoId)->count());
    }

    public function test_video_category_catalog_and_feed_filter_only_accept_active_categories(): void
    {
        $now = now('UTC');
        $categoryId = (int) DB::table('video_categories')->insertGetId([
            'slug' => 'test-category', 'name' => 'Test category', 'sort_order' => 3, 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('social_posts')->where('id', $this->videoId)->update(['category_id' => $categoryId]);

        $this->getJson('/api/v1/videos/categories')->assertOk()->assertJsonPath('data.0.id', $categoryId);
        $this->getJson('/api/v1/videos?category_id='.$categoryId)->assertOk()->assertJsonPath('data.0.category.name', 'Test category');

        DB::table('video_categories')->where('id', $categoryId)->update(['is_active' => false]);
        $this->getJson('/api/v1/videos/categories')->assertOk()->assertJsonPath('data', []);
        $this->getJson('/api/v1/videos?category_id='.$categoryId)->assertUnprocessable()->assertJsonValidationErrors('category_id');
    }

    public function test_upload_stays_private_and_dispatches_processor_job(): void
    {
        Queue::fake();
        $response = $this->post('/api/v1/videos/upload', [
            'description' => 'New raw clip', 'visibility' => 'public',
            'video' => UploadedFile::fake()->create('new-clip.mp4', 12, 'video/mp4'),
        ], ['Accept' => 'application/json'])->assertCreated();
        $postId = (int) $response->json('data.id');
        $mediaId = (int) DB::table('post_media')->where('post_id', $postId)->value('id');

        $this->assertSame('draft', DB::table('social_posts')->where('id', $postId)->value('status'));
        $this->assertSame('queued', DB::table('post_media')->where('id', $mediaId)->value('processing_status'));
        $this->assertStringStartsWith('short-videos/'.$this->viewer->id.'/', DB::table('post_media')->where('id', $mediaId)->value('storage_key'));
        Queue::assertPushed(ProcessShortVideoUpload::class, fn (ProcessShortVideoUpload $job): bool => $job->mediaId === $mediaId);
        $this->getJson('/api/v1/videos/'.$postId)->assertNotFound();
    }

    public function test_video_report_is_idempotent_per_reporter_and_admin_queue_can_target_content(): void
    {
        $payload = ['reason_code' => 'spam', 'details' => 'Suspicious content.'];
        $first = $this->postJson('/api/v1/videos/'.$this->videoId.'/reports', $payload)->assertCreated()
            ->assertJsonPath('data.duplicate', false);
        $second = $this->postJson('/api/v1/videos/'.$this->videoId.'/reports', $payload)->assertOk()
            ->assertJsonPath('data.duplicate', true);
        $this->assertSame($first->json('data.report_id'), $second->json('data.report_id'));
        $this->assertSame(1, DB::table('user_reports')->where('context_type', 'short_video')->where('context_id', $this->videoId)->count());
    }

    public function test_blocked_or_unprocessed_content_is_not_exposed(): void
    {
        DB::table('post_media')->where('id', $this->mediaId)->update(['processing_status' => 'unavailable']);
        $this->getJson('/api/v1/videos')->assertOk()->assertJsonCount(0, 'data');
        DB::table('post_media')->where('id', $this->mediaId)->update(['processing_status' => 'processed']);
        DB::table('user_blocks')->insert(['blocker_user_id' => $this->author->id, 'blocked_user_id' => $this->viewer->id]);
        $this->getJson('/api/v1/videos/'.$this->videoId)->assertNotFound();
    }
}
