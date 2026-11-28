<?php

namespace Tests\MySQL;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GiftSettlementMySqlTest extends TestCase
{
    private User $sender;

    private User $recipient;

    private int $senderWalletId;

    private int $recipientWalletId;

    private int $treasuryWalletId;

    private int $giftId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'This suite must use a disposable MySQL database.');
        $treasuryCode = 'mysql:platform:'.Str::lower(Str::random(16));
        config(['wallet.platform_treasury_account_code' => $treasuryCode]);

        $now = now('UTC');
        $this->sender = User::query()->create([
            'username' => 'gfs_'.Str::lower(Str::random(20)),
            'password_hash' => 'mysql-integration-only',
            'account_status' => 'active',
        ]);
        $this->recipient = User::query()->create([
            'username' => 'gfr_'.Str::lower(Str::random(20)),
            'password_hash' => 'mysql-integration-only',
            'account_status' => 'active',
        ]);
        DB::table('host_profiles')->insert([
            'user_id' => $this->recipient->id,
            'host_status' => 'active',
            'revenue_share_bps' => 7000,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->senderWalletId = $this->createWallet((int) $this->sender->id, null, 'coins', 250, $now);
        $this->recipientWalletId = $this->createWallet((int) $this->recipient->id, null, 'host_earnings', 0, $now);
        $this->treasuryWalletId = $this->createWallet(null, $treasuryCode, 'platform_treasury', 0, $now);
        $this->giftId = (int) DB::table('gifts')->insertGetId([
            'category_id' => null,
            'animation_id' => null,
            'code' => 'mysqlgift_'.Str::lower(Str::random(18)),
            'name' => 'MySQL Integration Gift',
            'icon_url' => 'https://example.test/gift.png',
            'price_coins' => 50,
            'is_active' => true,
            'sort_order' => 0,
            'available_from' => null,
            'available_until' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('notification_preferences')->insert([
            'user_id' => $this->recipient->id,
            'push_enabled' => false,
            'email_enabled' => false,
            'in_app_enabled' => true,
            'quiet_hours' => null,
            'category_preferences' => json_encode(new \stdClass, JSON_THROW_ON_ERROR),
            'updated_at' => $now,
        ]);

        Sanctum::actingAs($this->sender);
    }

    public function test_gift_debits_sender_credits_host_and_treasury_and_retries_once(): void
    {
        $payload = [
            'gift_id' => $this->giftId,
            'receiver_user_id' => $this->recipient->id,
            'quantity' => 2,
            'idempotency_key' => 'mysql-gift-'.Str::lower(Str::random(20)),
        ];

        $first = $this->postJson('/api/v1/gifts/send', $payload)
            ->assertCreated()
            ->assertJsonPath('data.total_coin_cost', 100)
            ->assertJsonPath('data.host_earning_coins', 70)
            ->assertJsonPath('data.agency_commission_coins', 0)
            ->assertJsonPath('data.platform_revenue_coins', 30);
        $giftTransactionId = $first->json('data.gift_transaction_id');

        $this->assertSame(150, (int) DB::table('wallets')->where('id', $this->senderWalletId)->value('available_balance'));
        $this->assertSame(70, (int) DB::table('wallets')->where('id', $this->recipientWalletId)->value('available_balance'));
        $this->assertSame(30, (int) DB::table('wallets')->where('id', $this->treasuryWalletId)->value('available_balance'));
        $this->assertSame(3, DB::table('wallet_ledger_entries')->where('wallet_transaction_id', $first->json('data.wallet_transaction_id'))->count());

        $retry = $this->postJson('/api/v1/gifts/send', $payload)->assertCreated();
        $this->assertSame($giftTransactionId, $retry->json('data.gift_transaction_id'));
        $this->assertSame(1, DB::table('gift_transactions')->where('wallet_transaction_id', $first->json('data.wallet_transaction_id'))->count());
        $this->assertSame(1, DB::table('gift_events')->where('gift_transaction_id', $giftTransactionId)->count());
        $this->assertSame(1, DB::table('host_earnings')->where('wallet_transaction_id', $first->json('data.wallet_transaction_id'))->count());
        $this->assertSame(0, DB::table('agency_commissions')->where('wallet_transaction_id', $first->json('data.wallet_transaction_id'))->count());
        $this->assertSame(1, DB::table('notifications')->where('user_id', $this->recipient->id)->where('notification_type', 'gift_received')->count());
        $this->assertSame(150, (int) DB::table('wallets')->where('id', $this->senderWalletId)->value('available_balance'));
    }

    public function test_active_agency_commission_is_split_from_host_pool_and_recorded(): void
    {
        config(['wallet.agency_commission_bps' => 5000]);
        $now = now('UTC');
        DB::table('system_settings')->updateOrInsert(['setting_key' => 'wallet.agency_commission_bps'], [
            'setting_value' => json_encode(1000, JSON_THROW_ON_ERROR),
            'description' => 'MySQL integration commission override.', 'is_secret' => false, 'updated_by' => null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $owner = User::query()->create([
            'username' => 'gfo_'.Str::lower(Str::random(20)),
            'password_hash' => 'mysql-integration-only',
            'account_status' => 'active',
        ]);
        $agencyId = (int) DB::table('agencies')->insertGetId([
            'name' => 'MySQL Commission Agency',
            'code' => 'mysqlagency_'.Str::lower(Str::random(16)),
            'owner_user_id' => $owner->id,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);
        DB::table('agency_members')->insert([
            'agency_id' => $agencyId,
            'user_id' => $this->recipient->id,
            'member_role' => 'host',
            'status' => 'active',
            'joined_at' => $now,
            'left_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('host_profiles')->where('user_id', $this->recipient->id)->update(['agency_id' => $agencyId]);
        $agencyWalletId = $this->createWallet(null, 'agency:'.$agencyId, 'agency_earnings', 0, $now);

        $response = $this->postJson('/api/v1/gifts/send', [
            'gift_id' => $this->giftId,
            'receiver_user_id' => $this->recipient->id,
            'quantity' => 2,
            'idempotency_key' => 'mysql-agency-gift-'.Str::lower(Str::random(18)),
        ])->assertCreated()
            ->assertJsonPath('data.total_coin_cost', 100)
            ->assertJsonPath('data.host_earning_coins', 63)
            ->assertJsonPath('data.agency_commission_coins', 7)
            ->assertJsonPath('data.platform_revenue_coins', 30);

        $walletTransactionId = $response->json('data.wallet_transaction_id');
        $this->assertSame(63, (int) DB::table('wallets')->where('id', $this->recipientWalletId)->value('available_balance'));
        $this->assertSame(7, (int) DB::table('wallets')->where('id', $agencyWalletId)->value('available_balance'));
        $this->assertSame(30, (int) DB::table('wallets')->where('id', $this->treasuryWalletId)->value('available_balance'));
        $this->assertDatabaseHas('host_earnings', [
            'wallet_transaction_id' => $walletTransactionId,
            'agency_id' => $agencyId,
            'gross_coins' => 100,
            'host_coins' => 63,
            'agency_coins' => 7,
            'platform_coins' => 30,
        ]);
        $this->assertDatabaseHas('agency_commissions', [
            'agency_id' => $agencyId,
            'wallet_transaction_id' => $walletTransactionId,
            'commission_bps' => 1000,
            'amount_coins' => 7,
        ]);
    }

    public function test_gift_insufficient_funds_returns_conflict_and_creates_no_financial_rows(): void
    {
        DB::table('wallets')->where('id', $this->senderWalletId)->update(['available_balance' => 99]);
        $key = 'mysql-gift-low-'.Str::lower(Str::random(18));

        $this->postJson('/api/v1/gifts/send', [
            'gift_id' => $this->giftId,
            'receiver_user_id' => $this->recipient->id,
            'quantity' => 2,
            'idempotency_key' => $key,
        ])->assertStatus(409)->assertJsonPath('success', false)->assertJsonPath('message', 'Insufficient wallet balance.');

        $this->assertSame(99, (int) DB::table('wallets')->where('id', $this->senderWalletId)->value('available_balance'));
        $this->assertSame(0, DB::table('wallet_transactions')->where('idempotency_key', $key)->count());
        $this->assertSame(0, DB::table('gift_transactions')->where('sender_user_id', $this->sender->id)->where('gift_id', $this->giftId)->count());
        $this->assertSame(0, DB::table('wallet_ledger_entries')->where('wallet_id', $this->senderWalletId)->count());
    }

    private function createWallet(?int $userId, ?string $accountCode, string $type, int $balance, mixed $now): int
    {
        return (int) DB::table('wallets')->insertGetId([
            'user_id' => $userId,
            'account_code' => $accountCode,
            'wallet_type' => $type,
            'unit_code' => 'COIN',
            'available_balance' => $balance,
            'held_balance' => 0,
            'version' => 0,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
