<?php

namespace Tests\MySQL;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FriendshipApiMySqlTest extends TestCase
{
    public function test_mysql_friendship_lifecycle_and_block_enforcement_use_the_phase_one_schema(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'This suite must use a disposable MySQL database.');
        $requester = User::query()->create([
            'username' => 'friendfrom_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $recipient = User::query()->create([
            'username' => 'friendto_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);

        Sanctum::actingAs($requester);
        $path = '/api/v1/friend-requests/to/'.$recipient->id;
        $first = $this->postJson($path)->assertCreated()->assertJsonPath('data.status', 'pending');
        $friendshipId = (int) $first->json('data.friendship_id');
        $this->postJson($path)->assertOk()->assertJsonPath('data.duplicate', true);
        $this->assertSame(1, DB::table('user_friends')->where('id', $friendshipId)->count());

        Sanctum::actingAs($recipient);
        $this->postJson('/api/v1/friend-requests/'.$friendshipId.'/accept')->assertOk();
        $this->getJson('/api/v1/friends')->assertOk()->assertJsonPath('data.0.user.id', $requester->id);

        Sanctum::actingAs($requester);
        $this->postJson('/api/v1/users/'.$recipient->id.'/block')->assertOk();
        $this->assertDatabaseHas('user_friends', ['id' => $friendshipId, 'status' => 'cancelled']);
        Sanctum::actingAs($recipient);
        $this->postJson('/api/v1/friend-requests/to/'.$requester->id)->assertForbidden();
    }
}
