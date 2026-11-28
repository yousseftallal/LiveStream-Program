<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PkController extends Controller
{
    public function invite(Request $request): JsonResponse
    {
        $data = $request->validate([
            'room_id' => ['required', 'integer', 'exists:live_rooms,id'],
            'opponent_room_id' => ['required', 'integer', 'different:room_id', 'exists:live_rooms,id'],
            'duration_seconds' => ['sometimes', 'integer', 'min:30', 'max:600'],
        ]);
        $rooms = DB::table('live_rooms')->whereIn('id', [$data['room_id'], $data['opponent_room_id']])->where('status', 'live')->get()->keyBy('id');
        abort_unless($rooms->count() === 2, 409, 'Both rooms must be live.');
        $firstRoom = $rooms->get($data['room_id']);
        $secondRoom = $rooms->get($data['opponent_room_id']);
        abort_unless((int) $firstRoom->host_user_id === (int) $request->user()->id, 403, 'Only a room host can create a PK invitation.');
        abort_unless(DB::table('host_profiles')->whereIn('user_id', [$firstRoom->host_user_id, $secondRoom->host_user_id])->where('host_status', 'active')->count() === 2, 409);

        $battleId = DB::transaction(function () use ($request, $data, $firstRoom, $secondRoom): int {
            $battleId = DB::table('pk_battles')->insertGetId([
                'room_id' => $firstRoom->id, 'status' => 'pending', 'duration_seconds' => $data['duration_seconds'] ?? 180,
                'starts_at' => null, 'ends_at' => null, 'winner_user_id' => null, 'created_by' => $request->user()->id, 'created_at' => now('UTC'),
            ]);
            foreach ([[$firstRoom, 1], [$secondRoom, 2]] as [$room, $side]) {
                DB::table('pk_participants')->insert([
                    'battle_id' => $battleId, 'user_id' => $room->host_user_id, 'room_id' => $room->id,
                    'side_number' => $side, 'joined_at' => now('UTC'),
                ]);
                DB::table('pk_scores')->insert(['battle_id' => $battleId, 'user_id' => $room->host_user_id, 'score' => 0, 'gift_coin_value' => 0, 'updated_at' => now('UTC')]);
            }
            DB::table('pk_events')->insert([
                'battle_id' => $battleId, 'actor_user_id' => $request->user()->id, 'event_type' => 'invitation_created',
                'score_delta' => 0, 'payload' => json_encode(['opponent_user_id' => $secondRoom->host_user_id, 'opponent_room_id' => $secondRoom->id], JSON_THROW_ON_ERROR),
                'occurred_at' => now('UTC'),
            ]);

            return $battleId;
        });

        return ApiResponse::success(['battle_id' => $battleId, 'status' => 'pending'], 'PK invitation created', 201);
    }

    public function accept(Request $request, int $battleId): JsonResponse
    {
        DB::transaction(function () use ($request, $battleId): void {
            $battle = DB::table('pk_battles')->where('id', $battleId)->lockForUpdate()->first();
            abort_unless($battle !== null, 404);
            abort_unless($battle->status === 'pending', 409, 'This PK invitation is no longer pending.');
            $participant = DB::table('pk_participants')->where('battle_id', $battleId)->where('user_id', $request->user()->id)->where('side_number', 2)->first();
            abort_unless($participant !== null, 403);
            abort_if(DB::table('pk_events')->where('battle_id', $battleId)->where('event_type', 'invitation_accepted')->exists(), 409, 'This invitation has already been accepted.');
            DB::table('pk_events')->insert([
                'battle_id' => $battleId, 'actor_user_id' => $request->user()->id, 'event_type' => 'invitation_accepted',
                'score_delta' => 0, 'payload' => json_encode([], JSON_THROW_ON_ERROR), 'occurred_at' => now('UTC'),
            ]);
        }, 3);

        return ApiResponse::success(['battle_id' => $battleId, 'accepted' => true], 'PK invitation accepted');
    }

    public function start(Request $request, int $battleId): JsonResponse
    {
        DB::transaction(function () use ($request, $battleId): void {
            $battle = DB::table('pk_battles')->where('id', $battleId)->lockForUpdate()->first();
            abort_unless($battle !== null, 404);
            abort_unless($battle->status === 'pending', 409);
            abort_unless(DB::table('pk_participants')->where('battle_id', $battleId)->where('user_id', $request->user()->id)->exists(), 403);
            abort_unless(DB::table('pk_events')->where('battle_id', $battleId)->where('event_type', 'invitation_accepted')->exists(), 409, 'The opponent has not accepted the invitation.');
            $now = now('UTC');
            DB::table('pk_battles')->where('id', $battleId)->update(['status' => 'active', 'starts_at' => $now]);
            DB::table('pk_events')->insert([
                'battle_id' => $battleId, 'actor_user_id' => $request->user()->id, 'event_type' => 'battle_started',
                'score_delta' => 0, 'payload' => json_encode([], JSON_THROW_ON_ERROR), 'occurred_at' => $now,
            ]);
        }, 3);

        return ApiResponse::success(['battle_id' => $battleId, 'status' => 'active'], 'PK battle started');
    }

    public function end(Request $request, int $battleId): JsonResponse
    {
        $battleResult = DB::transaction(function () use ($request, $battleId): array {
            $battle = DB::table('pk_battles')->where('id', $battleId)->lockForUpdate()->first();
            abort_unless($battle !== null, 404);
            abort_unless($battle->status === 'active', 409);
            abort_unless(DB::table('pk_participants')->where('battle_id', $battleId)->where('user_id', $request->user()->id)->exists(), 403);
            $scores = DB::table('pk_scores')->join('pk_participants', static function ($join): void {
                $join->on('pk_participants.battle_id', '=', 'pk_scores.battle_id')->on('pk_participants.user_id', '=', 'pk_scores.user_id');
            })->where('pk_scores.battle_id', $battleId)->orderBy('pk_participants.side_number')->get(['pk_participants.user_id', 'pk_participants.side_number', 'pk_scores.score', 'pk_scores.gift_coin_value']);
            $sideOne = (int) ($scores->firstWhere('side_number', 1)->score ?? 0);
            $sideTwo = (int) ($scores->firstWhere('side_number', 2)->score ?? 0);
            $winner = $sideOne === $sideTwo ? null : $scores->firstWhere('side_number', $sideOne > $sideTwo ? 1 : 2)->user_id;
            $now = now('UTC');
            DB::table('pk_battles')->where('id', $battleId)->update(['status' => 'completed', 'ends_at' => $now, 'winner_user_id' => $winner]);
            DB::table('pk_events')->insert([
                'battle_id' => $battleId, 'actor_user_id' => $request->user()->id, 'event_type' => 'battle_ended',
                'score_delta' => 0, 'payload' => json_encode(['winner_user_id' => $winner, 'side_one_score' => $sideOne, 'side_two_score' => $sideTwo], JSON_THROW_ON_ERROR),
                'occurred_at' => $now,
            ]);

            return ['battle_id' => $battleId, 'status' => 'completed', 'winner_user_id' => $winner, 'scores' => $scores];
        }, 3);

        return ApiResponse::success($battleResult, 'PK battle ended');
    }
}
