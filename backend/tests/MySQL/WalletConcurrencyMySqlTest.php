<?php

namespace Tests\MySQL;

use App\Exceptions\IdempotencyConflictException;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class WalletConcurrencyMySqlTest extends TestCase
{
    private User $actor;

    private int $senderWalletId;

    private int $recipientOneWalletId;

    private int $recipientTwoWalletId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'This suite must use a disposable MySQL database.');

        $now = now('UTC');
        $actorId = $this->createUser('mwa_'.Str::lower(Str::random(20)), $now);
        $recipientOneId = $this->createUser('mwr1_'.Str::lower(Str::random(20)), $now);
        $recipientTwoId = $this->createUser('mwr2_'.Str::lower(Str::random(20)), $now);
        $this->actor = User::query()->findOrFail($actorId);
        $this->senderWalletId = $this->createWallet($actorId, 'coins', 100, $now);
        $this->recipientOneWalletId = $this->createWallet($recipientOneId, 'host_earnings', 0, $now);
        $this->recipientTwoWalletId = $this->createWallet($recipientTwoId, 'host_earnings', 0, $now);
    }

    public function test_concurrent_transfers_cannot_overspend_the_same_wallet(): void
    {
        $key = 'concurrent-'.Str::lower(Str::random(20));
        $barrier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mysql-wallet-barrier-'.Str::lower(Str::random(20));
        $worker = base_path('tests/MySQL/Support/wallet_transfer_worker.php');
        $workers = [
            $this->startWorker($worker, $this->recipientOneWalletId, $key, $barrier),
            $this->startWorker($worker, $this->recipientTwoWalletId, $key.'-second', $barrier),
        ];

        usleep(250000);
        file_put_contents($barrier, 'go');

        try {
            $results = array_map(fn (array $workerProcess): array => $this->finishWorker($workerProcess), $workers);
        } finally {
            if (is_file($barrier)) {
                unlink($barrier);
            }
        }

        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['insufficient', 'posted'], $statuses, json_encode($results, JSON_THROW_ON_ERROR));
        $this->assertSame(20, (int) DB::table('wallets')->where('id', $this->senderWalletId)->value('available_balance'));
        $this->assertSame(80, (int) DB::table('wallets')->whereIn('id', [$this->recipientOneWalletId, $this->recipientTwoWalletId])->sum('available_balance'));

        $transactionIds = DB::table('wallet_transactions')
            ->where('idempotency_scope', 'user:'.$this->actor->id)
            ->whereIn('idempotency_key', [$key, $key.'-second'])
            ->pluck('id');
        $this->assertCount(1, $transactionIds);
        $this->assertSame(2, DB::table('wallet_ledger_entries')->where('wallet_transaction_id', $transactionIds->first())->count());
    }

    public function test_mysql_transfer_retry_is_idempotent_and_conflicting_payload_is_rejected(): void
    {
        $key = 'retry-'.Str::lower(Str::random(20));
        $deltas = [$this->senderWalletId => -25, $this->recipientOneWalletId => 25];
        $service = app(WalletService::class);
        $first = $service->postTransfer($this->actor, $deltas, $key, 'mysql_idempotency_probe');
        $retry = $service->postTransfer($this->actor, $deltas, $key, 'mysql_idempotency_probe');

        $this->assertSame($first->id, $retry->id);
        $this->assertSame(2, DB::table('wallet_ledger_entries')->where('wallet_transaction_id', $first->id)->count());
        $transactionCount = DB::table('wallet_transactions')->count();

        try {
            $service->postTransfer($this->actor, [$this->senderWalletId => -20, $this->recipientOneWalletId => 20], $key, 'mysql_idempotency_probe');
            $this->fail('A changed request payload must conflict with an existing idempotency key.');
        } catch (IdempotencyConflictException) {
            $this->assertSame($transactionCount, DB::table('wallet_transactions')->count());
        }
    }

    public function test_mysql_insufficient_balance_rolls_back_without_ledger_entries(): void
    {
        $key = 'insufficient-'.Str::lower(Str::random(20));

        try {
            app(WalletService::class)->postTransfer(
                $this->actor,
                [$this->senderWalletId => -101, $this->recipientOneWalletId => 101],
                $key,
                'mysql_insufficient_probe',
            );
            $this->fail('The transfer should fail when available funds are insufficient.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Insufficient wallet balance.', $exception->getMessage());
        } catch (Throwable $exception) {
            $this->fail('Unexpected exception: '.$exception::class.' '.$exception->getMessage());
        }

        $this->assertSame(100, (int) DB::table('wallets')->where('id', $this->senderWalletId)->value('available_balance'));
        $this->assertSame(0, DB::table('wallet_transactions')->where('idempotency_key', $key)->count());
        $this->assertSame(0, DB::table('wallet_ledger_entries')->where('entry_type', 'debit')->where('wallet_id', $this->senderWalletId)->count());
    }

    private function createUser(string $username, mixed $now): int
    {
        return (int) DB::table('users')->insertGetId([
            'username' => $username,
            'password_hash' => 'mysql-integration-only',
            'account_status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);
    }

    private function createWallet(int $userId, string $type, int $balance, mixed $now): int
    {
        return (int) DB::table('wallets')->insertGetId([
            'user_id' => $userId,
            'account_code' => null,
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

    /** @return array{process: resource, pipes: array<int, resource>} */
    private function startWorker(string $script, int $recipientWalletId, string $key, string $barrier): array
    {
        $command = [
            PHP_BINARY,
            $script,
            (string) $this->actor->id,
            (string) $this->senderWalletId,
            (string) $recipientWalletId,
            $key,
            $barrier,
        ];
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($command, $descriptors, $pipes, base_path());

        if (! is_resource($process)) {
            $this->fail('Unable to start a MySQL concurrency worker.');
        }

        fclose($pipes[0]);

        return ['process' => $process, 'pipes' => $pipes];
    }

    /** @param array{process: resource, pipes: array<int, resource>} $worker */
    private function finishWorker(array $worker): array
    {
        $stdout = stream_get_contents($worker['pipes'][1]);
        $stderr = stream_get_contents($worker['pipes'][2]);
        fclose($worker['pipes'][1]);
        fclose($worker['pipes'][2]);
        $exitCode = proc_close($worker['process']);

        $this->assertSame(0, $exitCode, (string) $stderr);
        $result = json_decode((string) $stdout, true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($result);

        return $result;
    }
}
