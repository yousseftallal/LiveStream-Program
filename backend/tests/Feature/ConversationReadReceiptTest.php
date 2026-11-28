<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConversationReadReceiptTest extends TestCase
{
    private User $sender;

    private User $reader;

    private User $outsider;

    private int $conversationId;

    private int $firstMessageId;

    private int $ownMessageId;

    private int $lastMessageId;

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
        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->string('conversation_type')->default('direct');
            $table->unsignedBigInteger('created_by');
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('conversation_participants', function (Blueprint $table): void {
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('user_id');
            $table->string('role')->default('member');
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->timestamp('muted_until')->nullable();
            $table->primary(['conversation_id', 'user_id']);
        });
        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('sender_user_id');
            $table->uuid('client_message_id')->nullable();
            $table->string('message_type')->default('text');
            $table->text('body')->nullable();
            $table->unsignedBigInteger('reply_to_message_id')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->softDeletes();
        });
        Schema::create('message_read_receipts', function (Blueprint $table): void {
            $table->unsignedBigInteger('message_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('read_at')->useCurrent();
            $table->primary(['message_id', 'user_id']);
        });

        $this->sender = User::query()->create(['username' => 'message_sender', 'password_hash' => 'test', 'account_status' => 'active']);
        $this->reader = User::query()->create(['username' => 'message_reader', 'password_hash' => 'test', 'account_status' => 'active']);
        $this->outsider = User::query()->create(['username' => 'message_outsider', 'password_hash' => 'test', 'account_status' => 'active']);
        $now = now('UTC');
        $this->conversationId = (int) DB::table('conversations')->insertGetId([
            'conversation_type' => 'direct', 'created_by' => $this->sender->id,
            'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null,
        ]);
        DB::table('conversation_participants')->insert([
            ['conversation_id' => $this->conversationId, 'user_id' => $this->sender->id, 'role' => 'member', 'joined_at' => $now, 'left_at' => null, 'muted_until' => null],
            ['conversation_id' => $this->conversationId, 'user_id' => $this->reader->id, 'role' => 'member', 'joined_at' => $now, 'left_at' => null, 'muted_until' => null],
        ]);
        $this->firstMessageId = $this->insertMessage($this->sender, 'first message');
        $this->ownMessageId = $this->insertMessage($this->reader, 'reader reply');
        $this->lastMessageId = $this->insertMessage($this->sender, 'next message');
        Sanctum::actingAs($this->reader);
    }

    protected function tearDown(): void
    {
        foreach (['message_read_receipts', 'messages', 'conversation_participants', 'conversations', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_marking_a_conversation_read_is_idempotent_and_only_marks_incoming_messages_through_the_cursor(): void
    {
        $path = '/api/v1/conversations/'.$this->conversationId.'/read';
        $this->postJson($path, ['through_message_id' => $this->ownMessageId])
            ->assertOk()->assertJsonPath('data.newly_read_count', 1);
        $this->postJson($path, ['through_message_id' => $this->ownMessageId])
            ->assertOk()->assertJsonPath('data.newly_read_count', 0);

        $this->assertDatabaseHas('message_read_receipts', ['message_id' => $this->firstMessageId, 'user_id' => $this->reader->id]);
        $this->assertDatabaseMissing('message_read_receipts', ['message_id' => $this->ownMessageId, 'user_id' => $this->reader->id]);
        $this->assertDatabaseMissing('message_read_receipts', ['message_id' => $this->lastMessageId, 'user_id' => $this->reader->id]);

        $this->postJson($path, ['through_message_id' => $this->lastMessageId])
            ->assertOk()->assertJsonPath('data.newly_read_count', 1);
        $this->assertDatabaseHas('message_read_receipts', ['message_id' => $this->lastMessageId, 'user_id' => $this->reader->id]);
    }

    public function test_message_listing_exposes_read_receipts_only_to_conversation_participants(): void
    {
        Sanctum::actingAs($this->sender);
        $this->postJson('/api/v1/conversations/'.$this->conversationId.'/read', ['through_message_id' => $this->ownMessageId])
            ->assertOk();

        Sanctum::actingAs($this->reader);
        $this->getJson('/api/v1/conversations/'.$this->conversationId.'/messages')->assertOk()
            ->assertJsonPath('data.1.read_by.0.user_id', $this->sender->id);

        Sanctum::actingAs($this->outsider);
        $this->getJson('/api/v1/conversations/'.$this->conversationId.'/messages')->assertNotFound();
        $this->postJson('/api/v1/conversations/'.$this->conversationId.'/read', ['through_message_id' => $this->ownMessageId])->assertNotFound();
    }

    public function test_read_cursor_must_reference_a_visible_message_in_the_conversation(): void
    {
        $this->postJson('/api/v1/conversations/'.$this->conversationId.'/read', [])->assertUnprocessable()
            ->assertJsonValidationErrors('through_message_id');
        $this->postJson('/api/v1/conversations/'.$this->conversationId.'/read', ['through_message_id' => 999999])->assertNotFound();
    }

    private function insertMessage(User $sender, string $body): int
    {
        $now = now('UTC');

        return (int) DB::table('messages')->insertGetId([
            'conversation_id' => $this->conversationId, 'sender_user_id' => $sender->id,
            'client_message_id' => (string) str()->uuid(), 'message_type' => 'text', 'body' => $body,
            'reply_to_message_id' => null, 'sent_at' => $now, 'edited_at' => null, 'deleted_at' => null,
        ]);
    }
}
