<?php

namespace Tests\MySQL;

use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class FinancialAdjustmentMySqlTest extends TestCase
{
    private AdminUser $admin;

    private int $walletId;

    private string $treasuryCode;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'This suite must use a disposable MySQL database.');
        $this->treasuryCode = 'mysql:adjust:'.Str::lower(Str::random(16));
        config(['wallet.platform_treasury_account_code' => $this->treasuryCode]);
        $now = now('UTC');
        $user = User::query()->create([
            'username' => 'adj_'.Str::lower(Str::random(20)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $this->walletId = (int) DB::table('wallets')->insertGetId([
            'user_id' => $user->id, 'account_code' => null, 'wallet_type' => 'coins', 'unit_code' => 'COIN',
            'available_balance' => 100, 'held_balance' => 0, 'version' => 0, 'status' => 'active',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('wallets')->insert([
            'user_id' => null, 'account_code' => $this->treasuryCode, 'wallet_type' => 'platform_treasury', 'unit_code' => 'COIN',
            'available_balance' => 500, 'held_balance' => 0, 'version' => 0, 'status' => 'active',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $roleId = (int) DB::table('admin_roles')->insertGetId([
            'name' => 'Adjustment test', 'slug' => 'mysql-adjust-'.Str::lower(Str::random(10)),
            'is_system' => false, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $permissionId = (int) DB::table('admin_permissions')->where('slug', 'finance.adjustments.create')->value('id');
        if (! $permissionId) {
            $permissionId = (int) DB::table('admin_permissions')->insertGetId([
                'name' => 'Create financial adjustments', 'slug' => 'finance.adjustments.create', 'created_at' => $now,
            ]);
        }
        $this->admin = AdminUser::query()->create([
            'name' => 'Adjustment Test Admin', 'email' => 'adjust_'.Str::lower(Str::random(16)).'@example.test',
            'password_hash' => 'mysql-integration-only', 'status' => 'active',
        ]);
        DB::table('admin_user_roles')->insert([
            'admin_user_id' => $this->admin->id, 'admin_role_id' => $roleId, 'assigned_by' => null, 'created_at' => $now,
        ]);
        DB::table('admin_role_permissions')->insert([
            'admin_role_id' => $roleId, 'admin_permission_id' => $permissionId, 'created_at' => $now,
        ]);
        $this->actingAs($this->admin, 'admin');
    }

    public function test_admin_adjustment_is_balanced_audited_idempotent_and_permission_guarded(): void
    {
        $payload = [
            'wallet_id' => $this->walletId, 'amount' => 30, 'direction' => 'debit', 'adjustment_type' => 'correction',
            'reason' => 'Reverse a verified duplicate credit.', 'case_reference' => 'CASE-ADJ-1',
            'idempotency_key' => 'mysql-adjust-'.Str::lower(Str::random(18)),
        ];
        $this->post('/admin/finance/adjustments', $payload)->assertRedirect();
        $treasuryId = (int) DB::table('wallets')->where('account_code', $this->treasuryCode)->value('id');
        $this->assertSame(70, (int) DB::table('wallets')->where('id', $this->walletId)->value('available_balance'));
        $this->assertSame(530, (int) DB::table('wallets')->where('id', $treasuryId)->value('available_balance'));
        $transactionId = (int) DB::table('wallet_transactions')->where('idempotency_scope', 'admin:'.$this->admin->id)
            ->where('idempotency_key', $payload['idempotency_key'])->value('id');
        $this->assertSame(0, (int) DB::table('wallet_ledger_entries')->where('wallet_transaction_id', $transactionId)->sum('available_delta'));
        $this->assertSame(2, DB::table('wallet_ledger_entries')->where('wallet_transaction_id', $transactionId)->count());
        $this->assertDatabaseHas('financial_adjustments', [
            'wallet_id' => $this->walletId, 'wallet_transaction_id' => $transactionId,
            'admin_user_id' => $this->admin->id, 'amount' => 30, 'direction' => 'debit', 'case_reference' => 'CASE-ADJ-1',
        ]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $this->admin->id, 'action' => 'financial_adjustments.created',
            'subject_type' => 'financial_adjustment',
        ]);

        $this->post('/admin/finance/adjustments', $payload)->assertRedirect();
        $this->assertSame(70, (int) DB::table('wallets')->where('id', $this->walletId)->value('available_balance'));
        $this->assertSame(1, DB::table('financial_adjustments')->where('wallet_transaction_id', $transactionId)->count());
        $systemAdminRoleId = (int) DB::table('admin_roles')->where('slug', 'super_admin')->value('id');
        $systemAdminPermissionCount = DB::table('admin_role_permissions')->where('admin_role_id', $systemAdminRoleId)->count();
        $this->assertGreaterThan(0, $systemAdminPermissionCount, 'The disposable MySQL database must be seeded with baseline admin permissions.');
        DB::table('admin_role_permissions')->where('admin_role_id', $this->admin->roles()->first()->id)->delete();
        $this->post('/admin/finance/adjustments', $payload)->assertForbidden();
        $this->assertSame(70, (int) DB::table('wallets')->where('id', $this->walletId)->value('available_balance'));
        $this->assertSame($systemAdminPermissionCount, DB::table('admin_role_permissions')->where('admin_role_id', $systemAdminRoleId)->count());
    }

    public function test_adjustment_credit_cannot_create_coin_supply_when_treasury_is_insufficient(): void
    {
        $this->post('/admin/finance/adjustments', [
            'wallet_id' => $this->walletId, 'amount' => 501, 'direction' => 'credit', 'adjustment_type' => 'support_case',
            'reason' => 'Verified customer support correction.', 'idempotency_key' => 'mysql-adjust-low-'.Str::lower(Str::random(16)),
        ])->assertStatus(409);
        $this->assertSame(100, (int) DB::table('wallets')->where('id', $this->walletId)->value('available_balance'));
        $this->assertSame(500, (int) DB::table('wallets')->where('account_code', $this->treasuryCode)->value('available_balance'));
        $this->assertSame(0, DB::table('financial_adjustments')->where('wallet_id', $this->walletId)->count());
    }
}
