<?php

namespace App\Services;

use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\InsufficientFundsException;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class WalletService
{
    /**
     * Credit coins whose value was settled outside the coin ledger (for example,
     * a verified payment). This is a one-sided issuance entry because fiat is
     * not a COIN wallet and cannot be balanced in the same unit.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function creditExternalIssuance(User $actor, int $walletId, int $amount, string $idempotencyKey, string $operationType, array $metadata = []): WalletTransaction
    {
        if ($amount < 1 || $idempotencyKey === '' || strlen($idempotencyKey) > 128) {
            throw new InvalidArgumentException('An external coin issuance requires a positive amount and an idempotency key.');
        }

        $scope = 'external:'.$operationType;
        $requestHash = hash('sha256', json_encode([
            'wallet_id' => $walletId,
            'amount' => $amount,
            'operation_type' => $operationType,
            'metadata' => $metadata,
        ], JSON_THROW_ON_ERROR), true);

        try {
            return DB::transaction(function () use ($actor, $walletId, $amount, $idempotencyKey, $operationType, $metadata, $scope, $requestHash): WalletTransaction {
                $existing = WalletTransaction::query()->where('idempotency_scope', $scope)
                    ->where('idempotency_key', $idempotencyKey)->first();

                if ($existing !== null) {
                    return $this->assertSameRequest($existing, $requestHash);
                }

                $wallet = DB::table('wallets')->where('id', $walletId)->lockForUpdate()->first();
                if ($wallet === null || (int) $wallet->user_id !== (int) $actor->getKey() || $wallet->wallet_type !== 'coins' || $wallet->unit_code !== 'COIN' || $wallet->status !== 'active') {
                    throw new RuntimeException('The target coin wallet is unavailable.');
                }
                if ((int) $wallet->available_balance > PHP_INT_MAX - $amount) {
                    throw new InvalidArgumentException('The issued coin amount exceeds the supported balance.');
                }

                $now = now('UTC');
                $transactionId = DB::table('wallet_transactions')->insertGetId([
                    'actor_user_id' => $actor->getKey(), 'actor_admin_user_id' => null,
                    'idempotency_scope' => $scope, 'idempotency_key' => $idempotencyKey,
                    'operation_type' => $operationType, 'unit_code' => $wallet->unit_code,
                    'status' => 'posted', 'reference_type' => $metadata['reference_type'] ?? null,
                    'reference_id' => $metadata['reference_id'] ?? null, 'request_hash' => $requestHash,
                    'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'created_at' => $now, 'posted_at' => $now,
                ]);
                $availableAfter = (int) $wallet->available_balance + $amount;
                DB::table('wallets')->where('id', $walletId)->update([
                    'available_balance' => $availableAfter, 'version' => DB::raw('version + 1'), 'updated_at' => $now,
                ]);
                DB::table('wallet_ledger_entries')->insert([
                    'wallet_transaction_id' => $transactionId, 'wallet_id' => $walletId, 'unit_code' => $wallet->unit_code,
                    'line_number' => 1, 'available_delta' => $amount, 'held_delta' => 0,
                    'available_balance_after' => $availableAfter, 'held_balance_after' => $wallet->held_balance,
                    'entry_type' => 'external_issuance', 'created_at' => $now,
                ]);

                return WalletTransaction::query()->findOrFail($transactionId);
            }, 3);
        } catch (QueryException $exception) {
            $existing = WalletTransaction::query()->where('idempotency_scope', $scope)
                ->where('idempotency_key', $idempotencyKey)->first();
            if ($existing === null) {
                throw $exception;
            }

            return $this->assertSameRequest($existing, $requestHash);
        }
    }

    /**
     * @param  array<int, int>  $walletDeltas  Map of wallet ID to signed coin delta.
     * @param  array<string, mixed>  $metadata
     */
    public function postTransfer(User $actor, array $walletDeltas, string $idempotencyKey, string $operationType, array $metadata = []): WalletTransaction
    {
        if (count($walletDeltas) < 2 || array_sum($walletDeltas) !== 0) {
            throw new InvalidArgumentException('A wallet transfer must contain at least two balanced lines.');
        }

        foreach ($walletDeltas as $walletId => $delta) {
            if (! is_int($walletId) || ! is_int($delta) || $delta === 0) {
                throw new InvalidArgumentException('Wallet IDs and non-zero deltas must be integers.');
            }
        }

        ksort($walletDeltas);
        $scope = 'user:'.$actor->getKey();
        $requestHash = hash('sha256', json_encode([
            'wallet_deltas' => $walletDeltas,
            'operation_type' => $operationType,
            'metadata' => $metadata,
        ], JSON_THROW_ON_ERROR), true);

        try {
            return DB::transaction(function () use ($actor, $walletDeltas, $idempotencyKey, $operationType, $metadata, $scope, $requestHash): WalletTransaction {
                $existing = WalletTransaction::query()
                    ->where('idempotency_scope', $scope)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing !== null) {
                    return $this->assertSameRequest($existing, $requestHash);
                }

                $wallets = DB::table('wallets')
                    ->whereIn('id', array_keys($walletDeltas))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($wallets->count() !== count($walletDeltas)) {
                    throw new RuntimeException('A wallet in this transfer does not exist.');
                }

                $unitCodes = $wallets->pluck('unit_code')->unique();

                if ($unitCodes->count() !== 1) {
                    throw new RuntimeException('Wallet transfers cannot cross currency units.');
                }

                foreach ($walletDeltas as $walletId => $delta) {
                    $wallet = $wallets->get($walletId);
                    $newBalance = (int) $wallet->available_balance + $delta;

                    if ($wallet->status !== 'active' || $newBalance < 0 || $newBalance > PHP_INT_MAX) {
                        if ($newBalance < 0) {
                            throw new InsufficientFundsException('Insufficient wallet balance.');
                        }

                        throw new RuntimeException('A wallet cannot accept this transfer.');
                    }
                }

                $now = now('UTC');
                $transactionId = DB::table('wallet_transactions')->insertGetId([
                    'actor_user_id' => $actor->getKey(),
                    'actor_admin_user_id' => null,
                    'idempotency_scope' => $scope,
                    'idempotency_key' => $idempotencyKey,
                    'operation_type' => $operationType,
                    'unit_code' => $unitCodes->first(),
                    'status' => 'posted',
                    'reference_type' => $metadata['reference_type'] ?? null,
                    'reference_id' => $metadata['reference_id'] ?? null,
                    'request_hash' => $requestHash,
                    'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
                    'created_at' => $now,
                    'posted_at' => $now,
                ]);

                $lineNumber = 0;

                foreach ($walletDeltas as $walletId => $delta) {
                    $lineNumber++;
                    $wallet = $wallets->get($walletId);
                    $balanceAfter = (int) $wallet->available_balance + $delta;
                    DB::table('wallets')->where('id', $wallet->id)->update([
                        'available_balance' => $balanceAfter,
                        'version' => DB::raw('version + 1'),
                        'updated_at' => $now,
                    ]);
                    DB::table('wallet_ledger_entries')->insert([
                        'wallet_transaction_id' => $transactionId,
                        'wallet_id' => $wallet->id,
                        'unit_code' => $wallet->unit_code,
                        'line_number' => $lineNumber,
                        'available_delta' => $delta,
                        'held_delta' => 0,
                        'available_balance_after' => $balanceAfter,
                        'held_balance_after' => $wallet->held_balance,
                        'entry_type' => $delta < 0 ? 'debit' : 'credit',
                        'created_at' => $now,
                    ]);
                }

                return WalletTransaction::query()->findOrFail($transactionId);
            }, 3);
        } catch (QueryException $exception) {
            $existing = WalletTransaction::query()
                ->where('idempotency_scope', $scope)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing === null) {
                throw $exception;
            }

            return $this->assertSameRequest($existing, $requestHash);
        }
    }

    /**
     * Move coins from a wallet's available bucket to its held bucket.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function placeHold(User $actor, int $walletId, int $amount, string $idempotencyKey, string $operationType, array $metadata = []): WalletTransaction
    {
        if ($amount <= 0 || $idempotencyKey === '') {
            throw new InvalidArgumentException('A hold requires a positive amount and an idempotency key.');
        }

        $scope = 'user:'.$actor->getKey();
        $requestHash = hash('sha256', json_encode([
            'wallet_id' => $walletId,
            'amount' => $amount,
            'operation_type' => $operationType,
            'metadata' => $metadata,
        ], JSON_THROW_ON_ERROR), true);

        try {
            return DB::transaction(function () use ($actor, $walletId, $amount, $idempotencyKey, $operationType, $metadata, $scope, $requestHash): WalletTransaction {
                $existing = WalletTransaction::query()
                    ->where('idempotency_scope', $scope)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing !== null) {
                    return $this->assertSameRequest($existing, $requestHash);
                }

                $wallet = DB::table('wallets')->where('id', $walletId)->lockForUpdate()->first();
                abort_unless($wallet !== null && (int) $wallet->user_id === (int) $actor->getKey(), 404, 'The requested wallet is unavailable.');
                abort_unless($wallet->status === 'active' && $wallet->unit_code === 'COIN', 409, 'This wallet cannot be used for a withdrawal.');
                abort_if((int) $wallet->available_balance < $amount, 409, 'Insufficient available wallet balance.');
                abort_if((int) $wallet->held_balance > PHP_INT_MAX - $amount, 422, 'The requested hold is too large.');

                $now = now('UTC');
                $transactionId = DB::table('wallet_transactions')->insertGetId([
                    'actor_user_id' => $actor->getKey(),
                    'actor_admin_user_id' => null,
                    'idempotency_scope' => $scope,
                    'idempotency_key' => $idempotencyKey,
                    'operation_type' => $operationType,
                    'unit_code' => $wallet->unit_code,
                    'status' => 'posted',
                    'reference_type' => $metadata['reference_type'] ?? null,
                    'reference_id' => $metadata['reference_id'] ?? null,
                    'request_hash' => $requestHash,
                    'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
                    'created_at' => $now,
                    'posted_at' => $now,
                ]);
                $availableAfter = (int) $wallet->available_balance - $amount;
                $heldAfter = (int) $wallet->held_balance + $amount;

                DB::table('wallets')->where('id', $walletId)->update([
                    'available_balance' => $availableAfter,
                    'held_balance' => $heldAfter,
                    'version' => DB::raw('version + 1'),
                    'updated_at' => $now,
                ]);
                DB::table('wallet_ledger_entries')->insert([
                    'wallet_transaction_id' => $transactionId,
                    'wallet_id' => $walletId,
                    'unit_code' => $wallet->unit_code,
                    'line_number' => 1,
                    'available_delta' => -$amount,
                    'held_delta' => $amount,
                    'available_balance_after' => $availableAfter,
                    'held_balance_after' => $heldAfter,
                    'entry_type' => 'withdrawal_hold',
                    'created_at' => $now,
                ]);

                return WalletTransaction::query()->findOrFail($transactionId);
            }, 3);
        } catch (QueryException $exception) {
            $existing = WalletTransaction::query()
                ->where('idempotency_scope', $scope)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing === null) {
                throw $exception;
            }

            return $this->assertSameRequest($existing, $requestHash);
        }
    }

    private function assertSameRequest(WalletTransaction $transaction, string $requestHash): WalletTransaction
    {
        if (! is_string($transaction->request_hash) || ! hash_equals($transaction->request_hash, $requestHash)) {
            throw new IdempotencyConflictException('This idempotency key has already been used for a different request.');
        }

        return $transaction;
    }
}
