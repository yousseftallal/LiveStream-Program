<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WithdrawalApiTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('username', 32)->unique();
            $table->string('email', 254)->nullable();
            $table->string('phone_e164', 20)->nullable();
            $table->string('password_hash');
            $table->string('account_status', 24)->default('active');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('host_profiles', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->primary();
            $table->string('host_status', 16);
            $table->unsignedBigInteger('payout_minimum_coins')->default(0);
        });
        Schema::create('wallets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('account_code', 64)->nullable();
            $table->string('wallet_type', 24);
            $table->string('unit_code', 12);
            $table->unsignedBigInteger('available_balance')->default(0);
            $table->unsignedBigInteger('held_balance')->default(0);
            $table->unsignedBigInteger('version')->default(0);
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });
        Schema::create('withdrawal_methods', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('method_type', 32);
            $table->string('provider', 64);
            $table->string('account_holder_name', 160);
            $table->binary('account_details_encrypted');
            $table->binary('details_fingerprint');
            $table->boolean('is_default')->default(false);
            $table->string('status', 16)->default('pending');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('wallet_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->unsignedBigInteger('actor_admin_user_id')->nullable();
            $table->string('idempotency_scope', 80);
            $table->string('idempotency_key', 128);
            $table->string('operation_type', 32);
            $table->string('unit_code', 12);
            $table->string('status', 16);
            $table->string('reference_type', 32)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->binary('request_hash')->nullable();
            $table->unsignedBigInteger('reversal_of_transaction_id')->nullable();
            $table->text('metadata')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->unique(['idempotency_scope', 'idempotency_key']);
        });
        Schema::create('wallet_ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('wallet_transaction_id');
            $table->unsignedBigInteger('wallet_id');
            $table->string('unit_code', 12);
            $table->unsignedSmallInteger('line_number');
            $table->bigInteger('available_delta');
            $table->bigInteger('held_delta')->default(0);
            $table->unsignedBigInteger('available_balance_after');
            $table->unsignedBigInteger('held_balance_after');
            $table->string('entry_type', 32);
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('withdrawal_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('wallet_id');
            $table->string('wallet_type', 24);
            $table->string('unit_code', 12);
            $table->unsignedBigInteger('withdrawal_method_id');
            $table->string('public_request_id', 26)->unique();
            $table->unsignedBigInteger('coin_amount');
            $table->decimal('fiat_amount', 14, 2);
            $table->string('currency_code', 3);
            $table->decimal('exchange_rate', 18, 8);
            $table->decimal('fee_amount', 14, 2)->default(0);
            $table->string('status', 20);
            $table->unsignedBigInteger('wallet_transaction_id')->unique();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->string('review_note', 1000)->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        $now = now('UTC');
        $userId = DB::table('users')->insertGetId([
            'username' => 'host_wallet', 'email' => 'host@example.test', 'password_hash' => 'not-used',
            'account_status' => 'active', 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null,
        ]);
        DB::table('host_profiles')->insert(['user_id' => $userId, 'host_status' => 'active', 'payout_minimum_coins' => 100]);
        DB::table('wallets')->insert([
            'id' => 10, 'user_id' => $userId, 'wallet_type' => 'host_earnings', 'unit_code' => 'COIN',
            'available_balance' => 5000, 'held_balance' => 0, 'version' => 0, 'status' => 'active',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('withdrawal_methods')->insert([
            'id' => 20, 'user_id' => $userId, 'method_type' => 'bank', 'provider' => 'Example Bank',
            'account_holder_name' => 'Host Wallet', 'account_details_encrypted' => 'encrypted', 'details_fingerprint' => str_repeat('x', 32),
            'is_default' => true, 'status' => 'verified', 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $this->user = User::query()->findOrFail($userId);
        Sanctum::actingAs($this->user);
        config(['wallet.withdrawal_fiat_per_coin' => '0.01', 'wallet.withdrawal_currency_code' => 'USD']);
    }

    protected function tearDown(): void
    {
        foreach (['withdrawal_requests', 'wallet_ledger_entries', 'wallet_transactions', 'withdrawal_methods', 'wallets', 'host_profiles', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_withdrawal_holds_funds_and_retries_are_idempotent(): void
    {
        $payload = ['withdrawal_method_id' => 20, 'coin_amount' => 2000, 'idempotency_key' => 'withdrawal-test-key-01'];

        $first = $this->postJson('/api/v1/withdrawals', $payload)
            ->assertCreated()
            ->assertJsonPath('data.coin_amount', 2000)
            ->assertJsonPath('data.fiat_amount', '20.00');

        $requestId = $first->json('data.id');
        $this->assertDatabaseHas('wallets', ['id' => 10, 'available_balance' => 3000, 'held_balance' => 2000]);
        $this->assertDatabaseHas('wallet_ledger_entries', ['wallet_id' => 10, 'available_delta' => -2000, 'held_delta' => 2000]);

        $retry = $this->postJson('/api/v1/withdrawals', $payload)->assertOk();
        $this->assertSame($requestId, $retry->json('data.id'));
        $this->assertDatabaseCount('withdrawal_requests', 1);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertDatabaseCount('wallet_ledger_entries', 1);
        $this->assertDatabaseHas('wallets', ['id' => 10, 'available_balance' => 3000, 'held_balance' => 2000]);
    }

    public function test_reusing_a_withdrawal_idempotency_key_for_a_different_amount_conflicts(): void
    {
        $key = 'withdrawal-test-key-02';
        $this->postJson('/api/v1/withdrawals', ['withdrawal_method_id' => 20, 'coin_amount' => 1000, 'idempotency_key' => $key])->assertCreated();

        $this->postJson('/api/v1/withdrawals', ['withdrawal_method_id' => 20, 'coin_amount' => 1200, 'idempotency_key' => $key])
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('wallets', ['id' => 10, 'available_balance' => 4000, 'held_balance' => 1000]);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }
}
