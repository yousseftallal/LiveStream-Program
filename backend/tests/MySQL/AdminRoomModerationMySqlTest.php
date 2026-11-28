<?php

namespace Tests\MySQL;

use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminRoomModerationMySqlTest extends TestCase
{
    private AdminUser $admin;

    private int $hostId;

    private int $liveRoomId;

    private int $groupRoomId;

    private int $battleId;

    private int $roleId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'This suite must use a disposable MySQL database.');
        $now = now('UTC');
        $host = User::query()->create([
            'username' => 'roommod_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $this->hostId = (int) $host->id;
        $channel = 'admin-test-'.Str::lower(Str::random(16));
        $this->liveRoomId = (int) DB::table('live_rooms')->insertGetId([
            'host_user_id' => $this->hostId, 'category_id' => null, 'title' => 'Admin room moderation test',
            'cover_url' => null, 'status' => 'live', 'provider' => 'livekit', 'provider_channel_id' => $channel,
            'provider_metadata' => null, 'visibility' => 'public', 'started_at' => $now, 'ended_at' => null,
            'peak_viewer_count' => 1, 'current_viewer_count' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $groupChannel = 'admin-group-'.Str::lower(Str::random(16));
        $this->groupRoomId = (int) DB::table('group_rooms')->insertGetId([
            'owner_user_id' => $this->hostId, 'title' => 'Admin group moderation test', 'room_type' => 'audio',
            'status' => 'live', 'provider' => 'livekit', 'provider_channel_id' => $groupChannel,
            'max_participants' => 4, 'is_public' => true, 'started_at' => $now, 'ended_at' => null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('group_room_participants')->insert([
            'room_id' => $this->groupRoomId, 'user_id' => $this->hostId, 'joined_at' => $now,
            'left_at' => null, 'microphone_muted' => false, 'camera_enabled' => false,
        ]);
        DB::table('group_room_seats')->insert([
            'room_id' => $this->groupRoomId, 'seat_number' => 1, 'user_id' => $this->hostId,
            'microphone_enabled' => true, 'camera_enabled' => false, 'assigned_at' => $now,
        ]);
        $this->battleId = (int) DB::table('pk_battles')->insertGetId([
            'room_id' => $this->liveRoomId, 'status' => 'active', 'duration_seconds' => 180,
            'starts_at' => $now, 'ends_at' => null, 'winner_user_id' => null, 'created_by' => $this->hostId, 'created_at' => $now,
        ]);
        DB::table('pk_participants')->insert([
            'battle_id' => $this->battleId, 'user_id' => $this->hostId, 'room_id' => $this->liveRoomId, 'side_number' => 1, 'joined_at' => $now,
        ]);
        DB::table('pk_scores')->insert([
            'battle_id' => $this->battleId, 'user_id' => $this->hostId, 'score' => 10, 'gift_coin_value' => 10, 'updated_at' => $now,
        ]);
        $this->roleId = (int) DB::table('admin_roles')->insertGetId([
            'name' => 'Moderation integration', 'slug' => 'mysql-room-mod-'.Str::lower(Str::random(10)),
            'is_system' => false, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $permissionIds = [];
        foreach ([['View users', 'users.read'], ['Apply moderation', 'moderation.actions.create']] as [$name, $slug]) {
            $permissionId = (int) DB::table('admin_permissions')->where('slug', $slug)->value('id');
            if (! $permissionId) {
                $permissionId = (int) DB::table('admin_permissions')->insertGetId(['name' => $name, 'slug' => $slug, 'created_at' => $now]);
            }
            $permissionIds[] = $permissionId;
        }
        $this->admin = AdminUser::query()->create([
            'name' => 'Room Moderator', 'email' => 'roommod_'.Str::lower(Str::random(16)).'@example.test',
            'password_hash' => 'mysql-integration-only', 'status' => 'active',
        ]);
        DB::table('admin_user_roles')->insert([
            'admin_user_id' => $this->admin->id, 'admin_role_id' => $this->roleId, 'assigned_by' => null, 'created_at' => $now,
        ]);
        foreach ($permissionIds as $permissionId) {
            DB::table('admin_role_permissions')->insert([
                'admin_role_id' => $this->roleId, 'admin_permission_id' => $permissionId, 'created_at' => $now,
            ]);
        }
        $this->actingAs($this->admin, 'admin');
    }

    public function test_admin_room_and_pk_moderation_changes_live_state_and_audits(): void
    {
        $this->get('/admin/group-rooms?q=Admin%20group%20moderation%20test&status=live&room_type=audio')
            ->assertOk()->assertSee('Admin group moderation test');
        $this->get('/admin/pk-battles?q=roommod_&status=active')->assertOk()->assertSee('active');
        $this->get('/admin/group-rooms/'.$this->groupRoomId)->assertOk()->assertSee('Seats')->assertSee('Participants');
        $this->post('/admin/group-rooms/'.$this->groupRoomId.'/moderate', [
            'action' => 'suspend', 'reason' => 'Safety review requested by trust operations.',
        ])->assertRedirect();
        $this->assertSame('suspended', DB::table('group_rooms')->where('id', $this->groupRoomId)->value('status'));
        $this->assertNotNull(DB::table('group_room_participants')->where('room_id', $this->groupRoomId)->value('left_at'));
        $this->assertNull(DB::table('group_room_seats')->where('room_id', $this->groupRoomId)->value('user_id'));
        $this->assertDatabaseHas('moderation_actions', [
            'admin_user_id' => $this->admin->id, 'target_type' => 'group_room', 'target_id' => $this->groupRoomId,
            'action_type' => 'group_room_suspend',
        ]);

        $this->get('/admin/pk-battles/'.$this->battleId)->assertOk()->assertSee('Participants and scores')->assertSee('Gift coin value');
        $this->post('/admin/pk-battles/'.$this->battleId.'/cancel', [
            'reason' => 'Cancel pending safety investigation result.',
        ])->assertRedirect();
        $this->assertSame('cancelled', DB::table('pk_battles')->where('id', $this->battleId)->value('status'));
        $this->assertDatabaseHas('pk_events', ['battle_id' => $this->battleId, 'event_type' => 'admin_cancelled']);
        $this->assertDatabaseHas('moderation_actions', [
            'admin_user_id' => $this->admin->id, 'target_type' => 'pk_battle', 'target_id' => $this->battleId,
            'action_type' => 'pk_battle_cancelled',
        ]);
        $this->assertSame(2, DB::table('admin_activity_logs')->where('admin_user_id', $this->admin->id)->count());
    }

    public function test_room_moderation_permission_is_enforced_on_server(): void
    {
        DB::table('admin_role_permissions')->where('admin_role_id', $this->roleId)->whereExists(static function ($query): void {
            $query->selectRaw('1')->from('admin_permissions')
                ->whereColumn('admin_permissions.id', 'admin_role_permissions.admin_permission_id')
                ->where('admin_permissions.slug', 'moderation.actions.create');
        })->delete();

        $this->get('/admin/group-rooms/'.$this->groupRoomId)->assertOk();
        $this->get('/admin/pk-battles/'.$this->battleId)->assertOk();
        $this->post('/admin/group-rooms/'.$this->groupRoomId.'/moderate', [
            'action' => 'end', 'reason' => 'Unauthorized test request.',
        ])->assertForbidden();
        $this->post('/admin/group-rooms/'.$this->groupRoomId.'/participants/'.$this->hostId.'/moderate', [
            'action' => 'kick', 'reason' => 'Unauthorized participant removal.',
        ])->assertForbidden();
        $this->assertSame('live', DB::table('group_rooms')->where('id', $this->groupRoomId)->value('status'));
    }

    public function test_room_and_battle_details_require_read_permission(): void
    {
        DB::table('admin_role_permissions')->where('admin_role_id', $this->roleId)->whereExists(static function ($query): void {
            $query->selectRaw('1')->from('admin_permissions')
                ->whereColumn('admin_permissions.id', 'admin_role_permissions.admin_permission_id')
                ->where('admin_permissions.slug', 'users.read');
        })->delete();

        $this->get('/admin/group-rooms/'.$this->groupRoomId)->assertForbidden();
        $this->get('/admin/pk-battles/'.$this->battleId)->assertForbidden();
    }

    public function test_live_room_detail_reads_real_audience_statistics_and_audited_moderation_closes_room(): void
    {
        $now = now('UTC');
        DB::table('live_room_participants')->insert([
            'room_id' => $this->liveRoomId, 'user_id' => $this->hostId, 'role' => 'host', 'joined_at' => $now, 'left_at' => null, 'metadata' => null,
        ]);
        DB::table('live_room_viewers')->insert([
            'room_id' => $this->liveRoomId, 'user_id' => null, 'session_uuid' => (string) Str::uuid(),
            'joined_at' => $now->copy()->subMinutes(5), 'left_at' => null, 'watch_seconds' => null, 'country_code' => 'EG',
        ]);
        DB::table('live_room_statistics')->insert([
            'room_id' => $this->liveRoomId, 'bucket_start' => $now->copy()->subMinute(), 'viewer_count' => 1,
            'unique_viewers' => 1, 'messages_count' => 4, 'gifts_coin_value' => 35, 'watch_seconds' => 120,
        ]);

        $this->get('/admin/live-rooms/'.$this->liveRoomId)->assertOk()
            ->assertSee('Active speakers and participants')->assertSee('Messages')
            ->assertSee('35 COIN')->assertSee('EG');
        $this->post('/admin/live-rooms/'.$this->liveRoomId.'/moderate', [
            'action' => 'suspend', 'reason' => 'Safety escalation for this broadcast.',
        ])->assertRedirect();
        $this->assertDatabaseHas('live_rooms', ['id' => $this->liveRoomId, 'status' => 'suspended', 'current_viewer_count' => 0]);
        $this->assertNotNull(DB::table('live_room_viewers')->where('room_id', $this->liveRoomId)->value('left_at'));
        $this->assertNotNull(DB::table('live_room_participants')->where('room_id', $this->liveRoomId)->value('left_at'));
        $this->assertDatabaseHas('live_room_events', ['room_id' => $this->liveRoomId, 'event_type' => 'admin_suspend']);
        $this->assertDatabaseHas('moderation_actions', [
            'admin_user_id' => $this->admin->id, 'target_type' => 'live_room', 'target_id' => $this->liveRoomId,
            'action_type' => 'live_room_suspended',
        ]);
        $this->assertDatabaseHas('admin_activity_logs', ['admin_user_id' => $this->admin->id, 'action' => 'live_rooms.moderated']);
    }

    public function test_live_room_moderation_permission_is_enforced_on_server(): void
    {
        DB::table('admin_role_permissions')->where('admin_role_id', $this->roleId)->whereExists(static function ($query): void {
            $query->selectRaw('1')->from('admin_permissions')
                ->whereColumn('admin_permissions.id', 'admin_role_permissions.admin_permission_id')
                ->where('admin_permissions.slug', 'moderation.actions.create');
        })->delete();
        $this->post('/admin/live-rooms/'.$this->liveRoomId.'/moderate', [
            'action' => 'end', 'reason' => 'Unauthorized live room termination attempt.',
        ])->assertForbidden();
        $this->assertSame('live', DB::table('live_rooms')->where('id', $this->liveRoomId)->value('status'));
    }

    public function test_admin_can_kick_and_ban_a_live_viewer_and_api_join_enforces_the_ban(): void
    {
        $viewer = User::query()->create([
            'username' => 'bannedviewer_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $now = now('UTC');
        DB::table('live_room_viewers')->insert([
            'room_id' => $this->liveRoomId, 'user_id' => $viewer->id, 'session_uuid' => (string) Str::uuid(),
            'joined_at' => $now->copy()->subMinutes(3), 'left_at' => null, 'watch_seconds' => null, 'country_code' => 'EG',
        ]);
        DB::table('live_rooms')->where('id', $this->liveRoomId)->update(['current_viewer_count' => 2]);

        $this->get('/admin/live-rooms/'.$this->liveRoomId)->assertOk()->assertSee('Ban from this room');
        $this->post('/admin/live-rooms/'.$this->liveRoomId.'/viewers/'.$viewer->id.'/moderate', [
            'action' => 'ban', 'ban_minutes' => 15, 'reason' => 'Repeated targeted harassment in chat.',
        ])->assertRedirect();
        $this->assertDatabaseHas('live_rooms', ['id' => $this->liveRoomId, 'current_viewer_count' => 1]);
        $this->assertNotNull(DB::table('live_room_viewers')->where('room_id', $this->liveRoomId)->where('user_id', $viewer->id)->value('left_at'));
        $ban = DB::table('live_room_user_bans')->where('room_id', $this->liveRoomId)->where('user_id', $viewer->id)->whereNull('revoked_at')->first();
        $this->assertNotNull($ban);
        $this->assertNotNull($ban->banned_until);
        $this->assertDatabaseHas('moderation_actions', [
            'admin_user_id' => $this->admin->id, 'target_type' => 'live_room_viewer', 'target_id' => $this->liveRoomId,
            'action_type' => 'live_room_viewer_banned',
        ]);
        $this->assertDatabaseHas('admin_activity_logs', ['admin_user_id' => $this->admin->id, 'action' => 'live_room_viewer.ban']);

        $this->actingAs($viewer, 'sanctum')->postJson('/api/v1/live/rooms/'.$this->liveRoomId.'/join')->assertForbidden();
        $this->actingAs($this->admin, 'admin')->post('/admin/live-rooms/'.$this->liveRoomId.'/viewers/'.$viewer->id.'/moderate', [
            'action' => 'unban', 'reason' => 'Appeal reviewed by trust operations.',
        ])->assertRedirect();
        $this->assertNotNull(DB::table('live_room_user_bans')->where('id', $ban->id)->value('revoked_at'));
        $this->actingAs($viewer, 'sanctum')->postJson('/api/v1/live/rooms/'.$this->liveRoomId.'/join')->assertOk();
        $this->assertSame(2, (int) DB::table('live_rooms')->where('id', $this->liveRoomId)->value('current_viewer_count'));
        $this->assertDatabaseHas('live_room_events', ['room_id' => $this->liveRoomId, 'event_type' => 'admin_viewer_unbanned']);
        $this->actingAs($this->admin, 'admin')->post('/admin/live-rooms/'.$this->liveRoomId.'/viewers/'.$viewer->id.'/moderate', [
            'action' => 'kick', 'reason' => 'Remove viewer after one-time warning.',
        ])->assertRedirect();
        $this->assertSame(1, (int) DB::table('live_rooms')->where('id', $this->liveRoomId)->value('current_viewer_count'));
        $this->assertDatabaseHas('moderation_actions', [
            'admin_user_id' => $this->admin->id, 'target_type' => 'live_room_viewer', 'target_id' => $this->liveRoomId,
            'action_type' => 'live_room_viewer_kicked',
        ]);
    }

    public function test_admin_can_ban_group_room_participant_and_api_join_enforces_the_ban(): void
    {
        $participant = User::query()->create([
            'username' => 'groupbanned_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $now = now('UTC');
        DB::table('group_room_participants')->insert([
            'room_id' => $this->groupRoomId, 'user_id' => $participant->id, 'joined_at' => $now, 'left_at' => null,
            'microphone_muted' => true, 'camera_enabled' => false,
        ]);
        DB::table('group_room_seats')->insert([
            'room_id' => $this->groupRoomId, 'seat_number' => 2, 'user_id' => $participant->id,
            'microphone_enabled' => false, 'camera_enabled' => false, 'assigned_at' => $now,
        ]);

        $this->get('/admin/group-rooms/'.$this->groupRoomId)->assertOk()->assertSee('Ban from this room');
        $this->post('/admin/group-rooms/'.$this->groupRoomId.'/participants/'.$participant->id.'/moderate', [
            'action' => 'ban', 'ban_minutes' => 30, 'reason' => 'Repeated disruption of the room session.',
        ])->assertRedirect();
        $this->assertNotNull(DB::table('group_room_participants')->where('room_id', $this->groupRoomId)
            ->where('user_id', $participant->id)->value('left_at'));
        $this->assertNull(DB::table('group_room_seats')->where('room_id', $this->groupRoomId)->where('user_id', $participant->id)->value('user_id'));
        $ban = DB::table('group_room_user_bans')->where('room_id', $this->groupRoomId)->where('user_id', $participant->id)
            ->whereNull('revoked_at')->first();
        $this->assertNotNull($ban);
        $this->assertNotNull($ban->banned_until);
        $this->assertDatabaseHas('moderation_actions', [
            'admin_user_id' => $this->admin->id, 'target_type' => 'group_room_participant', 'target_id' => $this->groupRoomId,
            'action_type' => 'group_room_participant_banned',
        ]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'admin_user_id' => $this->admin->id, 'action' => 'group_room_participant.ban',
        ]);
        $this->actingAs($participant, 'sanctum')->postJson('/api/v1/group-rooms/'.$this->groupRoomId.'/join')->assertForbidden();

        $this->actingAs($this->admin, 'admin')->post('/admin/group-rooms/'.$this->groupRoomId.'/participants/'.$participant->id.'/moderate', [
            'action' => 'unban', 'reason' => 'Appeal approved by trust operations.',
        ])->assertRedirect();
        $this->assertNotNull(DB::table('group_room_user_bans')->where('id', $ban->id)->value('revoked_at'));
        $this->actingAs($participant, 'sanctum')->postJson('/api/v1/group-rooms/'.$this->groupRoomId.'/join')->assertOk();
        $this->assertDatabaseHas('group_room_events', ['room_id' => $this->groupRoomId, 'event_type' => 'admin_participant_unbanned']);
    }

    public function test_admin_can_mute_and_unmute_group_microphone_tracks_through_livekit(): void
    {
        $participant = User::query()->create([
            'username' => 'groupmute_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        DB::table('group_room_participants')->insert([
            'room_id' => $this->groupRoomId, 'user_id' => $participant->id, 'joined_at' => now('UTC'), 'left_at' => null,
            'microphone_muted' => false, 'camera_enabled' => false,
        ]);
        config([
            'streaming.mode' => 'livekit', 'streaming.livekit.url' => 'https://livekit.example.test',
            'streaming.livekit.api_key' => 'test-api-key', 'streaming.livekit.api_secret' => str_repeat('s', 64),
        ]);
        Http::fake([
            '*GetParticipant' => Http::response(['tracks' => [
                ['sid' => 'TR_AUDIO_1', 'type' => 'AUDIO', 'source' => 'MICROPHONE', 'muted' => false],
                ['sid' => 'TR_VIDEO_1', 'type' => 'VIDEO', 'source' => 'CAMERA', 'muted' => false],
            ]], 200),
            '*MutePublishedTrack' => Http::response(['track' => ['sid' => 'TR_AUDIO_1']], 200),
        ]);

        $url = '/admin/group-rooms/'.$this->groupRoomId.'/participants/'.$participant->id.'/moderate';
        $this->post($url, ['action' => 'mute', 'reason' => 'Mute requested after a moderation review.'])->assertRedirect();
        $this->assertTrue((bool) DB::table('group_room_participants')->where('room_id', $this->groupRoomId)
            ->where('user_id', $participant->id)->value('microphone_muted'));
        $this->assertDatabaseHas('group_room_events', ['room_id' => $this->groupRoomId, 'event_type' => 'admin_participant_muted']);
        $this->assertDatabaseHas('moderation_actions', [
            'admin_user_id' => $this->admin->id, 'target_type' => 'group_room_participant', 'target_id' => $this->groupRoomId,
            'action_type' => 'group_room_participant_muted',
        ]);
        $this->assertDatabaseHas('admin_activity_logs', ['admin_user_id' => $this->admin->id, 'action' => 'group_room_participant.mute']);

        $this->post($url, ['action' => 'unmute', 'reason' => 'Restore the participant microphone after review.'])->assertRedirect();
        $this->assertFalse((bool) DB::table('group_room_participants')->where('room_id', $this->groupRoomId)
            ->where('user_id', $participant->id)->value('microphone_muted'));
        $this->assertDatabaseHas('group_room_events', ['room_id' => $this->groupRoomId, 'event_type' => 'admin_participant_unmuted']);
        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), 'MutePublishedTrack')
            && $request['track_sid'] === 'TR_AUDIO_1' && $request['muted'] === true);
        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), 'MutePublishedTrack')
            && $request['track_sid'] === 'TR_AUDIO_1' && $request['muted'] === false);
    }

    public function test_rejected_livekit_microphone_mute_does_not_commit_local_or_audit_state(): void
    {
        $participant = User::query()->create([
            'username' => 'groupmutefail_'.Str::lower(Str::random(16)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        DB::table('group_room_participants')->insert([
            'room_id' => $this->groupRoomId, 'user_id' => $participant->id, 'joined_at' => now('UTC'), 'left_at' => null,
            'microphone_muted' => false, 'camera_enabled' => false,
        ]);
        config([
            'streaming.mode' => 'livekit', 'streaming.livekit.url' => 'https://livekit.example.test',
            'streaming.livekit.api_key' => 'test-api-key', 'streaming.livekit.api_secret' => str_repeat('s', 64),
        ]);
        Http::fake([
            '*GetParticipant' => Http::response(['tracks' => [
                ['sid' => 'TR_AUDIO_FAIL', 'type' => 'AUDIO', 'source' => 'MICROPHONE', 'muted' => false],
            ]], 200),
            '*MutePublishedTrack' => Http::response(['error' => 'provider unavailable'], 503),
        ]);
        $this->withoutExceptionHandling();
        try {
            $this->post('/admin/group-rooms/'.$this->groupRoomId.'/participants/'.$participant->id.'/moderate', [
                'action' => 'mute', 'reason' => 'Mute requested after a safety report.',
            ]);
            $this->fail('A rejected provider request must not return a successful moderation response.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('The LiveKit room service rejected microphone moderation.', $exception->getMessage());
        }
        $this->assertFalse((bool) DB::table('group_room_participants')->where('room_id', $this->groupRoomId)
            ->where('user_id', $participant->id)->value('microphone_muted'));
        $this->assertDatabaseMissing('moderation_actions', [
            'target_type' => 'group_room_participant', 'target_id' => $this->groupRoomId,
            'action_type' => 'group_room_participant_muted',
        ]);
        $this->assertDatabaseMissing('admin_activity_logs', [
            'admin_user_id' => $this->admin->id, 'action' => 'group_room_participant.mute',
        ]);
    }

    public function test_viewer_moderation_rejects_unavailable_provider_removal_without_committing(): void
    {
        $viewer = User::query()->create([
            'username' => 'providerfail_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        DB::table('live_room_viewers')->insert([
            'room_id' => $this->liveRoomId, 'user_id' => $viewer->id, 'session_uuid' => (string) Str::uuid(),
            'joined_at' => now('UTC'), 'left_at' => null, 'watch_seconds' => null, 'country_code' => 'EG',
        ]);
        config([
            'streaming.mode' => 'livekit', 'streaming.livekit.url' => 'https://livekit.example.test',
            'streaming.livekit.api_key' => 'test-api-key', 'streaming.livekit.api_secret' => str_repeat('s', 64),
        ]);
        Http::fake(['*RemoveParticipant' => Http::response(['error' => 'provider unavailable'], 503)]);
        $this->withoutExceptionHandling();
        try {
            $this->post('/admin/live-rooms/'.$this->liveRoomId.'/viewers/'.$viewer->id.'/moderate', [
                'action' => 'kick', 'reason' => 'Remove viewer after safety report.',
            ]);
            $this->fail('A rejected provider request must not return a successful moderation response.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('The LiveKit room service rejected participant removal.', $exception->getMessage());
        }
        $this->assertNull(DB::table('live_room_viewers')->where('room_id', $this->liveRoomId)->where('user_id', $viewer->id)->value('left_at'));
        $this->assertDatabaseMissing('moderation_actions', ['target_type' => 'live_room_viewer', 'target_id' => $this->liveRoomId]);
    }
}
