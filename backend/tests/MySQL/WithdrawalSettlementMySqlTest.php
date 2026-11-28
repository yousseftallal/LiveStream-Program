<?php

namespace Tests\MySQL;

use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class WithdrawalSettlementMySqlTest extends TestCase
{
    private AdminUser $admin;

    private int $withdrawalId;

    private int $walletId;

    private int $hostId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'This suite must use a disposable MySQL database.');
        $now = now('UTC');
        $host = User::query()->create([
            'username' => 'wdh_'.Str::lower(Str::random(20)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $this->hostId = (int) $host->id;
        DB::table('host_profiles')->insert([
            'user_id' => $this->hostId, 'host_status' => 'active', 'revenue_share_bps' => 7000,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->walletId = (int) DB::table('wallets')->insertGetId([
            'user_id' => $this->hostId, 'account_code' => null, 'wallet_type' => 'host_earnings', 'unit_code' => 'COIN',
            'available_balance' => 700, 'held_balance' => 200, 'version' => 1, 'status' => 'active',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $methodId = (int) DB::table('withdrawal_methods')->insertGetId([
            'user_id' => $this->hostId, 'method_type' => 'bank', 'provider' => 'test-bank',
            'account_holder_name' => 'Integration Host', 'account_details_encrypted' => random_bytes(32),
            'details_fingerprint' => random_bytes(32), 'is_default' => true, 'status' => 'verified',
            'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $holdTransactionId = (int) DB::table('wallet_transactions')->insertGetId([
            'actor_user_id' => $this->hostId, 'actor_admin_user_id' => null,
            'idempotency_scope' => 'user:'.$this->hostId, 'idempotency_key' => 'mysql-withdrawal-hold-'.Str::lower(Str::random(16)),
            'operation_type' => 'withdrawal_hold', 'unit_code' => 'COIN', 'status' => 'posted',
            'reference_type' => 'withdrawal', 'reference_id' => null, 'request_hash' => hash('sha256', 'mysql-hold', true),
            'metadata' => json_encode(new \stdClass, JSON_THROW_ON_ERROR), 'created_at' => $now, 'posted_at' => $now,
        ]);
        DB::table('wallet_ledger_entries')->insert([
            'wallet_transaction_id' => $holdTransactionId, 'wallet_id' => $this->walletId, 'unit_code' => 'COIN',
            'line_number' => 1, 'available_delta' => -200, 'held_delta' => 200,
            'available_balance_after' => 700, 'held_balance_after' => 200,
            'entry_type' => 'withdrawal_hold', 'created_at' => $now,
        ]);
        $this->withdrawalId = (int) DB::table('withdrawal_requests')->insertGetId([
            'user_id' => $this->hostId, 'wallet_id' => $this->walletId, 'wallet_type' => 'host_earnings', 'unit_code' => 'COIN',
            'withdrawal_method_id' => $methodId, 'public_request_id' => (string) Str::ulid(), 'coin_amount' => 200,
            'fiat_amount' => '2.00', 'currency_code' => 'USD', 'exchange_rate' => '0.01000000', 'fee_amount' => '0.00',
            'status' => 'approved', 'wallet_transaction_id' => $holdTransactionId, 'reviewed_by' => null,
            'review_note' => 'Approved for payout', 'requested_at' => $now, 'reviewed_at' => $now,
            'paid_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $roleId = (int) DB::table('admin_roles')->insertGetId([
            'name' => 'Finance test', 'slug' => 'mysql-finance-'.Str::lower(Str::random(10)),
            'is_system' => false, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $permissionId = (int) DB::table('admin_permissions')->where('slug', 'finance.withdrawals.review')->value('id');
        if (! $permissionId) {
            $permissionId = (int) DB::table('admin_permissions')->insertGetId([
                'name' => 'Review withdrawals', 'slug' => 'finance.withdrawals.review', 'created_at' => $now,
            ]);
        }
        $this->admin = AdminUser::query()->create([
            'name' => 'Finance Test Admin', 'email' => 'finance_'.Str::lower(Str::random(16)).'@example.test',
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

    public function test_admin_settlement_clears_hold_records_host_withdrawal_and_audits_action(): void
    {
        $reference = 'bank-ref-'.Str::lower(Str::random(16));
        $this->post('/admin/withdrawals/'.$this->withdrawalId.'/settle', [
            'settlement_reference' => $reference, 'admin_note' => 'Provider confirmed payout in integration environment.',
        ])->assertRedirect();

        $this->assertSame('paid', DB::table('withdrawal_requests')->where('id', $this->withdrawalId)->value('status'));
        $this->assertSame(700, (int) DB::table('wallets')->where('id', $this->walletId)->value('available_balance'));
        $this->assertSame(0, (int) DB::table('wallets')->where('id', $this->walletId)->value('held_balance'));
        $this->assertDatabaseHas('host_withdrawals', [
            'withdrawal_request_id' => $this->withdrawalId, 'host_user_id' => $this->hostId,
            'earnings_coins' => 200, 'settlement_reference' => $reference,
        ]);
        $transaction = DB::table('wallet_transactions')->where('reference_type', 'withdrawal')
            ->where('reference_id', $this->withdrawalId)->where('operation_type', 'withdrawal_settlement')->first();
        $this->assertNotNull($transaction);
        $this->assertDatabaseHas('wallet_ledger_entries', [
            'wallet_transaction_id' => $transaction->id, 'wallet_id' => $this->walletId,
            'available_delta' => 0, 'held_delta' => -200, 'held_balance_after' => 0,
        ]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $this->admin->id, 'action' => 'withdrawals.settled', 'subject_id' => $this->withdrawalId,
        ]);
        $this->post('/admin/withdrawals/'.$this->withdrawalId.'/settle', [
            'settlement_reference' => $reference, 'admin_note' => 'Duplicate settlement must fail.',
        ])->assertStatus(409);
        $this->assertSame(1, DB::table('host_withdrawals')->where('withdrawal_request_id', $this->withdrawalId)->count());
    }

    public function test_finance_review_permission_is_required_for_settlement(): void
    {
        $systemAdminRoleId = (int) DB::table('admin_roles')->where('slug', 'super_admin')->value('id');
        $systemAdminPermissionCount = DB::table('admin_role_permissions')->where('admin_role_id', $systemAdminRoleId)->count();
        $this->assertGreaterThan(0, $systemAdminPermissionCount, 'The disposable MySQL database must be seeded with baseline admin permissions.');
        DB::table('admin_role_permissions')->where('admin_role_id', $this->admin->roles()->first()->id)->delete();

        $this->post('/admin/withdrawals/'.$this->withdrawalId.'/settle', [
            'settlement_reference' => 'bank-ref-unauthorized', 'admin_note' => 'Must not pass.',
        ])->assertForbidden();
        $this->assertSame('approved', DB::table('withdrawal_requests')->where('id', $this->withdrawalId)->value('status'));
        $this->assertSame(200, (int) DB::table('wallets')->where('id', $this->walletId)->value('held_balance'));
        $this->assertSame(0, DB::table('host_withdrawals')->where('withdrawal_request_id', $this->withdrawalId)->count());
        $this->assertSame($systemAdminPermissionCount, DB::table('admin_role_permissions')->where('admin_role_id', $systemAdminRoleId)->count());
    }
}
