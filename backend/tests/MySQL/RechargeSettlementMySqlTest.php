<?php

namespace Tests\MySQL;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RechargeSettlementMySqlTest extends TestCase
{
    private User $user;

    private int $walletId;

    private int $packageId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'This suite must use a disposable MySQL database.');
        config([
            'payment.gateway' => 'sandbox',
            'payment.webhook_secret' => 'mysql-settlement-test-secret',
            'payment.sandbox_settlement_enabled' => true,
        ]);

        $now = now('UTC');
        $this->user = User::query()->create([
            'username' => 'rch_'.Str::lower(Str::random(20)),
            'password_hash' => 'mysql-integration-only',
            'account_status' => 'active',
        ]);
        $this->walletId = (int) DB::table('wallets')->insertGetId([
            'user_id' => $this->user->id, 'account_code' => null, 'wallet_type' => 'coins', 'unit_code' => 'COIN',
            'available_balance' => 0, 'held_balance' => 0, 'version' => 0, 'status' => 'active',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->packageId = (int) DB::table('coin_packages')->insertGetId([
            'code' => 'mysqlpkg_'.Str::lower(Str::random(16)), 'display_name' => 'MySQL recharge test',
            'coin_amount' => 500, 'bonus_coin_amount' => 25, 'price_amount' => '4.99', 'currency_code' => 'USD',
            'sort_order' => 0, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        Sanctum::actingAs($this->user);
    }

    public function test_signed_sandbox_payment_credits_once_and_records_payment_and_ledger(): void
    {
        $order = $this->postJson('/api/v1/payments/orders', [
            'coin_package_id' => $this->packageId,
            'idempotency_key' => 'mysql-recharge-'.Str::lower(Str::random(20)),
        ])->assertCreated()->json('data');

        $payload = [
            'order_id' => $order['order_id'], 'event' => 'payment.succeeded',
            'provider_transaction_id' => 'sandbox-tx-'.Str::lower(Str::random(20)),
            'amount' => '4.99', 'currency_code' => 'USD',
        ];
        $first = $this->postSignedWebhook($payload)->assertOk()->assertJsonPath('data.status', 'fulfilled')
            ->assertJsonPath('data.duplicate', false);
        $transactionId = $first->json('data.wallet_transaction_id');

        $this->assertSame(525, (int) DB::table('wallets')->where('id', $this->walletId)->value('available_balance'));
        $this->assertSame('fulfilled', DB::table('recharge_orders')->where('public_order_id', $order['order_id'])->value('status'));
        $this->assertDatabaseHas('payment_transactions', [
            'recharge_order_id' => DB::table('recharge_orders')->where('public_order_id', $order['order_id'])->value('id'),
            'provider_transaction_id' => $payload['provider_transaction_id'], 'amount' => '4.99', 'currency_code' => 'USD', 'status' => 'captured',
        ]);
        $this->assertDatabaseHas('wallet_ledger_entries', [
            'wallet_transaction_id' => $transactionId, 'wallet_id' => $this->walletId,
            'available_delta' => 525, 'entry_type' => 'external_issuance',
        ]);

        $this->postSignedWebhook($payload)->assertOk()->assertJsonPath('data.duplicate', true);
        $this->assertSame(525, (int) DB::table('wallets')->where('id', $this->walletId)->value('available_balance'));
        $this->assertSame(1, DB::table('wallet_transactions')->where('idempotency_key', 'sandbox:'.hash('sha256', $payload['provider_transaction_id']))->count());
        $this->assertSame(1, DB::table('wallet_ledger_entries')->where('wallet_transaction_id', $transactionId)->count());
    }

    public function test_signed_sandbox_settlement_rejects_amount_mismatch_without_any_ledger_write(): void
    {
        $order = $this->postJson('/api/v1/payments/orders', [
            'coin_package_id' => $this->packageId,
            'idempotency_key' => 'mysql-recharge-bad-'.Str::lower(Str::random(18)),
        ])->assertCreated()->json('data');
        $payload = [
            'order_id' => $order['order_id'], 'event' => 'payment.succeeded',
            'provider_transaction_id' => 'sandbox-tx-'.Str::lower(Str::random(20)),
            'amount' => '5.00', 'currency_code' => 'USD',
        ];

        $this->postSignedWebhook($payload)->assertStatus(422);
        $this->assertSame(0, (int) DB::table('wallets')->where('id', $this->walletId)->value('available_balance'));
        $this->assertSame('pending', DB::table('recharge_orders')->where('public_order_id', $order['order_id'])->value('status'));
        $this->assertSame(0, DB::table('payment_transactions')->where('provider_transaction_id', $payload['provider_transaction_id'])->count());
        $this->assertSame(0, DB::table('wallet_ledger_entries')->where('wallet_id', $this->walletId)->count());
    }

    private function postSignedWebhook(array $payload): TestResponse
    {
        $content = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->call('POST', '/api/v1/payments/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SANDBOX_SIGNATURE' => hash_hmac('sha256', $content, 'mysql-settlement-test-secret'),
        ], $content);
    }
}
