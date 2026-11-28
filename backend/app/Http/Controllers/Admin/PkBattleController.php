<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PkBattleController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['pending', 'active', 'completed', 'cancelled'])],
        ]);
        $battlesQuery = DB::table('pk_battles')->join('live_rooms', 'live_rooms.id', '=', 'pk_battles.room_id')
            ->join('users AS creator', 'creator.id', '=', 'pk_battles.created_by')
            ->orderByRaw("CASE WHEN pk_battles.status IN ('pending','active') THEN 0 ELSE 1 END")
            ->orderByDesc('pk_battles.id')
            ->select(['pk_battles.*', 'live_rooms.title AS room_title', 'creator.username AS creator_username',
                DB::raw('(SELECT COALESCE(SUM(score), 0) FROM pk_scores WHERE pk_scores.battle_id = pk_battles.id) AS total_score'),
                DB::raw('(SELECT COUNT(*) FROM pk_events WHERE pk_events.battle_id = pk_battles.id) AS event_count')]);
        if (isset($filters['status'])) {
            $battlesQuery->where('pk_battles.status', $filters['status']);
        }
        if (isset($filters['q']) && $filters['q'] !== '') {
            $term = '%'.addcslashes($filters['q'], '%_\\').'%';
            $battlesQuery->where(static function ($query) use ($term): void {
                $query->where('pk_battles.id', 'like', $term)->orWhere('live_rooms.title', 'like', $term)
                    ->orWhere('creator.username', 'like', $term);
            });
        }
        $battles = $battlesQuery->paginate(25)->withQueryString();

        return view('admin.pk-battles.index', compact('battles', 'filters'));
    }

    public function show(int $battleId): View
    {
        $battle = DB::table('pk_battles')->join('live_rooms', 'live_rooms.id', '=', 'pk_battles.room_id')
            ->join('users AS creator', 'creator.id', '=', 'pk_battles.created_by')
            ->leftJoin('users AS winner', 'winner.id', '=', 'pk_battles.winner_user_id')
            ->where('pk_battles.id', $battleId)
            ->select(['pk_battles.*', 'live_rooms.title AS room_title', 'creator.username AS creator_username', 'winner.username AS winner_username'])
            ->first();
        abort_unless($battle !== null, 404);

        $participants = DB::table('pk_participants')->join('users', 'users.id', '=', 'pk_participants.user_id')
            ->leftJoin('pk_scores', static function ($join): void {
                $join->on('pk_scores.battle_id', '=', 'pk_participants.battle_id')->on('pk_scores.user_id', '=', 'pk_participants.user_id');
            })->where('pk_participants.battle_id', $battleId)->orderBy('pk_participants.side_number')->orderByDesc('pk_scores.score')
            ->select([
                'pk_participants.user_id', 'pk_participants.room_id', 'pk_participants.side_number', 'pk_participants.joined_at',
                'users.username', 'pk_scores.score', 'pk_scores.gift_coin_value', 'pk_scores.updated_at AS score_updated_at',
            ])->get();
        $events = DB::table('pk_events')->leftJoin('users', 'users.id', '=', 'pk_events.actor_user_id')
            ->where('pk_events.battle_id', $battleId)->orderByDesc('pk_events.id')
            ->select(['pk_events.id', 'pk_events.event_type', 'pk_events.score_delta', 'pk_events.payload', 'pk_events.occurred_at', 'users.username'])
            ->paginate(25)->withQueryString();
        $rewards = DB::table('pk_rewards')->join('users', 'users.id', '=', 'pk_rewards.user_id')
            ->where('pk_rewards.battle_id', $battleId)->orderByDesc('pk_rewards.id')
            ->get(['pk_rewards.id', 'pk_rewards.reward_type', 'pk_rewards.reward_amount', 'pk_rewards.granted_at', 'users.username']);

        return view('admin.pk-battles.show', compact('battle', 'participants', 'events', 'rewards'));
    }

    public function cancel(Request $request, int $battleId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $battleId, $data, $auditLogger): void {
            $battle = DB::table('pk_battles')->where('id', $battleId)->lockForUpdate()->first();
            abort_unless($battle !== null, 404);
            abort_unless(in_array($battle->status, ['pending', 'active'], true), 409, 'Only a pending or active battle can be cancelled.');
            $now = now('UTC');
            DB::table('pk_battles')->where('id', $battleId)->update(['status' => 'cancelled', 'ends_at' => $now]);
            DB::table('pk_events')->insert([
                'battle_id' => $battleId, 'actor_user_id' => null, 'event_type' => 'admin_cancelled', 'score_delta' => 0,
                'payload' => json_encode(['admin_user_id' => $request->user('admin')->id, 'reason' => $data['reason']], JSON_THROW_ON_ERROR),
                'occurred_at' => $now,
            ]);
            DB::table('moderation_actions')->insert([
                'admin_user_id' => $request->user('admin')->id, 'report_id' => null, 'target_type' => 'pk_battle',
                'target_id' => $battleId, 'action_type' => 'pk_battle_cancelled', 'reason' => $data['reason'],
                'duration_seconds' => null, 'metadata' => null, 'created_at' => $now,
            ]);
            $auditLogger->record($request->user('admin'), 'pk_battles.cancelled', 'pk_battle', $battleId,
                ['status' => $battle->status], ['status' => 'cancelled', 'reason' => $data['reason']]);
        }, 3);

        return back()->with('status', 'PK battle cancelled and moderation/audit events recorded.');
    }
}
