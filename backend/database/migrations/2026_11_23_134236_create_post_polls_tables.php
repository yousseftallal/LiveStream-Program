<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('post_polls', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('post_id')->unique();
            $table->string('question', 240);
            $table->boolean('allows_multiple')->default(false);
            $table->string('status', 16)->default('open');
            $table->timestamp('closes_at', 6)->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent()->useCurrentOnUpdate();
            $table->foreign('post_id', 'fk_post_polls_post')->references('id')->on('social_posts')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE post_polls ADD CONSTRAINT ck_post_polls_status CHECK (status IN ('open','closed','removed'))");

        Schema::create('post_poll_options', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('poll_id');
            $table->string('option_text', 120);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamp('created_at', 6)->useCurrent();
            $table->unique(['id', 'poll_id'], 'uq_poll_options_id_poll');
            $table->index(['poll_id', 'sort_order'], 'ix_poll_options_sort');
            $table->foreign('poll_id', 'fk_poll_options_poll')->references('id')->on('post_polls')->cascadeOnDelete();
        });

        Schema::create('post_poll_votes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('poll_id');
            $table->unsignedBigInteger('option_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('created_at', 6)->useCurrent();
            $table->unique(['poll_id', 'option_id', 'user_id'], 'uq_poll_vote_user_option');
            $table->index(['poll_id', 'user_id'], 'ix_poll_votes_user');
            $table->foreign(['option_id', 'poll_id'], 'fk_poll_votes_option_poll')->references(['id', 'poll_id'])->on('post_poll_options')->cascadeOnDelete();
            $table->foreign('poll_id', 'fk_poll_votes_poll')->references('id')->on('post_polls')->cascadeOnDelete();
            $table->foreign('user_id', 'fk_poll_votes_user')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_poll_votes');
        Schema::dropIfExists('post_poll_options');
        Schema::dropIfExists('post_polls');
    }
};
