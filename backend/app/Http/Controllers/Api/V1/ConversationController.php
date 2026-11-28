<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConversationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $conversationIds = DB::table('conversation_participants')->where('user_id', $request->user()->id)->whereNull('left_at')->select('conversation_id');
        $conversations = DB::table('conversations')->whereIn('id', $conversationIds)->whereNull('deleted_at')->orderByDesc('last_message_at')
            ->paginate(min(50, max(1, $request->integer('per_page', 20))));

        $items = collect($conversations->items())->map(function (object $conversation) use ($request): array {
            $otherParticipant = DB::table('conversation_participants')->join('users', 'users.id', '=', 'conversation_participants.user_id')
                ->leftJoin('user_profiles', 'user_profiles.user_id', '=', 'users.id')
                ->where('conversation_participants.conversation_id', $conversation->id)
                ->where('conversation_participants.user_id', '<>', $request->user()->id)
                ->first(['users.id', 'users.username', 'user_profiles.display_name', 'user_profiles.avatar_url']);
            $lastMessage = DB::table('messages')->where('conversation_id', $conversation->id)->whereNull('deleted_at')->orderByDesc('id')->first(['id', 'sender_user_id', 'message_type', 'body', 'sent_at']);

            return ['id' => $conversation->id, 'type' => $conversation->conversation_type, 'last_message_at' => $conversation->last_message_at,
                'other_user' => $otherParticipant, 'last_message' => $lastMessage];
        });

        return ApiResponse::success($items, meta: ApiResponse::pagination($conversations));
    }

    public function start(Request $request, int $userId): JsonResponse
    {
        abort_if((int) $request->user()->id === $userId, 422, 'You cannot message yourself.');
        $conversationId = DB::transaction(function () use ($request, $userId): int {
            $participants = DB::table('users')->whereIn('id', [$request->user()->id, $userId])->orderBy('id')->lockForUpdate()->get(['id', 'account_status']);
            abort_unless($participants->count() === 2 && $participants->every(static fn (object $user): bool => $user->account_status === 'active'), 404);

            $blocked = DB::table('user_blocks')->where(static function ($query) use ($request, $userId): void {
                $query->where('blocker_user_id', $request->user()->id)->where('blocked_user_id', $userId);
            })->orWhere(static function ($query) use ($request, $userId): void {
                $query->where('blocker_user_id', $userId)->where('blocked_user_id', $request->user()->id);
            })->exists();
            abort_if($blocked, 403, 'This conversation is unavailable.');

            $existing = DB::table('conversations')->where('conversation_type', 'direct')->whereNull('deleted_at')
                ->whereIn('id', DB::table('conversation_participants')->where('user_id', $request->user()->id)->whereNull('left_at')->select('conversation_id'))
                ->whereIn('id', DB::table('conversation_participants')->where('user_id', $userId)->whereNull('left_at')->select('conversation_id'))
                ->first();

            if ($existing !== null) {
                return (int) $existing->id;
            }

            $now = now('UTC');
            $conversationId = DB::table('conversations')->insertGetId([
                'conversation_type' => 'direct', 'created_by' => $request->user()->id,
                'last_message_at' => null, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null,
            ]);
            DB::table('conversation_participants')->insert([
                ['conversation_id' => $conversationId, 'user_id' => $request->user()->id, 'role' => 'member', 'joined_at' => $now, 'left_at' => null, 'muted_until' => null],
                ['conversation_id' => $conversationId, 'user_id' => $userId, 'role' => 'member', 'joined_at' => $now, 'left_at' => null, 'muted_until' => null],
            ]);

            return $conversationId;
        }, 3);

        return ApiResponse::success(['conversation_id' => $conversationId], 'Conversation ready', 201);
    }

    public function messages(Request $request, int $conversationId): JsonResponse
    {
        abort_unless(DB::table('conversation_participants')->where('conversation_id', $conversationId)->where('user_id', $request->user()->id)->whereNull('left_at')->exists(), 404);
        $messages = DB::table('messages')->leftJoin('message_read_receipts as own_receipt', function ($join) use ($request): void {
            $join->on('own_receipt.message_id', '=', 'messages.id')->where('own_receipt.user_id', '=', $request->user()->id);
        })->where('messages.conversation_id', $conversationId)->whereNull('messages.deleted_at')
            ->select('messages.*', 'own_receipt.read_at as read_at')->orderByDesc('messages.id')
            ->paginate(min(100, max(1, $request->integer('per_page', 30))))->appends($request->query());
        $messages->setCollection($messages->getCollection()->reverse()->values());
        $messageIds = $messages->getCollection()->pluck('id');
        $receiptsByMessage = DB::table('message_read_receipts')->join('conversation_participants', function ($join) use ($conversationId): void {
            $join->on('conversation_participants.user_id', '=', 'message_read_receipts.user_id')
                ->where('conversation_participants.conversation_id', '=', $conversationId);
        })->whereIn('message_read_receipts.message_id', $messageIds)
            ->where('message_read_receipts.user_id', '<>', $request->user()->id)
            ->get(['message_read_receipts.message_id', 'message_read_receipts.user_id', 'message_read_receipts.read_at'])
            ->groupBy('message_id');
        $messages->setCollection($messages->getCollection()->map(static function (object $message) use ($receiptsByMessage): object {
            $message->read_by = $receiptsByMessage->get($message->id, collect())->map(static fn (object $receipt): array => [
                'user_id' => (int) $receipt->user_id, 'read_at' => $receipt->read_at,
            ])->values();

            return $message;
        }));

        return ApiResponse::success($messages->items(), meta: ApiResponse::pagination($messages));
    }

    public function markRead(Request $request, int $conversationId): JsonResponse
    {
        $data = $request->validate(['through_message_id' => ['required', 'integer', 'min:1']]);
        $userId = (int) $request->user()->id;
        $newlyRead = DB::transaction(function () use ($conversationId, $data, $userId): int {
            abort_unless(DB::table('conversation_participants')->where('conversation_id', $conversationId)
                ->where('user_id', $userId)->whereNull('left_at')->exists(), 404);
            $boundaryExists = DB::table('messages')->where('conversation_id', $conversationId)
                ->where('id', $data['through_message_id'])->whereNull('deleted_at')->exists();
            abort_unless($boundaryExists, 404, 'The message cursor is not in this conversation.');

            $now = now('UTC');
            $readCount = 0;
            DB::table('messages')->where('conversation_id', $conversationId)->where('id', '<=', $data['through_message_id'])
                ->where('sender_user_id', '<>', $userId)->whereNull('deleted_at')->orderBy('id')->chunkById(500, function ($messages) use ($userId, $now, &$readCount): void {
                    $receipts = $messages->map(static fn (object $message): array => [
                        'message_id' => $message->id, 'user_id' => $userId, 'read_at' => $now,
                    ])->all();
                    $readCount += DB::table('message_read_receipts')->insertOrIgnore($receipts);
                });

            return $readCount;
        }, 3);

        return ApiResponse::success([
            'conversation_id' => $conversationId,
            'through_message_id' => (int) $data['through_message_id'],
            'newly_read_count' => $newlyRead,
        ], 'Conversation messages marked as read');
    }

    public function send(Request $request, int $conversationId): JsonResponse
    {
        abort_unless(DB::table('conversation_participants')->where('conversation_id', $conversationId)->where('user_id', $request->user()->id)->whereNull('left_at')->exists(), 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'client_message_id' => ['required', 'uuid']]);
        $message = DB::transaction(function () use ($request, $conversationId, $data): object {
            abort_unless(DB::table('conversation_participants')->where('conversation_id', $conversationId)->where('user_id', $request->user()->id)->whereNull('left_at')->exists(), 404);
            $now = now('UTC');
            DB::table('messages')->insertOrIgnore([
                'conversation_id' => $conversationId, 'sender_user_id' => $request->user()->id,
                'client_message_id' => $data['client_message_id'], 'message_type' => 'text', 'body' => $data['body'],
                'reply_to_message_id' => null, 'sent_at' => $now, 'edited_at' => null, 'deleted_at' => null,
            ]);
            $message = DB::table('messages')->where('conversation_id', $conversationId)->where('sender_user_id', $request->user()->id)
                ->where('client_message_id', $data['client_message_id'])->first(['id', 'conversation_id', 'sender_user_id', 'message_type', 'body', 'sent_at']);
            abort_unless($message !== null, 409, 'The message could not be stored.');
            abort_unless($message->body === $data['body'], 409, 'This message id was already used with different content.');
            DB::table('conversations')->where('id', $conversationId)->update(['last_message_at' => $message->sent_at, 'updated_at' => $message->sent_at]);

            return $message;
        }, 3);

        return ApiResponse::success($message, 'Message sent', 201);
    }
}
