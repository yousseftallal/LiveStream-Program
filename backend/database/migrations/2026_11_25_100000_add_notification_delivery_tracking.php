<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OWNERSHIP_TABLE = 'phase02_notification_delivery_ownership';

    public function up(): void
    {
        if (! Schema::hasTable(self::OWNERSHIP_TABLE)) {
            Schema::create(self::OWNERSHIP_TABLE, function (Blueprint $table): void {
                $table->string('table_name', 64)->primary();
            });
        }

        if (Schema::hasTable('notification_delivery_attempts')) {
            return;
        }

        DB::table(self::OWNERSHIP_TABLE)->insert(['table_name' => 'notification_delivery_attempts']);
        Schema::create('notification_delivery_attempts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('notification_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('device_id')->nullable();
            $table->string('status', 16)->default('queued');
            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->timestamp('queued_at', 6)->useCurrent();
            $table->timestamp('attempted_at', 6)->nullable();
            $table->timestamp('delivered_at', 6)->nullable();
            $table->string('last_error_code', 64)->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();
            $table->index(['status', 'queued_at'], 'ix_notification_deliveries_status_time');
            $table->index(['user_id', 'created_at'], 'ix_notification_deliveries_user_time');
            $table->foreign('notification_id', 'fk_notification_deliveries_notification')
                ->references('id')->on('notifications')->cascadeOnDelete();
            $table->foreign('user_id', 'fk_notification_deliveries_user')
                ->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('device_id', 'fk_notification_deliveries_device')
                ->references('id')->on('user_devices')->nullOnDelete();
        });

        if (DB::connection()->getDriverName() === 'mysql' && ! $this->constraintExists('ck_notification_delivery_status')) {
            DB::statement("ALTER TABLE notification_delivery_attempts ADD CONSTRAINT ck_notification_delivery_status CHECK (status IN ('queued','sent','failed','skipped'))");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::OWNERSHIP_TABLE)
            && DB::table(self::OWNERSHIP_TABLE)->where('table_name', 'notification_delivery_attempts')->exists()) {
            if (DB::connection()->getDriverName() === 'mysql' && $this->constraintExists('ck_notification_delivery_status')) {
                DB::statement('ALTER TABLE notification_delivery_attempts DROP CHECK ck_notification_delivery_status');
            }

            Schema::dropIfExists('notification_delivery_attempts');
            DB::table(self::OWNERSHIP_TABLE)->where('table_name', 'notification_delivery_attempts')->delete();
        }

        if (Schema::hasTable(self::OWNERSHIP_TABLE) && DB::table(self::OWNERSHIP_TABLE)->count() === 0) {
            Schema::drop(self::OWNERSHIP_TABLE);
        }
    }

    private function constraintExists(string $name): bool
    {
        return DB::table('information_schema.table_constraints')
            ->where('constraint_schema', DB::getDatabaseName())
            ->where('constraint_name', $name)
            ->exists();
    }
};
