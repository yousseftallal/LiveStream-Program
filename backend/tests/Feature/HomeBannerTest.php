<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HomeBannerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('banners', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 160);
            $table->string('image_url', 2048);
            $table->string('target_url', 2048)->nullable();
            $table->string('placement', 32)->default('explore');
            $table->string('locale_code', 12)->default('*');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 16)->default('draft');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('admin_users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->string('status')->default('active');
            $table->binary('mfa_secret_encrypted')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('admin_roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('admin_permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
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

        Schema::create('admin_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('admin_user_id')->nullable();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->binary('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->text('before_data')->nullable();
            $table->text('after_data')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function test_public_feed_returns_only_active_published_home_banners_in_locale_order(): void
    {
        $this->travelTo(now('UTC'));

        $this->insertBanner('Arabic campaign', ['locale_code' => 'ar', 'sort_order' => 4]);
        $this->insertBanner('Global campaign', ['locale_code' => '*', 'sort_order' => 0]);
        $this->insertBanner('English campaign', ['locale_code' => 'en']);
        $this->insertBanner('Startup image', ['placement' => 'startup']);
        $this->insertBanner('Draft campaign', ['status' => 'draft']);
        $this->insertBanner('Expired campaign', ['ends_at' => now('UTC')->subMinute()]);

        $this->getJson('/api/v1/home-banners?locale_code=ar')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.title', 'Arabic campaign')
            ->assertJsonPath('data.1.title', 'Global campaign')
            ->assertJsonCount(2, 'data');
    }

    public function test_home_banner_management_requires_settings_permission(): void
    {
        $this->get('/admin/home-banners')->assertRedirect('/admin/login');

        $admin = $this->createAdminWithPermission('users.read');
        $this->actingAs($admin, 'admin')
            ->get('/admin/home-banners')
            ->assertForbidden();
    }

    public function test_settings_manager_can_open_home_banner_uploader(): void
    {
        $admin = $this->createAdminWithPermission('settings.manage');

        $this->actingAs($admin, 'admin')
            ->get('/admin/home-banners')
            ->assertOk()
            ->assertSee('Home page banners')
            ->assertSee('Upload home banners')
            ->assertSee('multiple', false);
    }

    public function test_admin_can_upload_multiple_home_banners_and_audit_each_record(): void
    {
        Storage::fake('public');
        $admin = $this->createAdminWithPermission('settings.manage');

        $this->actingAs($admin, 'admin')
            ->post('/admin/home-banners', [
                'title' => 'November campaign',
                'images' => [
                    UploadedFile::fake()->image('campaign-one.jpg', 100, 50),
                    UploadedFile::fake()->image('campaign-two.png', 100, 50),
                ],
                'locale_code' => 'ar',
                'sort_order' => 3,
                'status' => 'published',
            ])
            ->assertRedirect('/admin/home-banners');

        $this->assertSame(2, DB::table('banners')->where('placement', 'explore')->count());
        $this->assertSame(2, DB::table('admin_activity_logs')->where('action', 'home_banners.created')->count());
        $this->assertCount(2, Storage::disk('public')->allFiles('banners/explore'));
    }

    public function test_admin_can_archive_a_home_banner_and_record_the_change(): void
    {
        $admin = $this->createAdminWithPermission('settings.manage');
        $this->insertBanner('Campaign to archive');
        $bannerId = (int) DB::table('banners')->value('id');

        $this->actingAs($admin, 'admin')
            ->patch('/admin/home-banners/'.$bannerId, [
                'title' => 'Campaign to archive',
                'locale_code' => '*',
                'sort_order' => 0,
                'status' => 'archived',
            ])
            ->assertRedirect('/admin/home-banners');

        $this->assertDatabaseHas('banners', ['id' => $bannerId, 'status' => 'archived']);
        $this->assertDatabaseHas('admin_activity_logs', [
            'action' => 'home_banners.updated',
            'subject_id' => $bannerId,
        ]);
    }

    private function insertBanner(string $title, array $overrides = []): void
    {
        DB::table('banners')->insert(array_merge([
            'title' => $title,
            'image_url' => 'https://example.test/'.$title.'.jpg',
            'target_url' => null,
            'placement' => 'explore',
            'locale_code' => '*',
            'sort_order' => 0,
            'status' => 'published',
            'starts_at' => now('UTC')->subMinute(),
            'ends_at' => now('UTC')->addHour(),
            'created_by' => null,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ], $overrides));
    }

    private function createAdminWithPermission(string $permission): AdminUser
    {
        $admin = AdminUser::query()->create([
            'name' => 'Test administrator',
            'email' => 'admin@example.test',
            'password_hash' => 'test-password',
            'status' => 'active',
        ]);
        $roleId = DB::table('admin_roles')->insertGetId([
            'name' => 'Settings manager',
            'slug' => 'settings-manager',
            'is_system' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => $permission,
            'slug' => $permission,
            'created_at' => now(),
        ]);
        DB::table('admin_user_roles')->insert([
            'admin_user_id' => $admin->id,
            'admin_role_id' => $roleId,
            'created_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert([
            'admin_role_id' => $roleId,
            'admin_permission_id' => $permissionId,
            'created_at' => now(),
        ]);

        return $admin;
    }
}
