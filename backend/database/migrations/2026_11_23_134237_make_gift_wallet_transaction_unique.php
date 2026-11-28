<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'uq_gift_tx_wallet_tx';

    public function up(): void
    {
        $duplicates = DB::table('gift_transactions')
            ->select('wallet_transaction_id')
            ->groupBy('wallet_transaction_id')
            ->havingRaw('COUNT(*) > 1')
            ->limit(1)
            ->value('wallet_transaction_id');

        if ($duplicates !== null) {
            throw new RuntimeException('Cannot enforce one gift transaction per wallet transaction; duplicate wallet transaction '.$duplicates.' exists.');
        }

        Schema::table('gift_transactions', function (Blueprint $table): void {
            $table->dropIndex('ix_gift_transactions_wallet_tx');
            $table->unique('wallet_transaction_id', self::INDEX);
        });
    }

    public function down(): void
    {
        Schema::table('gift_transactions', function (Blueprint $table): void {
            $table->dropUnique(self::INDEX);
            $table->index('wallet_transaction_id', 'ix_gift_transactions_wallet_tx');
        });
    }
};
