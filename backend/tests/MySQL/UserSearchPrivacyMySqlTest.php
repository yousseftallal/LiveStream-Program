<?php

namespace Tests\MySQL;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserSearchPrivacyMySqlTest extends TestCase
{
    public function test_mysql_profile_search_and_details_respect_privacy_and_blocks(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'This suite must use a disposable MySQL database.');
        $suffix = Str::lower(Str::random(12));
        $viewer = $this->createUser('searchviewer_'.$suffix);
        $public = $this->createUser('lookuppublic_'.$suffix);
        $followerOnly = $this->createUser('lookupfollowers_'.$suffix);
        $private = $this->createUser('lookupprivate_'.$suffix);
        $blocked = $this->createUser('lookupblocked_'.$suffix);
        foreach ([[$public, 'public'], [$followerOnly, 'followers'], [$private, 'private'], [$blocked, 'public']] as [$user, $visibility]) {
            DB::table('user_profiles')->insert([
                'user_id' => $user->id, 'display_name' => 'Lookup '.$visibility.' '.$user->id,
                'profile_visibility' => $visibility,
            ]);
        }
        DB::table('user_followers')->insert(['follower_user_id' => $viewer->id, 'followed_user_id' => $followerOnly->id]);
        DB::table('user_blocks')->insert(['blocker_user_id' => $viewer->id, 'blocked_user_id' => $blocked->id]);
        Sanctum::actingAs($viewer);

        $response = $this->getJson('/api/v1/users/search?q=lookup')->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertContains($public->id, $ids);
        $this->assertContains($followerOnly->id, $ids);
        $this->assertNotContains($private->id, $ids);
        $this->assertNotContains($blocked->id, $ids);
        $this->assertNotContains($viewer->id, $ids);
        $this->getJson('/api/v1/users/'.$followerOnly->id)->assertOk();
        $this->getJson('/api/v1/users/'.$private->id)->assertNotFound();
        $this->getJson('/api/v1/users/'.$blocked->id)->assertNotFound();
    }

    private function createUser(string $username): User
    {
        return User::query()->create(['username' => $username, 'password_hash' => 'mysql-integration-only', 'account_status' => 'active']);
    }
}
