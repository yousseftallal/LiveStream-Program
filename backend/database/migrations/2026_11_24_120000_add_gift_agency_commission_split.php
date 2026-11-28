<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('gift_transactions', 'agency_commission_coins')) {
            Schema::table('gift_transactions', function (Blueprint $table): void {
                $table->unsignedBigInteger('agency_commission_coins')->default(0)->after('host_earning_coins');
            });
        }

        if ($this->constraintExists('ck_gift_tx_split')) {
            DB::statement('ALTER TABLE gift_transactions DROP CHECK ck_gift_tx_split');
        }

        if (! $this->constraintExists('ck_gift_tx_split_v2')) {
            DB::statement('ALTER TABLE gift_transactions ADD CONSTRAINT ck_gift_tx_split_v2 CHECK (host_earning_coins + agency_commission_coins + platform_revenue_coins = total_price_coins)');
        }
    }

    public function down(): void
    {
        if ($this->constraintExists('ck_gift_tx_split_v2')) {
            DB::statement('ALTER TABLE gift_transactions DROP CHECK ck_gift_tx_split_v2');
        }

        if (Schema::hasColumn('gift_transactions', 'agency_commission_coins')) {
            Schema::table('gift_transactions', function (Blueprint $table): void {
                $table->dropColumn('agency_commission_coins');
            });
        }

        if (! $this->constraintExists('ck_gift_tx_split')) {
            DB::statement('ALTER TABLE gift_transactions ADD CONSTRAINT ck_gift_tx_split CHECK (host_earning_coins + platform_revenue_coins = total_price_coins)');
        }
    }

    private function constraintExists(string $name): bool
    {
        return DB::table('information_schema.table_constraints')
            ->where('constraint_schema', DB::getDatabaseName())
            ->where('table_name', 'gift_transactions')
            ->where('constraint_name', $name)
            ->exists();
    }
};
