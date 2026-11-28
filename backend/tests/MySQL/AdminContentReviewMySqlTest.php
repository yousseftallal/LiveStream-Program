<?php

namespace Tests\MySQL;

use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminContentReviewMySqlTest extends TestCase
{
    private AdminUser $admin;

    private int $creatorId;

    private int $postId;

    private int $mediaId;

    private int $reportId;

    private int $roleId;

    private int $reviewPermissionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'This suite must use a disposable MySQL database.');
        config(['videos.disk' => 'local']);
        Storage::fake('local');
        $now = now('UTC');
        $creator = User::query()->create([
            'username' => 'video_creator_'.Str::lower(Str::random(16)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $reporter = User::query()->create([
            'username' => 'video_reporter_'.Str::lower(Str::random(16)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $this->creatorId = (int) $creator->id;
        $this->postId = (int) DB::table('social_posts')->insertGetId([
            'user_id' => $this->creatorId, 'content_text' => 'Content under review', 'content_format' => 'short_video',
            'visibility' => 'public', 'status' => 'published', 'location_name' => null, 'published_at' => $now,
            'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null,
        ]);
        $storageKey = 'short-videos/'.$this->creatorId.'/admin-review.mp4';
        Storage::disk('local')->put($storageKey, 'video-bytes');
        $this->mediaId = (int) DB::table('post_media')->insertGetId([
            'post_id' => $this->postId, 'media_type' => 'video', 'processing_status' => 'processed',
            'storage_key' => $storageKey, 'thumbnail_key' => null, 'mime_type' => 'video/mp4', 'byte_size' => 11,
            'duration_ms' => 1000, 'width_px' => 640, 'height_px' => 360, 'sort_order' => 0, 'created_at' => $now,
        ]);
        $this->reportId = (int) DB::table('user_reports')->insertGetId([
            'reporter_user_id' => $reporter->id, 'reported_user_id' => $this->creatorId,
            'context_type' => 'short_video', 'context_id' => $this->postId, 'reason_code' => 'copyright',
            'details' => 'This clip uses protected material.', 'status' => 'open', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $this->roleId = (int) DB::table('admin_roles')->insertGetId([
            'name' => 'Content review', 'slug' => 'mysql-content-review-'.Str::lower(Str::random(10)),
            'is_system' => false, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->reviewPermissionId = $this->permission('moderation.reports.review', 'Review reports');
        $actionPermissionId = $this->permission('moderation.actions.create', 'Create moderation actions');
        $settingsPermissionId = $this->permission('settings.manage', 'Manage settings');
        DB::table('admin_role_permissions')->insert([
            ['admin_role_id' => $this->roleId, 'admin_permission_id' => $this->reviewPermissionId, 'created_at' => $now],
            ['admin_role_id' => $this->roleId, 'admin_permission_id' => $actionPermissionId, 'created_at' => $now],
            ['admin_role_id' => $this->roleId, 'admin_permission_id' => $settingsPermissionId, 'created_at' => $now],
        ]);
        $this->admin = AdminUser::query()->create([
            'name' => 'Content Reviewer', 'email' => 'contentreview_'.Str::lower(Str::random(14)).'@example.test',
            'password_hash' => 'mysql-integration-only', 'status' => 'active',
        ]);
        DB::table('admin_user_roles')->insert([
            'admin_user_id' => $this->admin->id, 'admin_role_id' => $this->roleId, 'assigned_by' => null, 'created_at' => $now,
        ]);
        $this->actingAs($this->admin, 'admin');
    }

    public function test_admin_can_review_video_reports_preview_private_media_and_moderate_with_audit(): void
    {
        $this->get('/admin/videos/'.$this->postId)->assertOk()
            ->assertSee('Content under review')->assertSee('copyright')->assertSee('Open private preview');
        $response = $this->withHeader('Range', 'bytes=1-4')->get('/admin/videos/'.$this->postId.'/media/'.$this->mediaId);
        $response->assertStatus(206)->assertHeader('Content-Range', 'bytes 1-4/11');
        $this->assertSame('ideo', $response->streamedContent());

        $this->get('/admin/reports?context_type=short_video&status=open&q=copyright')->assertOk()->assertSee('Short video #'.$this->postId);
        $this->post('/admin/reports/'.$this->reportId.'/review', [
            'decision' => 'resolved', 'note' => 'Copyright report was reviewed and referred to moderation.',
        ])->assertRedirect();
        $this->assertDatabaseHas('user_reports', ['id' => $this->reportId, 'status' => 'resolved']);

        $this->post('/admin/videos/'.$this->postId.'/moderate', [
            'action' => 'hide', 'reason' => 'Temporarily hidden while ownership is verified.',
        ])->assertRedirect();
        $this->assertDatabaseHas('social_posts', ['id' => $this->postId, 'status' => 'hidden']);
        $this->assertDatabaseHas('moderation_actions', [
            'admin_user_id' => $this->admin->id, 'target_type' => 'short_video', 'target_id' => $this->postId,
            'action_type' => 'video_hidden',
        ]);
        $this->assertDatabaseHas('admin_activity_logs', ['admin_user_id' => $this->admin->id, 'action' => 'short_videos.moderated']);
        $this->assertDatabaseHas('admin_activity_logs', ['admin_user_id' => $this->admin->id, 'action' => 'reports.reviewed']);
    }

    public function test_private_video_preview_and_moderation_are_permission_checked(): void
    {
        DB::table('admin_role_permissions')->where('admin_role_id', $this->roleId)->where('admin_permission_id', $this->reviewPermissionId)->delete();
        $this->get('/admin/videos/'.$this->postId)->assertForbidden();
        $this->get('/admin/videos/'.$this->postId.'/media/'.$this->mediaId)->assertForbidden();
        $this->assertSame('published', DB::table('social_posts')->where('id', $this->postId)->value('status'));
    }

    public function test_disabled_short_video_flag_rejects_user_api_requests_without_fake_success(): void
    {
        $existing = DB::table('system_settings')->where('setting_key', 'features.short_videos')->first();
        $now = now('UTC');
        DB::table('system_settings')->updateOrInsert(['setting_key' => 'features.short_videos'], [
            'setting_value' => 'false', 'description' => 'Integration feature flag test', 'is_secret' => false,
            'updated_by' => null, 'created_at' => $existing?->created_at ?? $now, 'updated_at' => $now,
        ]);
        try {
            Sanctum::actingAs(User::query()->findOrFail($this->creatorId));
            $this->getJson('/api/v1/videos')->assertStatus(503)->assertJsonPath('success', false);
        } finally {
            if ($existing !== null) {
                DB::table('system_settings')->where('setting_key', 'features.short_videos')->update([
                    'setting_value' => $existing->setting_value, 'description' => $existing->description,
                    'is_secret' => $existing->is_secret, 'updated_by' => $existing->updated_by, 'updated_at' => now('UTC'),
                ]);
            } else {
                DB::table('system_settings')->where('setting_key', 'features.short_videos')->delete();
            }
        }
    }

    public function test_video_category_catalog_is_editable_only_with_settings_permission_and_audited(): void
    {
        $slug = 'mysql-category-'.Str::lower(Str::random(10));
        $this->post('/admin/videos/categories', [
            'slug' => $slug, 'name' => 'New category', 'sort_order' => 7, 'is_active' => '1',
        ])->assertRedirect();
        $category = DB::table('video_categories')->where('slug', $slug)->first();
        $this->assertNotNull($category);
        $this->patch('/admin/videos/categories/'.$category->id, [
            'name' => 'Renamed category', 'sort_order' => 8, 'is_active' => '0',
        ])->assertRedirect();
        $this->assertDatabaseHas('video_categories', ['id' => $category->id, 'name' => 'Renamed category', 'is_active' => 0]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'video_categories.created', 'subject_id' => $category->id]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'video_categories.updated', 'subject_id' => $category->id]);

        DB::table('admin_role_permissions')->where('admin_role_id', $this->roleId)->whereExists(static function ($query): void {
            $query->selectRaw('1')->from('admin_permissions')
                ->whereColumn('admin_permissions.id', 'admin_role_permissions.admin_permission_id')
                ->where('admin_permissions.slug', 'settings.manage');
        })->delete();
        $this->post('/admin/videos/categories', [
            'slug' => 'unauthorized-category', 'name' => 'Unauthorized category', 'sort_order' => 0, 'is_active' => '1',
        ])->assertForbidden();
        $this->assertDatabaseMissing('video_categories', ['slug' => 'unauthorized-category']);
    }

    private function permission(string $slug, string $name): int
    {
        $id = (int) DB::table('admin_permissions')->where('slug', $slug)->value('id');
        if ($id === 0) {
            $id = (int) DB::table('admin_permissions')->insertGetId([
                'name' => $name, 'slug' => $slug, 'created_at' => now('UTC'),
            ]);
        }

        return $id;
    }
}
