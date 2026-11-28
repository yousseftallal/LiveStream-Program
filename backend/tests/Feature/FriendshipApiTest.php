<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FriendshipApiTest extends TestCase
{
    private User $requester;

    private User $recipient;

    private User $thirdUser;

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
            $table->string('display_name')->nullable();
            $table->string('avatar_url')->nullable();
        });
        Schema::create('user_friends', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_low_id');
            $table->unsignedBigInteger('user_high_id');
            $table->unsignedBigInteger('requested_by');
            $table->string('status')->default('pending');
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->unique(['user_low_id', 'user_high_id']);
        });
        Schema::create('user_blocks', function (Blueprint $table): void {
            $table->unsignedBigInteger('blocker_user_id');
            $table->unsignedBigInteger('blocked_user_id');
            $table->timestamp('created_at')->nullable();
            $table->primary(['blocker_user_id', 'blocked_user_id']);
        });
        Schema::create('user_followers', function (Blueprint $table): void {
            $table->unsignedBigInteger('follower_user_id');
            $table->unsignedBigInteger('followed_user_id');
            $table->timestamp('created_at')->nullable();
            $table->primary(['follower_user_id', 'followed_user_id']);
        });

        $this->requester = User::query()->create(['username' => 'friend_requester', 'password_hash' => 'test', 'account_status' => 'active']);
        $this->recipient = User::query()->create(['username' => 'friend_recipient', 'password_hash' => 'test', 'account_status' => 'active']);
        $this->thirdUser = User::query()->create(['username' => 'friend_third', 'password_hash' => 'test', 'account_status' => 'active']);
        DB::table('user_profiles')->insert([
            ['user_id' => $this->requester->id, 'display_name' => 'Requester', 'avatar_url' => null],
            ['user_id' => $this->recipient->id, 'display_name' => 'Recipient', 'avatar_url' => null],
            ['user_id' => $this->thirdUser->id, 'display_name' => 'Third', 'avatar_url' => null],
        ]);
        Sanctum::actingAs($this->requester);
    }

    protected function tearDown(): void
    {
        foreach (['user_followers', 'user_blocks', 'user_friends', 'user_profiles', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_friend_request_acceptance_listing_and_removal_follow_requester_recipient_roles(): void
    {
        $path = '/api/v1/friend-requests/to/'.$this->recipient->id;
        $first = $this->postJson($path)->assertCreated()->assertJsonPath('data.duplicate', false);
        $friendshipId = (int) $first->json('data.friendship_id');
        $this->postJson($path)->assertOk()->assertJsonPath('data.duplicate', true);
        $this->assertSame(1, DB::table('user_friends')->count());

        Sanctum::actingAs($this->recipient);
        $this->getJson('/api/v1/friend-requests?direction=incoming')->assertOk()
            ->assertJsonPath('data.0.user.id', $this->requester->id);
        $this->postJson('/api/v1/friend-requests/'.$friendshipId.'/accept')->assertOk()
            ->assertJsonPath('data.status', 'accepted');
        $this->getJson('/api/v1/friends')->assertOk()->assertJsonPath('data.0.user.id', $this->requester->id);

        Sanctum::actingAs($this->requester);
        $this->getJson('/api/v1/friends')->assertOk()->assertJsonPath('data.0.user.id', $this->recipient->id);
        $this->deleteJson('/api/v1/friends/'.$this->recipient->id)->assertOk()->assertJsonPath('data.status', 'removed');
        $this->assertDatabaseHas('user_friends', ['id' => $friendshipId, 'status' => 'cancelled']);
    }

    public function test_request_recipient_can_decline_and_original_requester_can_resend(): void
    {
        $friendshipId = (int) $this->postJson('/api/v1/friend-requests/to/'.$this->recipient->id)
            ->assertCreated()->json('data.friendship_id');
        Sanctum::actingAs($this->recipient);
        $this->postJson('/api/v1/friend-requests/'.$friendshipId.'/decline')->assertOk()
            ->assertJsonPath('data.status', 'declined');
        $this->postJson('/api/v1/friend-requests/'.$friendshipId.'/accept')->assertStatus(409);

        Sanctum::actingAs($this->requester);
        $this->postJson('/api/v1/friend-requests/to/'.$this->recipient->id)->assertCreated()
            ->assertJsonPath('data.friendship_id', $friendshipId)->assertJsonPath('data.duplicate', false);
        $this->assertSame(1, DB::table('user_friends')->count());
    }

    public function test_blocking_cancels_friendship_and_blocks_future_requests(): void
    {
        $friendshipId = (int) $this->postJson('/api/v1/friend-requests/to/'.$this->recipient->id)
            ->assertCreated()->json('data.friendship_id');
        $this->postJson('/api/v1/users/'.$this->recipient->id.'/block')->assertOk();
        $this->assertDatabaseHas('user_friends', ['id' => $friendshipId, 'status' => 'cancelled']);

        Sanctum::actingAs($this->recipient);
        $this->postJson('/api/v1/friend-requests/to/'.$this->requester->id)->assertForbidden();
        $this->getJson('/api/v1/friend-requests?direction=incoming')->assertOk()->assertJsonCount(0, 'data');
    }
}
