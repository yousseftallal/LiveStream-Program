<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('post_media', 'processing_status')) {
            Schema::table('post_media', function (Blueprint $table): void {
                $table->string('processing_status', 16)->default('processed')->after('media_type');
                $table->index(['media_type', 'processing_status'], 'ix_post_media_processing');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            $checks = DB::select('SELECT CONSTRAINT_NAME FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = ?', ['ck_post_media_processing']);
            if ($checks === []) {
                DB::statement("ALTER TABLE post_media ADD CONSTRAINT ck_post_media_processing CHECK (processing_status IN ('queued','processed','failed','unavailable'))");
            }
        }

        if (! Schema::hasTable('post_views')) {
            Schema::create('post_views', function (Blueprint $table): void {
                $table->unsignedBigInteger('post_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamp('viewed_at', 6)->useCurrent();
                $table->primary(['post_id', 'user_id']);
                $table->index(['user_id', 'viewed_at'], 'ix_post_views_user_time');
                $table->foreign('post_id', 'fk_post_views_post')->references('id')->on('social_posts')->cascadeOnDelete();
                $table->foreign('user_id', 'fk_post_views_user')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('post_views');

        if (DB::connection()->getDriverName() === 'mysql') {
            $checks = DB::select('SELECT CONSTRAINT_NAME FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = ?', ['ck_post_media_processing']);
            if ($checks !== []) {
                DB::statement('ALTER TABLE post_media DROP CHECK ck_post_media_processing');
            }
        }

        if (Schema::hasColumn('post_media', 'processing_status')) {
            Schema::table('post_media', function (Blueprint $table): void {
                $table->dropIndex('ix_post_media_processing');
                $table->dropColumn('processing_status');
            });
        }
    }
};
