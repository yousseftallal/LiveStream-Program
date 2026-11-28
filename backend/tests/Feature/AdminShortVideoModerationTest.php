<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminShortVideoModerationTest extends TestCase
{
    private AdminUser $admin;

    private int $postId;

    private int $actionPermissionId;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('username');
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
            $table->unsignedBigInteger('byte_size');
        });
        Schema::create('admin_users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password_hash');
            $table->string('status')->default('active');
            $table->binary('mfa_secret_encrypted')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('admin_roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->string('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });
        Schema::create('admin_permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->string('description')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('admin_user_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('admin_user_id');
            $table->unsignedBigInteger('admin_role_id');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->primary(['admin_user_id', 'admin_role_id']);
        });
        Schema::create('admin_role_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('admin_role_id');
            $table->unsignedBigInteger('admin_permission_id');
            $table->timestamp('created_at')->nullable();
            $table->primary(['admin_role_id', 'admin_permission_id']);
        });
        Schema::create('moderation_actions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('admin_user_id')->nullable();
            $table->unsignedBigInteger('report_id')->nullable();
            $table->string('target_type');
            $table->unsignedBigInteger('target_id');
            $table->string('action_type');
            $table->string('reason');
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->text('metadata')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('admin_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('admin_user_id')->nullable();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->text('before_data')->nullable();
            $table->text('after_data')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        $now = now();
        $userId = DB::table('users')->insertGetId(['username' => 'video_creator']);
        $this->postId = DB::table('social_posts')->insertGetId([
            'user_id' => $userId, 'content_text' => 'Review this clip', 'content_format' => 'short_video',
            'visibility' => 'public', 'status' => 'draft', 'published_at' => null,
            'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null,
        ]);
        DB::table('post_media')->insert([
            'post_id' => $this->postId, 'media_type' => 'video', 'processing_status' => 'processed', 'storage_key' => 'private/clip.mp4', 'byte_size' => 1048576,
        ]);

        $roleId = DB::table('admin_roles')->insertGetId([
            'name' => 'Moderator', 'slug' => 'moderator', 'is_system' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $readPermission = DB::table('admin_permissions')->insertGetId(['name' => 'Review reports', 'slug' => 'moderation.reports.review']);
        $this->actionPermissionId = DB::table('admin_permissions')->insertGetId(['name' => 'Apply moderation', 'slug' => 'moderation.actions.create']);
        $this->admin = AdminUser::query()->create([
            'name' => 'Content Moderator', 'email' => 'moderator@example.test', 'password_hash' => 'test-password', 'status' => 'active',
        ]);
        DB::table('admin_user_roles')->insert([
            'admin_user_id' => $this->admin->id, 'admin_role_id' => $roleId, 'assigned_by' => null,
        ]);
        DB::table('admin_role_permissions')->insert([
            ['admin_role_id' => $roleId, 'admin_permission_id' => $readPermission],
            ['admin_role_id' => $roleId, 'admin_permission_id' => $this->actionPermissionId],
        ]);

        $this->actingAs($this->admin, 'admin');
    }

    protected function tearDown(): void
    {
        foreach (['admin_activity_logs', 'moderation_actions', 'admin_role_permissions', 'admin_user_roles', 'admin_permissions', 'admin_roles', 'admin_users', 'post_media', 'social_posts', 'video_categories', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_moderator_can_review_and_hide_a_short_video_with_audit_trail(): void
    {
        $this->get('/admin/videos')->assertOk()->assertSee('Review this clip');

        $this->post('/admin/videos/'.$this->postId.'/moderate', [
            'action' => 'hide', 'reason' => 'Needs a content policy review.',
        ])->assertRedirect();

        $this->assertDatabaseHas('social_posts', ['id' => $this->postId, 'status' => 'hidden']);
        $this->assertDatabaseHas('moderation_actions', [
            'target_type' => 'short_video', 'target_id' => $this->postId, 'action_type' => 'video_hidden',
        ]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $this->admin->id, 'action' => 'short_videos.moderated', 'subject_id' => $this->postId,
        ]);
    }

    public function test_removed_short_video_cannot_be_restored_from_review_screen(): void
    {
        DB::table('social_posts')->where('id', $this->postId)->update(['status' => 'removed']);

        $this->post('/admin/videos/'.$this->postId.'/moderate', [
            'action' => 'publish', 'reason' => 'Attempted restore',
        ])->assertStatus(409);

        $this->assertDatabaseHas('social_posts', ['id' => $this->postId, 'status' => 'removed']);
    }

    public function test_review_permission_without_moderation_permission_cannot_change_video_status(): void
    {
        DB::table('admin_role_permissions')->where('admin_permission_id', $this->actionPermissionId)->delete();

        $this->post('/admin/videos/'.$this->postId.'/moderate', [
            'action' => 'hide', 'reason' => 'Attempted moderation',
        ])->assertForbidden();

        $this->assertDatabaseHas('social_posts', ['id' => $this->postId, 'status' => 'draft']);
    }
}
