<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table): void {
            $table->string('placement', 32)->default('explore')->after('image_url');
            $table->index(
                ['placement', 'status', 'locale_code', 'starts_at', 'sort_order'],
                'ix_banners_placement_published',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('banners', function (Blueprint $table): void {
            $table->dropIndex('ix_banners_placement_published');
            $table->dropColumn('placement');
        });
    }
};
