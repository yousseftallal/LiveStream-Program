<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserSearchApiTest extends TestCase
{
    private User $viewer;

    private User $publicUser;

    private User $followerOnlyUser;

    private User $privateUser;

    private User $blockedUser;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('username')->unique();
            $table->string('password_hash');
            $table->string('account_status')->default('active');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('user_profiles', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->primary();
            $table->string('display_name');
            $table->string('avatar_url')->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('profile_visibility')->default('public');
        });
        Schema::create('social_posts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('status')->default('published');
        });
        Schema::create('user_blocks', function (Blueprint $table): void {
            $table->unsignedBigInteger('blocker_user_id');
            $table->unsignedBigInteger('blocked_user_id');
            $table->primary(['blocker_user_id', 'blocked_user_id']);
        });
        Schema::create('user_followers', function (Blueprint $table): void {
            $table->unsignedBigInteger('follower_user_id');
            $table->unsignedBigInteger('followed_user_id');
            $table->primary(['follower_user_id', 'followed_user_id']);
        });

        $this->viewer = $this->createUser('search_viewer');
        $this->publicUser = $this->createUser('lookup_public');
        $this->followerOnlyUser = $this->createUser('lookup_followers');
        $this->privateUser = $this->createUser('lookup_private');
        $this->blockedUser = $this->createUser('lookup_blocked');
        DB::table('user_profiles')->insert([
            ['user_id' => $this->publicUser->id, 'display_name' => 'Lookup Public', 'avatar_url' => null, 'country_code' => 'EG', 'profile_visibility' => 'public'],
            ['user_id' => $this->followerOnlyUser->id, 'display_name' => 'Lookup Followers', 'avatar_url' => null, 'country_code' => 'EG', 'profile_visibility' => 'followers'],
            ['user_id' => $this->privateUser->id, 'display_name' => 'Lookup Private', 'avatar_url' => null, 'country_code' => 'EG', 'profile_visibility' => 'private'],
            ['user_id' => $this->blockedUser->id, 'display_name' => 'Lookup Blocked', 'avatar_url' => null, 'country_code' => 'EG', 'profile_visibility' => 'public'],
        ]);
        DB::table('user_followers')->insert(['follower_user_id' => $this->viewer->id, 'followed_user_id' => $this->followerOnlyUser->id]);
        DB::table('user_blocks')->insert(['blocker_user_id' => $this->viewer->id, 'blocked_user_id' => $this->blockedUser->id]);
        Sanctum::actingAs($this->viewer);
    }

    protected function tearDown(): void
    {
        foreach (['user_followers', 'user_blocks', 'social_posts', 'user_profiles', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_search_returns_only_public_or_followed_profiles_and_hides_blocked_accounts(): void
    {
        $response = $this->getJson('/api/v1/users/search?q=lookup')->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertContains($this->publicUser->id, $ids);
        $this->assertContains($this->followerOnlyUser->id, $ids);
        $this->assertNotContains($this->privateUser->id, $ids);
        $this->assertNotContains($this->blockedUser->id, $ids);
        $this->assertNotContains($this->viewer->id, $ids);
    }

    public function test_profile_details_enforce_visibility_blocks_and_search_validation(): void
    {
        $this->getJson('/api/v1/users/'.$this->privateUser->id)->assertNotFound();
        $this->getJson('/api/v1/users/'.$this->followerOnlyUser->id)->assertOk();
        $this->getJson('/api/v1/users/'.$this->blockedUser->id)->assertNotFound();
        $this->getJson('/api/v1/users/search?q=a')->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    private function createUser(string $username): User
    {
        return User::query()->create(['username' => $username, 'password_hash' => 'test', 'account_status' => 'active']);
    }
}
