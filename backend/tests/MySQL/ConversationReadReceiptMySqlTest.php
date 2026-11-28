<?php

namespace Tests\MySQL;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConversationReadReceiptMySqlTest extends TestCase
{
    public function test_mysql_read_receipts_are_idempotent_and_exposed_only_to_conversation_members(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'This suite must use a disposable MySQL database.');
        $sender = User::query()->create([
            'username' => 'msgsender_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $reader = User::query()->create([
            'username' => 'msgreader_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $outsider = User::query()->create([
            'username' => 'msgoutsider_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $now = now('UTC');
        $conversationId = (int) DB::table('conversations')->insertGetId([
            'conversation_type' => 'direct', 'created_by' => $sender->id,
            'last_message_at' => null, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null,
        ]);
        DB::table('conversation_participants')->insert([
            ['conversation_id' => $conversationId, 'user_id' => $sender->id, 'role' => 'member', 'joined_at' => $now, 'left_at' => null, 'muted_until' => null],
            ['conversation_id' => $conversationId, 'user_id' => $reader->id, 'role' => 'member', 'joined_at' => $now, 'left_at' => null, 'muted_until' => null],
        ]);
        $messageId = (int) DB::table('messages')->insertGetId([
            'conversation_id' => $conversationId, 'sender_user_id' => $sender->id,
            'client_message_id' => (string) Str::uuid(), 'message_type' => 'text', 'body' => 'MySQL receipt test',
            'reply_to_message_id' => null, 'sent_at' => $now, 'edited_at' => null, 'deleted_at' => null,
        ]);

        Sanctum::actingAs($reader);
        $path = '/api/v1/conversations/'.$conversationId.'/read';
        $this->postJson($path, ['through_message_id' => $messageId])->assertOk()->assertJsonPath('data.newly_read_count', 1);
        $this->postJson($path, ['through_message_id' => $messageId])->assertOk()->assertJsonPath('data.newly_read_count', 0);
        $this->assertSame(1, DB::table('message_read_receipts')->where('message_id', $messageId)->where('user_id', $reader->id)->count());

        Sanctum::actingAs($sender);
        $this->getJson('/api/v1/conversations/'.$conversationId.'/messages')->assertOk()
            ->assertJsonPath('data.0.read_by.0.user_id', $reader->id);
        Sanctum::actingAs($outsider);
        $this->getJson('/api/v1/conversations/'.$conversationId.'/messages')->assertNotFound();
        $this->postJson($path, ['through_message_id' => $messageId])->assertNotFound();
    }
}
