<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminAccessControlTest extends TestCase
{
    private AdminUser $superAdmin;

    private AdminUser $targetAdmin;

    private int $superRoleId;

    private int $moderatorRoleId;

    private int $userReadPermissionId;

    private int $financeReadPermissionId;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('admin_users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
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
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->text('before_data')->nullable();
            $table->text('after_data')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        $this->superRoleId = DB::table('admin_roles')->insertGetId([
            'name' => 'Super administrator', 'slug' => 'super_admin', 'is_system' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->moderatorRoleId = DB::table('admin_roles')->insertGetId([
            'name' => 'Moderator', 'slug' => 'moderator', 'is_system' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $financeRoleId = DB::table('admin_roles')->insertGetId([
            'name' => 'Finance operator', 'slug' => 'finance_operator', 'is_system' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->userReadPermissionId = DB::table('admin_permissions')->insertGetId(['name' => 'View users', 'slug' => 'users.read']);
        $this->financeReadPermissionId = DB::table('admin_permissions')->insertGetId(['name' => 'Read finance', 'slug' => 'finance.read']);

        $this->superAdmin = AdminUser::query()->create([
            'name' => 'Root Operator', 'email' => 'root@example.test', 'password_hash' => 'test-password', 'status' => 'active',
        ]);
        $this->targetAdmin = AdminUser::query()->create([
            'name' => 'Target Operator', 'email' => 'target@example.test', 'password_hash' => 'test-password', 'status' => 'active',
        ]);

        DB::table('admin_user_roles')->insert([
            ['admin_user_id' => $this->superAdmin->id, 'admin_role_id' => $this->superRoleId, 'assigned_by' => null],
            ['admin_user_id' => $this->targetAdmin->id, 'admin_role_id' => $this->moderatorRoleId, 'assigned_by' => $this->superAdmin->id],
        ]);
        DB::table('admin_role_permissions')->insert([
            'admin_role_id' => $this->superRoleId,
            'admin_permission_id' => $this->userReadPermissionId,
        ]);
        DB::table('admin_role_permissions')->insert([
            'admin_role_id' => $this->moderatorRoleId,
            'admin_permission_id' => $this->userReadPermissionId,
        ]);

        $this->actingAs($this->superAdmin, 'admin');
    }

    protected function tearDown(): void
    {
        foreach (['admin_activity_logs', 'admin_role_permissions', 'admin_user_roles', 'admin_permissions', 'admin_roles', 'admin_users'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_super_admin_can_view_access_control_and_update_audited_role_permissions(): void
    {
        $this->get('/admin/access-control')->assertOk()->assertSee('Roles and permissions');

        $this->patch('/admin/access-control/roles/'.$this->moderatorRoleId.'/permissions', [
            'permission_ids' => [$this->financeReadPermissionId],
        ])->assertRedirect();

        $this->assertDatabaseHas('admin_role_permissions', [
            'admin_role_id' => $this->moderatorRoleId,
            'admin_permission_id' => $this->financeReadPermissionId,
        ]);
        $this->assertDatabaseMissing('admin_role_permissions', [
            'admin_role_id' => $this->moderatorRoleId,
            'admin_permission_id' => $this->userReadPermissionId,
        ]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $this->superAdmin->id,
            'action' => 'admin_roles.permissions_updated',
        ]);
    }

    public function test_non_super_admin_cannot_open_access_control(): void
    {
        $this->actingAs($this->targetAdmin, 'admin')
            ->get('/admin/access-control')
            ->assertForbidden();

        $this->get('/admin')->assertForbidden();
    }

    public function test_super_admin_role_cannot_be_granted_from_dashboard(): void
    {
        $this->patch('/admin/access-control/admins/'.$this->targetAdmin->id.'/roles', [
            'role_ids' => [$this->superRoleId],
        ])->assertStatus(422);

        $this->assertDatabaseMissing('admin_user_roles', [
            'admin_user_id' => $this->targetAdmin->id,
            'admin_role_id' => $this->superRoleId,
        ]);
    }

    public function test_administrator_cannot_change_own_roles(): void
    {
        $this->patch('/admin/access-control/admins/'.$this->superAdmin->id.'/roles', [
            'role_ids' => [],
        ])->assertStatus(409);

        $this->assertDatabaseHas('admin_user_roles', [
            'admin_user_id' => $this->superAdmin->id,
            'admin_role_id' => $this->superRoleId,
        ]);
    }
}
