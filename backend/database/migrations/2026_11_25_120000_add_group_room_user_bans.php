<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OWNERSHIP_TABLE = 'phase02_group_room_ban_ownership';

    public function up(): void
    {
        if (! Schema::hasTable(self::OWNERSHIP_TABLE)) {
            Schema::create(self::OWNERSHIP_TABLE, function (Blueprint $table): void {
                $table->string('table_name', 64)->primary();
            });
        }

        if (Schema::hasTable('group_room_user_bans')) {
            return;
        }

        DB::table(self::OWNERSHIP_TABLE)->insert(['table_name' => 'group_room_user_bans']);
        Schema::create('group_room_user_bans', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('room_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('admin_user_id')->nullable();
            $table->unsignedBigInteger('revoked_by_admin_id')->nullable();
            $table->string('reason', 1000);
            $table->timestamp('banned_until', 6)->nullable();
            $table->timestamp('revoked_at', 6)->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();
            $table->index(['room_id', 'user_id', 'revoked_at'], 'ix_group_room_user_bans_lookup');
            $table->index(['user_id', 'banned_until', 'revoked_at'], 'ix_group_room_user_bans_expiry');
            $table->foreign('room_id', 'fk_group_room_user_bans_room')->references('id')->on('group_rooms')->cascadeOnDelete();
            $table->foreign('user_id', 'fk_group_room_user_bans_user')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('admin_user_id', 'fk_group_room_user_bans_admin')->references('id')->on('admin_users')->nullOnDelete();
            $table->foreign('revoked_by_admin_id', 'fk_group_room_user_bans_revoker')->references('id')->on('admin_users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable(self::OWNERSHIP_TABLE)
            && DB::table(self::OWNERSHIP_TABLE)->where('table_name', 'group_room_user_bans')->exists()) {
            Schema::dropIfExists('group_room_user_bans');
            DB::table(self::OWNERSHIP_TABLE)->where('table_name', 'group_room_user_bans')->delete();
        }

        if (Schema::hasTable(self::OWNERSHIP_TABLE) && DB::table(self::OWNERSHIP_TABLE)->count() === 0) {
            Schema::drop(self::OWNERSHIP_TABLE);
        }
    }
};
