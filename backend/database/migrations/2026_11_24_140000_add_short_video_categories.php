<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('video_categories')) {
            Schema::create('video_categories', function (Blueprint $table): void {
                $table->id();
                $table->string('slug', 64)->unique('uq_video_categories_slug');
                $table->string('name', 100);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamp('created_at', 6)->useCurrent();
                $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();
            });
        }

        if (! Schema::hasColumn('social_posts', 'category_id')) {
            Schema::table('social_posts', function (Blueprint $table): void {
                $table->unsignedBigInteger('category_id')->nullable()->after('content_format');
                $table->index('category_id', 'ix_social_posts_video_category');
                $table->foreign('category_id', 'fk_social_posts_video_category')
                    ->references('id')->on('video_categories')->nullOnDelete();
            });
        }

        if (DB::connection()->getDriverName() === 'mysql' && ! $this->constraintExists('ck_video_categories_active')) {
            DB::statement('ALTER TABLE video_categories ADD CONSTRAINT ck_video_categories_active CHECK (is_active IN (0,1))');
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql' && $this->constraintExists('ck_video_categories_active')) {
            DB::statement('ALTER TABLE video_categories DROP CHECK ck_video_categories_active');
        }

        if (Schema::hasColumn('social_posts', 'category_id')) {
            Schema::table('social_posts', function (Blueprint $table): void {
                $table->dropForeign('fk_social_posts_video_category');
                $table->dropIndex('ix_social_posts_video_category');
                $table->dropColumn('category_id');
            });
        }

        Schema::dropIfExists('video_categories');
    }

    private function constraintExists(string $name): bool
    {
        return DB::table('information_schema.table_constraints')
            ->where('constraint_schema', DB::getDatabaseName())
            ->where('constraint_name', $name)
            ->exists();
    }
};
