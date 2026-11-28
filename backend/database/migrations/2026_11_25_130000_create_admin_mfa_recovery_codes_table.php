<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OWNERSHIP_TABLE = 'phase02_admin_mfa_recovery_ownership';

    public function up(): void
    {
        if (! Schema::hasTable(self::OWNERSHIP_TABLE)) {
            Schema::create(self::OWNERSHIP_TABLE, function (Blueprint $table): void {
                $table->string('table_name', 64)->primary();
            });
        }

        if (Schema::hasTable('admin_mfa_recovery_codes')) {
            return;
        }

        DB::table(self::OWNERSHIP_TABLE)->insert(['table_name' => 'admin_mfa_recovery_codes']);
        Schema::create('admin_mfa_recovery_codes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_user_id');
            $table->char('code_hash', 64);
            $table->timestamp('used_at', 6)->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->unique(['admin_user_id', 'code_hash'], 'uq_admin_mfa_recovery_code');
            $table->index(['admin_user_id', 'used_at'], 'ix_admin_mfa_recovery_unused');
            $table->foreign('admin_user_id', 'fk_admin_mfa_recovery_admin')->references('id')->on('admin_users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable(self::OWNERSHIP_TABLE)
            && DB::table(self::OWNERSHIP_TABLE)->where('table_name', 'admin_mfa_recovery_codes')->exists()) {
            Schema::dropIfExists('admin_mfa_recovery_codes');
            DB::table(self::OWNERSHIP_TABLE)->where('table_name', 'admin_mfa_recovery_codes')->delete();
        }

        if (Schema::hasTable(self::OWNERSHIP_TABLE) && DB::table(self::OWNERSHIP_TABLE)->count() === 0) {
            Schema::drop(self::OWNERSHIP_TABLE);
        }
    }
};
