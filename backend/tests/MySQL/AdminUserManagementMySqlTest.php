<?php

namespace Tests\MySQL;

use App\Jobs\SendAdminNotification;
use App\Jobs\SendFcmPush;
use App\Models\AdminUser;
use App\Models\User;
use App\Services\AdminTotpService;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminUserManagementMySqlTest extends TestCase
{
    private AdminUser $admin;

    private int $userId;

    private int $roleId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'This suite must use a disposable MySQL database.');
        $now = now('UTC');
        $user = User::query()->create([
            'username' => 'adminuser_'.Str::lower(Str::random(20)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $this->userId = (int) $user->id;
        DB::table('user_profiles')->insert([
            'user_id' => $this->userId, 'display_name' => 'Original profile', 'bio' => 'Existing bio', 'avatar_url' => null,
            'cover_url' => null, 'gender' => null, 'birth_date' => null, 'country_code' => 'EG', 'region' => 'Cairo',
            'city' => 'Cairo', 'profile_visibility' => 'public', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('user_sessions')->insert([
            'user_id' => $this->userId, 'device_id' => null, 'token_hash' => random_bytes(32), 'ip_address' => null,
            'user_agent' => 'integration-test', 'expires_at' => $now->copy()->addDay(), 'revoked_at' => null, 'created_at' => $now,
        ]);
        DB::table('social_posts')->insert([
            'user_id' => $this->userId, 'content_text' => 'Test user activity', 'content_format' => 'post', 'visibility' => 'public',
            'status' => 'published', 'location_name' => null, 'published_at' => $now, 'created_at' => $now,
            'updated_at' => $now, 'deleted_at' => null,
        ]);

        $this->roleId = (int) DB::table('admin_roles')->insertGetId([
            'name' => 'User management integration', 'slug' => 'mysql-user-admin-'.Str::lower(Str::random(10)),
            'is_system' => false, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $permissionIds = [];
        foreach ([['Read users', 'users.read'], ['Manage users', 'users.manage'], ['Manage settings', 'settings.manage'], ['Read finance', 'finance.read']] as [$name, $slug]) {
            $permissionId = (int) DB::table('admin_permissions')->where('slug', $slug)->value('id');
            if (! $permissionId) {
                $permissionId = (int) DB::table('admin_permissions')->insertGetId(['name' => $name, 'slug' => $slug, 'created_at' => $now]);
            }
            if ($slug !== 'finance.read') {
                $permissionIds[] = $permissionId;
            }
        }
        $this->admin = AdminUser::query()->create([
            'name' => 'User Management Admin', 'email' => 'useradmin_'.Str::lower(Str::random(16)).'@example.test',
            'password_hash' => 'mysql-integration-only', 'status' => 'active',
        ]);
        DB::table('admin_user_roles')->insert([
            'admin_user_id' => $this->admin->id, 'admin_role_id' => $this->roleId, 'assigned_by' => null, 'created_at' => $now,
        ]);
        foreach ($permissionIds as $permissionId) {
            DB::table('admin_role_permissions')->insert([
                'admin_role_id' => $this->roleId, 'admin_permission_id' => $permissionId, 'created_at' => $now,
            ]);
        }
        $this->actingAs($this->admin, 'admin');
    }

    public function test_admin_can_edit_only_permitted_profile_fields_and_view_real_activity(): void
    {
        $createdAt = DB::table('user_profiles')->where('user_id', $this->userId)->value('created_at');

        $this->get('/admin/users/'.$this->userId)->assertOk()
            ->assertSee('Recent account activity')->assertSee('Session')->assertSee('Content #');

        $this->patch('/admin/users/'.$this->userId.'/profile', [
            'display_name' => 'Updated profile', 'bio' => 'Updated bio', 'country_code' => 'us', 'region' => 'California', 'city' => 'Oakland',
        ])->assertRedirect();

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $this->userId, 'display_name' => 'Updated profile', 'bio' => 'Updated bio',
            'country_code' => 'US', 'region' => 'California', 'city' => 'Oakland',
        ]);
        $this->assertSame($createdAt, DB::table('user_profiles')->where('user_id', $this->userId)->value('created_at'));
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $this->admin->id, 'action' => 'users.profile_updated', 'subject_type' => 'user', 'subject_id' => $this->userId,
        ]);
        $this->assertDatabaseMissing('users', ['id' => $this->userId, 'username' => 'Updated profile']);
    }

    public function test_user_profile_edit_is_denied_without_users_manage_permission(): void
    {
        DB::table('admin_role_permissions')->where('admin_role_id', $this->roleId)->whereExists(static function ($query): void {
            $query->selectRaw('1')->from('admin_permissions')
                ->whereColumn('admin_permissions.id', 'admin_role_permissions.admin_permission_id')
                ->where('admin_permissions.slug', 'users.manage');
        })->delete();

        $this->patch('/admin/users/'.$this->userId.'/profile', [
            'display_name' => 'Unauthorized edit', 'bio' => 'Must be denied', 'country_code' => 'EG',
        ])->assertForbidden();
        $this->assertSame('Original profile', DB::table('user_profiles')->where('user_id', $this->userId)->value('display_name'));
        $this->assertDatabaseMissing('admin_activity_logs', ['action' => 'users.profile_updated', 'subject_id' => $this->userId]);
    }

    public function test_admin_can_change_own_password_only_with_current_password_and_action_is_audited(): void
    {
        $this->get('/admin/password')->assertOk()->assertSee('Current password');
        $originalHash = (string) DB::table('admin_users')->where('id', $this->admin->id)->value('password_hash');
        $this->put('/admin/password', [
            'current_password' => 'wrong-current-password', 'password' => 'New-secure-password-2026',
            'password_confirmation' => 'New-secure-password-2026',
        ])->assertSessionHasErrors('current_password');
        $this->assertSame($originalHash, DB::table('admin_users')->where('id', $this->admin->id)->value('password_hash'));
        $this->assertDatabaseMissing('admin_activity_logs', ['action' => 'admin.password_changed', 'subject_id' => $this->admin->id]);

        $this->put('/admin/password', [
            'current_password' => 'mysql-integration-only', 'password' => 'New-secure-password-2026',
            'password_confirmation' => 'New-secure-password-2026',
        ])->assertRedirect()->assertSessionHas('status');
        $updatedHash = (string) DB::table('admin_users')->where('id', $this->admin->id)->value('password_hash');
        $this->assertNotSame($originalHash, $updatedHash);
        $this->assertTrue(Hash::check('New-secure-password-2026', $updatedHash));
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $this->admin->id, 'action' => 'admin.password_changed', 'subject_type' => 'admin_user', 'subject_id' => $this->admin->id,
        ]);
        $audit = DB::table('admin_activity_logs')->where('action', 'admin.password_changed')->where('subject_id', $this->admin->id)->first();
        $this->assertStringNotContainsString('New-secure-password-2026', (string) $audit->after_data);
    }

    public function test_admin_totp_setup_is_encrypted_and_required_during_future_sign_in(): void
    {
        config(['cache.default' => 'database']);
        $totp = app(AdminTotpService::class);
        $this->get('/admin/security')->assertOk()->assertSee('Authenticator verification is disabled')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->post('/admin/security/mfa/setup', ['current_password' => 'mysql-integration-only'])
            ->assertOk()->assertSee('otpauth://totp/')->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $setup = app('session.store')->get('admin_mfa_setup');
        $this->assertIsArray($setup);
        $secret = $setup['secret'];
        $enableCode = $totp->code($secret, now('UTC')->timestamp);

        $this->post('/admin/security/mfa/enable', [
            'current_password' => 'mysql-integration-only', 'code' => $enableCode,
        ])->assertRedirect('/admin/security')->assertSessionHas('status');
        $encryptedSecret = (string) DB::table('admin_users')->where('id', $this->admin->id)->value('mfa_secret_encrypted');
        $this->assertNotSame($secret, $encryptedSecret);
        $this->assertSame($secret, Crypt::decryptString($encryptedSecret));
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'admin.mfa_enabled', 'subject_id' => $this->admin->id]);
        $recoveryCodes = app('session.store')->get('admin_mfa_recovery_codes');
        $this->assertCount(10, $recoveryCodes);
        $this->assertTrue(DB::table('information_schema.table_constraints')->where('constraint_schema', DB::getDatabaseName())
            ->where('table_name', 'admin_mfa_recovery_codes')->where('constraint_name', 'uq_admin_mfa_recovery_code')->where('constraint_type', 'UNIQUE')->exists());
        $this->assertTrue(DB::table('information_schema.table_constraints')->where('constraint_schema', DB::getDatabaseName())
            ->where('table_name', 'admin_mfa_recovery_codes')->where('constraint_name', 'fk_admin_mfa_recovery_admin')->where('constraint_type', 'FOREIGN KEY')->exists());
        $this->assertTrue(DB::table('information_schema.statistics')->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'admin_mfa_recovery_codes')->where('index_name', 'ix_admin_mfa_recovery_unused')->exists());
        foreach ($recoveryCodes as $recoveryCode) {
            $codeHash = hash_hmac('sha256', str_replace('-', '', $recoveryCode), (string) config('app.key'));
            $this->assertDatabaseHas('admin_mfa_recovery_codes', [
                'admin_user_id' => $this->admin->id, 'code_hash' => $codeHash, 'used_at' => null,
            ]);
        }

        Auth::guard('admin')->logout();
        $this->post('/admin/login', [
            'identifier' => $this->admin->email, 'password' => 'mysql-integration-only',
        ])->assertRedirect('/admin/mfa');
        $this->get('/admin/mfa')->assertOk()->assertSee('recovery code');
        $this->post('/admin/mfa', ['code' => $enableCode])->assertSessionHasErrors('code');
        $recoveryCode = $recoveryCodes[0];
        $this->post('/admin/mfa', ['code' => $recoveryCode])->assertRedirect();
        $this->assertAuthenticatedAs($this->admin, 'admin');
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'admin.mfa_recovery_code_used', 'subject_id' => $this->admin->id]);
        $usedCodeHash = hash_hmac('sha256', str_replace('-', '', $recoveryCode), (string) config('app.key'));
        $this->assertNotNull(DB::table('admin_mfa_recovery_codes')->where('admin_user_id', $this->admin->id)->where('code_hash', $usedCodeHash)->value('used_at'));

        Auth::guard('admin')->logout();
        $this->post('/admin/login', ['identifier' => $this->admin->email, 'password' => 'mysql-integration-only'])->assertRedirect('/admin/mfa');
        $this->post('/admin/mfa', ['code' => $recoveryCode])->assertSessionHasErrors('code');
        $this->assertGuest('admin');
        $this->travel(31)->seconds();
        $validCode = $totp->code($secret, now('UTC')->timestamp);
        $invalidCode = str_pad((string) (((int) $validCode + 1) % 1_000_000), 6, '0', STR_PAD_LEFT);
        $this->post('/admin/mfa', ['code' => $invalidCode])->assertSessionHasErrors('code');
        $this->post('/admin/mfa', ['code' => $validCode])->assertRedirect();
        $this->assertAuthenticatedAs($this->admin, 'admin');
        $this->get('/admin/password')->assertOk();

        $this->travel(31)->seconds();
        $this->get('/admin/security')->assertOk()->assertSee('Authenticator verification is enabled');
        $this->post('/admin/security/mfa/recovery-codes', [
            'current_password' => 'mysql-integration-only', 'code' => $totp->code($secret, now('UTC')->timestamp),
        ])->assertRedirect()->assertSessionHas('status');
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'admin.mfa_recovery_codes_regenerated', 'subject_id' => $this->admin->id]);
        $newRecoveryCodes = app('session.store')->get('admin_mfa_recovery_codes');
        $this->assertCount(10, $newRecoveryCodes);
        $this->assertDatabaseMissing('admin_mfa_recovery_codes', ['admin_user_id' => $this->admin->id, 'code_hash' => $usedCodeHash]);

        $this->travel(31)->seconds();
        $this->delete('/admin/security/mfa', [
            'current_password' => 'mysql-integration-only', 'code' => $totp->code($secret, now('UTC')->timestamp),
        ])->assertRedirect('/admin/security')->assertSessionHas('status');
        $this->assertNull(DB::table('admin_users')->where('id', $this->admin->id)->value('mfa_secret_encrypted'));
        $this->assertSame(0, DB::table('admin_mfa_recovery_codes')->where('admin_user_id', $this->admin->id)->count());
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'admin.mfa_disabled', 'subject_id' => $this->admin->id]);
    }

    public function test_database_cache_and_session_drivers_use_additive_runtime_tables(): void
    {
        $cache = Cache::store('database');
        $cacheKey = 'phase02-cache-test:'.Str::lower(Str::random(20));
        $this->assertTrue($cache->add($cacheKey, 'first', 60));
        $this->assertFalse($cache->add($cacheKey, 'duplicate', 60));
        $cache->forget($cacheKey);

        $session = app('session')->driver('database');
        $session->start();
        $sessionId = $session->getId();
        $session->put('phase02_test_value', 'stored');
        $session->save();
        $this->assertDatabaseHas('sessions', ['id' => $sessionId]);
        DB::table('sessions')->where('id', $sessionId)->delete();

        $jobId = Queue::connection('database')->push(new SendFcmPush($this->userId, 'Queue infrastructure test', 'Queued safely.'));
        $this->assertNotNull($jobId);
        $this->assertDatabaseHas('jobs', ['id' => $jobId, 'queue' => 'default']);
        DB::table('jobs')->where('id', $jobId)->delete();
    }

    public function test_admin_can_view_host_and_agency_detail_from_real_earnings_and_membership_records(): void
    {
        $now = now('UTC');
        $host = User::query()->create([
            'username' => 'partnerhost_'.Str::lower(Str::random(16)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $owner = User::query()->create([
            'username' => 'agencyowner_'.Str::lower(Str::random(16)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $agencyId = (int) DB::table('agencies')->insertGetId([
            'name' => 'Detail test agency', 'code' => 'detail_'.Str::lower(Str::random(12)), 'owner_user_id' => $owner->id,
            'status' => 'active', 'country_code' => 'EG', 'contact_email' => 'agency@example.test', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('host_profiles')->insert([
            'user_id' => $host->id, 'host_status' => 'active', 'revenue_share_bps' => 7000, 'agency_id' => $agencyId,
            'approved_by' => null, 'approved_at' => $now, 'started_at' => $now, 'ended_at' => null,
            'payout_minimum_coins' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('agency_members')->insert([
            'agency_id' => $agencyId, 'user_id' => $host->id, 'member_role' => 'host', 'status' => 'active',
            'joined_at' => $now, 'left_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('wallets')->insert([
            'user_id' => $host->id, 'account_code' => null, 'wallet_type' => 'host_earnings', 'unit_code' => 'COIN',
            'available_balance' => 250, 'held_balance' => 25, 'version' => 0, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $this->get('/admin/hosts/applications?host_q='.rawurlencode($host->username).'&host_status=active')->assertOk()->assertSee($host->username);
        $this->get('/admin/agencies?q='.rawurlencode('Detail test agency').'&status=active')->assertOk()->assertSee('Detail test agency');
        $this->get('/admin/hosts/'.$host->id)->assertOk()
            ->assertSee($host->username)->assertSee('Available / held')->assertSee('No host earnings are recorded.');
        $this->get('/admin/agencies/'.$agencyId)->assertOk()
            ->assertSee('Detail test agency')->assertSee($host->username)->assertSee('No commissions are recorded.');

        DB::table('admin_role_permissions')->where('admin_role_id', $this->roleId)->whereExists(static function ($query): void {
            $query->selectRaw('1')->from('admin_permissions')
                ->whereColumn('admin_permissions.id', 'admin_role_permissions.admin_permission_id')
                ->where('admin_permissions.slug', 'users.read');
        })->delete();
        $this->get('/admin/hosts/'.$host->id)->assertForbidden();
    }

    public function test_dashboard_metrics_are_rendered_from_the_live_mysql_database(): void
    {
        $superAdminRoleId = (int) DB::table('admin_roles')->where('slug', 'super_admin')->value('id');
        if ($superAdminRoleId === 0) {
            $superAdminRoleId = (int) DB::table('admin_roles')->insertGetId([
                'name' => 'Super administrator', 'slug' => 'super_admin', 'description' => 'Integration test role',
                'is_system' => true, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
        }
        DB::table('admin_user_roles')->insertOrIgnore([
            'admin_user_id' => $this->admin->id, 'admin_role_id' => $superAdminRoleId, 'assigned_by' => null, 'created_at' => now('UTC'),
        ]);

        $this->get('/admin')->assertOk()->assertSee('Platform overview')->assertSee('Recharge revenue')
            ->assertSee('Active hosts')->assertSee('Recent admin activity');
    }

    public function test_admin_can_manage_recharge_catalog_and_setting_permission_is_required(): void
    {
        $this->post('/admin/coin-packages', [
            'code' => 'mysql-pack-'.Str::lower(Str::random(8)), 'display_name' => 'Test coins', 'coin_amount' => 500,
            'bonus_coin_amount' => 50, 'price_amount' => '4.99', 'currency_code' => 'usd',
            'store_product_id' => 'test.product.'.Str::lower(Str::random(8)), 'sort_order' => 4, 'is_active' => 1,
        ])->assertRedirect();
        $package = DB::table('coin_packages')->where('display_name', 'Test coins')->orderByDesc('id')->first();
        $this->assertNotNull($package);
        $this->assertSame('USD', $package->currency_code);
        $this->assertSame(1, (int) $package->is_active);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $this->admin->id, 'action' => 'coin_packages.created',
            'subject_type' => 'coin_package', 'subject_id' => $package->id,
        ]);

        $this->patch('/admin/coin-packages/'.$package->id, [
            'display_name' => 'Updated test coins', 'coin_amount' => 700, 'bonus_coin_amount' => 0,
            'price_amount' => '5.50', 'currency_code' => 'EUR', 'store_product_id' => null, 'sort_order' => 6, 'is_active' => 0,
        ])->assertRedirect();
        $this->assertDatabaseHas('coin_packages', [
            'id' => $package->id, 'display_name' => 'Updated test coins', 'coin_amount' => 700,
            'currency_code' => 'EUR', 'is_active' => 0,
        ]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $this->admin->id, 'action' => 'coin_packages.updated',
            'subject_type' => 'coin_package', 'subject_id' => $package->id,
        ]);

        DB::table('admin_role_permissions')->where('admin_role_id', $this->roleId)->whereExists(static function ($query): void {
            $query->selectRaw('1')->from('admin_permissions')
                ->whereColumn('admin_permissions.id', 'admin_role_permissions.admin_permission_id')
                ->where('admin_permissions.slug', 'settings.manage');
        })->delete();
        $this->post('/admin/coin-packages', [
            'code' => 'mysql-denied-'.Str::lower(Str::random(8)), 'display_name' => 'Denied', 'coin_amount' => 100,
            'bonus_coin_amount' => 0, 'price_amount' => '1.00', 'currency_code' => 'USD', 'sort_order' => 0,
        ])->assertForbidden();
        $this->assertDatabaseMissing('coin_packages', ['display_name' => 'Denied']);
    }

    public function test_financial_analytics_requires_finance_read_and_queries_mysql_records(): void
    {
        $this->get('/admin/analytics')->assertForbidden();
        $this->get('/admin/analytics/export')->assertForbidden();
        $permissionId = (int) DB::table('admin_permissions')->where('slug', 'finance.read')->value('id');
        DB::table('admin_role_permissions')->insert([
            'admin_role_id' => $this->roleId, 'admin_permission_id' => $permissionId, 'created_at' => now('UTC'),
        ]);

        $this->get('/admin/analytics?days=7')->assertOk()
            ->assertSee('Captured recharge payments')->assertSee('Gift economy')->assertSee('Live room statistics');

        $now = now('UTC');
        DB::table('users')->where('id', $this->userId)->update(['registered_at' => $now]);
        $response = $this->get('/admin/analytics/export?days=7')->assertOk();
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('admin-analytics.csv', $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('report,period_utc,label,currency,count,amount', $csv);
        $this->assertStringContainsString('registrations,'.$now->toDateString(), $csv);
        $this->assertStringContainsString('New registrations', $csv);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $this->admin->id, 'action' => 'admin_analytics.exported', 'subject_type' => 'analytics',
        ]);
        $this->get('/admin/analytics/export?days=14')->assertSessionHasErrors('days');
    }

    public function test_gift_categories_and_animation_metadata_are_database_backed_and_audited(): void
    {
        $categorySlug = 'test-'.Str::lower(Str::random(12));
        $this->post('/admin/gift-categories', [
            'name' => 'Test category', 'slug' => $categorySlug, 'sort_order' => 2, 'is_active' => 1,
        ])->assertRedirect();
        $category = DB::table('gift_categories')->where('slug', $categorySlug)->first();
        $this->assertNotNull($category);

        $this->post('/admin/gift-animations', [
            'name' => 'Test animation', 'asset_key' => 'gift-assets/test/file.json', 'preview_key' => 'gift-assets/test/preview.png',
            'duration_ms' => 2500, 'renderer' => 'lottie', 'version' => '1.0',
        ])->assertRedirect();
        $animation = DB::table('gift_animations')->where('name', 'Test animation')->first();
        $this->assertNotNull($animation);
        $this->assertSame(2500, (int) $animation->duration_ms);

        $giftCode = 'test-gift-'.Str::lower(Str::random(8));
        $this->post('/admin/gifts', [
            'code' => $giftCode, 'name' => 'Test gift', 'icon_url' => 'https://example.test/gift.png',
            'category_id' => $category->id, 'animation_id' => $animation->id, 'price_coins' => 5, 'sort_order' => 3, 'is_active' => 1,
        ])->assertRedirect();
        $gift = DB::table('gifts')->where('code', $giftCode)->first();
        $this->assertNotNull($gift);
        $this->assertSame((int) $animation->id, (int) $gift->animation_id);

        $this->patch('/admin/gift-categories/'.$category->id, [
            'name' => 'Disabled category', 'slug' => $categorySlug, 'sort_order' => 4, 'is_active' => 0,
        ])->assertRedirect();
        $this->assertDatabaseHas('gift_categories', ['id' => $category->id, 'is_active' => 0]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'gift_categories.created', 'subject_type' => 'gift_category', 'subject_id' => $category->id]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'gift_animations.created', 'subject_type' => 'gift_animation', 'subject_id' => $animation->id]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'gifts.created', 'subject_type' => 'gift', 'subject_id' => $gift->id]);
    }

    public function test_finance_search_and_sensitive_detail_pages_are_authorized_and_hide_provider_payloads(): void
    {
        $financePermissionId = (int) DB::table('admin_permissions')->where('slug', 'finance.read')->value('id');
        if (! $financePermissionId) {
            $financePermissionId = (int) DB::table('admin_permissions')->insertGetId([
                'name' => 'Read finance', 'slug' => 'finance.read', 'created_at' => now('UTC'),
            ]);
        }
        DB::table('admin_role_permissions')->insertOrIgnore([
            'admin_role_id' => $this->roleId, 'admin_permission_id' => $financePermissionId, 'created_at' => now('UTC'),
        ]);
        $now = now('UTC');
        $orderId = (int) DB::table('recharge_orders')->insertGetId([
            'user_id' => $this->userId, 'coin_package_id' => null, 'public_order_id' => (string) Str::ulid(),
            'idempotency_key' => 'finance-detail-'.Str::lower(Str::random(18)), 'coin_amount' => 200,
            'bonus_coin_amount' => 10, 'price_amount' => '3.99', 'currency_code' => 'USD', 'status' => 'failed',
            'expires_at' => null, 'paid_at' => null, 'fulfilled_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $paymentId = (int) DB::table('payment_transactions')->insertGetId([
            'recharge_order_id' => $orderId, 'provider' => 'sandbox', 'provider_transaction_id' => null,
            'provider_order_id' => 'test-provider-order', 'amount' => '3.99', 'currency_code' => 'USD',
            'status' => 'failed', 'provider_payload' => json_encode(['private_fixture_marker' => 'never-render-this'], JSON_THROW_ON_ERROR),
            'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $walletId = (int) DB::table('wallets')->insertGetId([
            'user_id' => $this->userId, 'account_code' => null, 'wallet_type' => 'coins', 'unit_code' => 'COIN',
            'available_balance' => 25, 'held_balance' => 0, 'version' => 1, 'status' => 'active',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $treasuryWalletId = (int) DB::table('wallets')->insertGetId([
            'user_id' => null, 'account_code' => 'mysql:finance-detail:'.Str::lower(Str::random(16)),
            'wallet_type' => 'platform_treasury', 'unit_code' => 'COIN', 'available_balance' => 25, 'held_balance' => 0,
            'version' => 1, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $transactionId = (int) DB::table('wallet_transactions')->insertGetId([
            'actor_user_id' => $this->userId, 'actor_admin_user_id' => null, 'idempotency_scope' => 'mysql:finance-detail',
            'idempotency_key' => 'finance-detail-'.Str::lower(Str::random(18)), 'operation_type' => 'test_transfer',
            'unit_code' => 'COIN', 'status' => 'posted', 'reference_type' => 'test', 'reference_id' => $orderId,
            'request_hash' => hash('sha256', (string) Str::uuid(), true), 'metadata' => null, 'created_at' => $now, 'posted_at' => $now,
        ]);
        DB::table('wallet_ledger_entries')->insert([
            'wallet_transaction_id' => $transactionId, 'wallet_id' => $walletId, 'unit_code' => 'COIN', 'line_number' => 1,
            'available_delta' => 25, 'held_delta' => 0, 'available_balance_after' => 25, 'held_balance_after' => 0,
            'entry_type' => 'credit', 'created_at' => $now,
        ]);
        DB::table('wallet_ledger_entries')->insert([
            'wallet_transaction_id' => $transactionId, 'wallet_id' => $treasuryWalletId, 'unit_code' => 'COIN', 'line_number' => 2,
            'available_delta' => -25, 'held_delta' => 0, 'available_balance_after' => 0, 'held_balance_after' => 0,
            'entry_type' => 'debit', 'created_at' => $now,
        ]);

        $this->get('/admin/finance?q='.rawurlencode((string) DB::table('recharge_orders')->where('id', $orderId)->value('public_order_id')).'&status=failed')
            ->assertOk()->assertSee('Payment transactions')->assertSee('failed');
        $this->get('/admin/finance/payments/'.$paymentId)->assertOk()
            ->assertSee('Order price snapshot')->assertSee('3.99 USD')->assertDontSee('never-render-this');
        $this->get('/admin/finance/transactions/'.$transactionId)->assertOk()
            ->assertSee('Immutable financial record')->assertSee('test_transfer')->assertSee('25 COIN');

        DB::table('admin_role_permissions')->where('admin_role_id', $this->roleId)->where('admin_permission_id', $financePermissionId)->delete();
        $this->get('/admin/finance/payments/'.$paymentId)->assertForbidden();
        $this->get('/admin/finance/transactions/'.$transactionId)->assertForbidden();
    }

    public function test_settings_manager_can_change_audited_feature_flags_and_other_roles_cannot(): void
    {
        $keys = ['features.gifts', 'features.live_rooms', 'features.recharge', 'features.short_videos'];
        $before = DB::table('system_settings')->whereIn('setting_key', $keys)->pluck('setting_value', 'setting_key')->all();
        try {
            $this->get('/admin/settings')->assertOk()->assertSee('User-facing feature toggles');
            $this->put('/admin/settings/features', [
                'feature_gifts' => '0', 'feature_live_rooms' => '1', 'feature_recharge' => '0', 'feature_short_videos' => '0',
            ])->assertRedirect();
            foreach (['gifts' => false, 'live_rooms' => true, 'recharge' => false, 'short_videos' => false] as $feature => $enabled) {
                $stored = DB::table('system_settings')->where('setting_key', 'features.'.$feature)->value('setting_value');
                $this->assertSame($enabled, json_decode((string) $stored, true));
            }
            $this->assertDatabaseHas('admin_activity_logs', ['admin_user_id' => $this->admin->id, 'action' => 'system_features.updated']);

            DB::table('admin_role_permissions')->where('admin_role_id', $this->roleId)->whereExists(static function ($query): void {
                $query->selectRaw('1')->from('admin_permissions')
                    ->whereColumn('admin_permissions.id', 'admin_role_permissions.admin_permission_id')
                    ->where('admin_permissions.slug', 'settings.manage');
            })->delete();
            $this->put('/admin/settings/features', [
                'feature_gifts' => '1', 'feature_live_rooms' => '1', 'feature_recharge' => '1', 'feature_short_videos' => '1',
            ])->assertForbidden();
            $this->assertFalse(json_decode((string) DB::table('system_settings')->where('setting_key', 'features.gifts')->value('setting_value'), true));
        } finally {
            foreach ($keys as $key) {
                if (array_key_exists($key, $before)) {
                    DB::table('system_settings')->where('setting_key', $key)->update(['setting_value' => $before[$key], 'updated_at' => now('UTC')]);
                } else {
                    DB::table('system_settings')->where('setting_key', $key)->delete();
                }
            }
        }
    }

    public function test_notification_country_audience_is_queued_audited_and_delivered_only_to_matching_active_users(): void
    {
        $countryCode = $this->unusedCountryCode();
        $recipient = $this->createNotificationRecipient($countryCode);
        $outsideAudience = $this->createNotificationRecipient($this->unusedCountryCode($countryCode));
        Queue::fake();

        $this->post('/admin/notifications', [
            'audience' => 'country', 'country_code' => strtolower($countryCode),
            'title' => 'Regional update', 'body' => 'A message for this region.',
        ])->assertRedirect();

        $queued = null;
        Queue::assertPushed(SendAdminNotification::class, function (SendAdminNotification $job) use (&$queued, $countryCode): bool {
            $queued = $job;

            return $job->audience === 'country' && $job->countryCode === $countryCode;
        });
        $this->assertNotNull($queued);
        $queued->handle(app(NotificationService::class));

        $this->assertDatabaseHas('notifications', ['user_id' => $recipient, 'title' => 'Regional update']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $outsideAudience, 'title' => 'Regional update']);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $this->admin->id, 'action' => 'notifications.broadcast_queued',
        ]);
    }

    public function test_active_host_notification_audience_excludes_regular_users(): void
    {
        $host = User::query()->create([
            'username' => 'notifyhost_'.Str::lower(Str::random(16)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $regularUser = User::query()->create([
            'username' => 'notifyuser_'.Str::lower(Str::random(16)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $now = now('UTC');
        DB::table('host_profiles')->insert([
            'user_id' => $host->id, 'host_status' => 'active', 'revenue_share_bps' => 7000,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        Queue::fake();

        $this->post('/admin/notifications', [
            'audience' => 'active_hosts', 'title' => 'Host update', 'body' => 'A message for hosts.',
        ])->assertRedirect();

        $queued = null;
        Queue::assertPushed(SendAdminNotification::class, function (SendAdminNotification $job) use (&$queued): bool {
            $queued = $job;

            return $job->audience === 'active_hosts';
        });
        $this->assertNotNull($queued);
        $queued->handle(app(NotificationService::class));

        $this->assertDatabaseHas('notifications', ['user_id' => $host->id, 'title' => 'Host update']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $regularUser->id, 'title' => 'Host update']);
    }

    private function createNotificationRecipient(string $countryCode): int
    {
        $user = User::query()->create([
            'username' => 'notify_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $now = now('UTC');
        DB::table('user_profiles')->insert([
            'user_id' => $user->id, 'display_name' => 'Notification recipient', 'bio' => '', 'avatar_url' => null,
            'cover_url' => null, 'gender' => null, 'birth_date' => null, 'country_code' => $countryCode, 'region' => null,
            'city' => null, 'profile_visibility' => 'public', 'created_at' => $now, 'updated_at' => $now,
        ]);

        return (int) $user->id;
    }

    private function unusedCountryCode(?string $except = null): string
    {
        for ($first = 65; $first <= 90; $first++) {
            for ($second = 65; $second <= 90; $second++) {
                $countryCode = chr($first).chr($second);
                if ($countryCode !== $except && ! DB::table('user_profiles')->where('country_code', $countryCode)->exists()) {
                    return $countryCode;
                }
            }
        }

        $this->fail('Could not find an unused two-letter country code for the notification test.');
    }

    public function test_audit_log_csv_export_preserves_filters_is_audited_and_requires_permission(): void
    {
        $action = '=1+1-audit-fixture';
        DB::table('admin_activity_logs')->insert([
            'admin_user_id' => $this->admin->id, 'action' => $action, 'subject_type' => 'export_test', 'subject_id' => $this->userId,
            'ip_address' => null, 'user_agent' => 'audit export test', 'before_data' => null, 'after_data' => null, 'created_at' => now('UTC'),
        ]);
        $response = $this->get('/admin/audit-logs/export?q='.rawurlencode($action));
        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString("'=1+1-audit-fixture", $response->streamedContent());
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $this->admin->id, 'action' => 'admin_audit_logs.exported', 'subject_type' => 'admin_activity_log',
        ]);

        DB::table('admin_role_permissions')->where('admin_role_id', $this->roleId)->whereExists(static function ($query): void {
            $query->selectRaw('1')->from('admin_permissions')
                ->whereColumn('admin_permissions.id', 'admin_role_permissions.admin_permission_id')
                ->where('admin_permissions.slug', 'settings.manage');
        })->delete();
        $exportCount = DB::table('admin_activity_logs')->where('action', 'admin_audit_logs.exported')->count();
        $this->get('/admin/audit-logs/export')->assertForbidden();
        $this->assertSame($exportCount, DB::table('admin_activity_logs')->where('action', 'admin_audit_logs.exported')->count());
    }

    public function test_super_admin_can_manage_roles_and_accounts_but_cannot_disable_self(): void
    {
        $superRoleId = DB::table('admin_roles')->where('slug', 'super_admin')->value('id');
        if ($superRoleId === null) {
            $superRoleId = DB::table('admin_roles')->insertGetId([
                'name' => 'Super Administrator', 'slug' => 'super_admin', 'description' => 'Protected integration role',
                'is_system' => true, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
        }
        DB::table('admin_user_roles')->insertOrIgnore([
            'admin_user_id' => $this->admin->id, 'admin_role_id' => $superRoleId, 'assigned_by' => null, 'created_at' => now('UTC'),
        ]);

        $roleSlug = 'mysql-created-'.Str::lower(Str::random(10));
        $this->post('/admin/access-control/roles', [
            'name' => 'Created integration role', 'slug' => $roleSlug, 'description' => 'Created by MySQL feature test',
        ])->assertRedirect();
        $createdRole = DB::table('admin_roles')->where('slug', $roleSlug)->first();
        $this->assertNotNull($createdRole);

        $this->post('/admin/access-control/admins', [
            'name' => 'Managed Admin', 'email' => 'managed_'.Str::lower(Str::random(14)).'@example.test',
            'password' => 'a-long-managed-password-2026', 'role_ids' => [$this->roleId],
        ])->assertRedirect();
        $managedAdmin = DB::table('admin_users')->where('name', 'Managed Admin')->orderByDesc('id')->first();
        $this->assertNotNull($managedAdmin);
        $this->assertNotSame('a-long-managed-password-2026', $managedAdmin->password_hash);
        $this->assertDatabaseHas('admin_user_roles', [
            'admin_user_id' => $managedAdmin->id, 'admin_role_id' => $this->roleId, 'assigned_by' => $this->admin->id,
        ]);

        $this->patch('/admin/access-control/admins/'.$managedAdmin->id.'/status', [
            'status' => 'disabled', 'reason' => 'Access removed after role handover.',
        ])->assertRedirect();
        $this->assertDatabaseHas('admin_users', ['id' => $managedAdmin->id, 'status' => 'disabled']);
        $this->patch('/admin/access-control/admins/'.$this->admin->id.'/status', [
            'status' => 'disabled', 'reason' => 'Self-disable must be rejected.',
        ])->assertStatus(409);

        $this->delete('/admin/access-control/roles/'.$createdRole->id)->assertRedirect();
        $this->assertDatabaseMissing('admin_roles', ['id' => $createdRole->id]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'admin_users.created', 'subject_type' => 'admin_user', 'subject_id' => $managedAdmin->id]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'admin_users.status_changed', 'subject_id' => $managedAdmin->id]);
    }
}
