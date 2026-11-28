<?php

namespace Tests\MySQL;

use App\Jobs\ProcessShortVideoUpload;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShortVideoApiMySqlTest extends TestCase
{
    private User $author;

    private User $viewer;

    private int $videoId;

    private int $mediaId;

    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'This suite must use a disposable MySQL database.');
        $this->author = User::query()->create([
            'username' => 'vidauthor_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $this->viewer = User::query()->create([
            'username' => 'vidviewer_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $now = now('UTC');
        $this->categoryId = (int) DB::table('video_categories')->insertGetId([
            'slug' => 'mysql-video-'.Str::lower(Str::random(10)), 'name' => 'Integration category', 'sort_order' => 1,
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->videoId = (int) DB::table('social_posts')->insertGetId([
            'user_id' => $this->author->id, 'content_text' => 'MySQL short video', 'content_format' => 'short_video',
            'category_id' => $this->categoryId, 'visibility' => 'public', 'status' => 'published', 'published_at' => $now,
            'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null,
        ]);
        $this->mediaId = (int) DB::table('post_media')->insertGetId([
            'post_id' => $this->videoId, 'media_type' => 'video', 'processing_status' => 'processed',
            'storage_key' => 'short-videos/mysql/clip.mp4', 'thumbnail_key' => null, 'mime_type' => 'video/mp4',
            'byte_size' => 4, 'duration_ms' => 1000, 'width_px' => 320, 'height_px' => 240, 'sort_order' => 0, 'created_at' => $now,
        ]);
        config(['videos.disk' => 'local', 'videos.max_upload_kilobytes' => 1024]);
        Storage::fake('local');
        Storage::disk('local')->put('short-videos/mysql/clip.mp4', 'clip');
        Sanctum::actingAs($this->viewer);
    }

    public function test_mysql_video_feed_and_interactions_are_visibility_checked_and_idempotent(): void
    {
        $this->getJson('/api/v1/videos')->assertOk()->assertJsonPath('data.0.id', $this->videoId);
        $this->getJson('/api/v1/videos?category_id='.$this->categoryId)->assertOk()->assertJsonPath('data.0.category.id', $this->categoryId);
        $this->getJson('/api/v1/videos/categories')->assertOk()->assertJsonFragment([
            'id' => $this->categoryId, 'slug' => DB::table('video_categories')->where('id', $this->categoryId)->value('slug'),
            'name' => 'Integration category', 'sort_order' => 1,
        ]);
        $this->getJson('/api/v1/videos/'.$this->videoId)->assertOk()->assertJsonPath('data.media.0.id', $this->mediaId)
            ->assertJsonPath('data.category.id', $this->categoryId)->assertJsonPath('data.category.name', 'Integration category');
        $this->get('/api/v1/videos/'.$this->videoId.'/media/'.$this->mediaId)
            ->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $this->get('/api/v1/videos/'.$this->videoId.'/media/'.$this->mediaId, ['Range' => 'bytes=1-2'])
            ->assertStatus(206)->assertHeader('Content-Range', 'bytes 1-2/4');

        $this->postJson('/api/v1/videos/'.$this->videoId.'/likes')->assertOk()->assertJsonPath('data.like_count', 1);
        $this->postJson('/api/v1/videos/'.$this->videoId.'/comments', ['body' => 'MySQL video comment'])->assertCreated();
        $this->getJson('/api/v1/videos/'.$this->videoId.'/comments')->assertOk()->assertJsonPath('data.0.body', 'MySQL video comment');
        $this->postJson('/api/v1/videos/'.$this->videoId.'/views')->assertOk()->assertJsonPath('data.counted', true);
        $this->postJson('/api/v1/videos/'.$this->videoId.'/views')->assertOk()->assertJsonPath('data.counted', false);
        $this->postJson('/api/v1/videos/'.$this->videoId.'/shares')->assertCreated();
        $report = ['reason_code' => 'copyright', 'details' => 'Testing report queue persistence.'];
        $this->postJson('/api/v1/videos/'.$this->videoId.'/reports', $report)->assertCreated();
        $this->postJson('/api/v1/videos/'.$this->videoId.'/reports', $report)->assertOk()->assertJsonPath('data.duplicate', true);
        $this->assertSame(1, DB::table('post_views')->where('post_id', $this->videoId)->count());
        $this->assertSame(1, DB::table('user_reports')->where('reporter_user_id', $this->viewer->id)
            ->where('context_type', 'short_video')->where('context_id', $this->videoId)->count());

        DB::table('post_media')->where('id', $this->mediaId)->update(['processing_status' => 'unavailable']);
        $this->getJson('/api/v1/videos/'.$this->videoId)->assertNotFound();
        DB::table('user_blocks')->insert([
            'blocker_user_id' => $this->author->id, 'blocked_user_id' => $this->viewer->id,
        ]);
        DB::table('post_media')->where('id', $this->mediaId)->update(['processing_status' => 'processed']);
        $this->getJson('/api/v1/videos/'.$this->videoId)->assertNotFound();
    }

    public function test_mysql_secure_upload_creates_private_draft_and_queues_processing(): void
    {
        Queue::fake();
        $response = $this->post('/api/v1/videos/upload', [
            'description' => 'Queued private clip', 'visibility' => 'public', 'category_id' => $this->categoryId,
            'video' => UploadedFile::fake()->create('mysql-upload.mp4', 12, 'video/mp4'),
        ], ['Accept' => 'application/json'])->assertCreated();
        $postId = (int) $response->json('data.id');
        $media = DB::table('post_media')->where('post_id', $postId)->first();

        $this->assertSame('draft', DB::table('social_posts')->where('id', $postId)->value('status'));
        $this->assertSame($this->categoryId, (int) DB::table('social_posts')->where('id', $postId)->value('category_id'));
        $this->assertSame('queued', $media->processing_status);
        $this->assertStringStartsWith('short-videos/'.$this->viewer->id.'/', $media->storage_key);
        $this->assertTrue(Storage::disk('local')->exists($media->storage_key));
        Queue::assertPushed(ProcessShortVideoUpload::class, fn (ProcessShortVideoUpload $job): bool => $job->mediaId === (int) $media->id);
        $this->getJson('/api/v1/videos/'.$postId)->assertNotFound();
    }

    public function test_mysql_upload_rejects_inactive_video_category_without_persisting_or_storing(): void
    {
        Queue::fake([ProcessShortVideoUpload::class]);
        DB::table('video_categories')->where('id', $this->categoryId)->update(['is_active' => false]);
        $existingPosts = DB::table('social_posts')->where('user_id', $this->viewer->id)->count();
        $existingMedia = DB::table('post_media')->count();

        $this->post('/api/v1/videos/upload', [
            'category_id' => $this->categoryId,
            'video' => UploadedFile::fake()->create('inactive-category.mp4', 12, 'video/mp4'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('category_id');

        $this->assertSame($existingPosts, DB::table('social_posts')->where('user_id', $this->viewer->id)->count());
        $this->assertSame($existingMedia, DB::table('post_media')->count());
        $this->assertSame([], Storage::disk('local')->allFiles('short-videos/'.$this->viewer->id));
        Queue::assertNothingPushed();
        $categories = $this->getJson('/api/v1/videos/categories')->assertOk();
        $this->assertFalse(collect($categories->json('data'))->contains(fn (array $category): bool => (int) $category['id'] === $this->categoryId));
        $this->getJson('/api/v1/videos?category_id='.$this->categoryId)->assertUnprocessable()->assertJsonValidationErrors('category_id');
    }
}
