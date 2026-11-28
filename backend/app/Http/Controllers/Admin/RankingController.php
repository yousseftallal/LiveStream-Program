<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RankingController extends Controller
{
    public function index(): View
    {
        $levels = DB::table('user_levels')->orderBy('level_number')->paginate(50, ['*'], 'levels_page');
        $rewards = DB::table('level_rewards')->join('user_levels', 'user_levels.id', '=', 'level_rewards.user_level_id')
            ->orderBy('user_levels.level_number')->orderBy('level_rewards.id')
            ->get(['level_rewards.*', 'user_levels.level_number', 'user_levels.name AS level_name']);
        $snapshot = DB::table('ranking_snapshots')->orderByDesc('period_end')->orderByDesc('id')->first();
        $rankingEntries = $snapshot === null ? collect() : DB::table('ranking_entries')->join('users', 'users.id', '=', 'ranking_entries.user_id')
            ->where('ranking_entries.ranking_snapshot_id', $snapshot->id)->orderBy('ranking_entries.rank_position')->limit(100)
            ->get(['ranking_entries.*', 'users.username']);
        $experience = DB::table('user_experience')->join('users', 'users.id', '=', 'user_experience.user_id')
            ->orderByDesc('user_experience.id')->limit(30)
            ->get(['user_experience.*', 'users.username']);

        return view('admin.rankings.index', compact('levels', 'rewards', 'snapshot', 'rankingEntries', 'experience'));
    }

    public function storeLevel(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'level_number' => ['required', 'integer', 'min:1', 'max:10000', Rule::unique('user_levels', 'level_number')],
            'name' => ['required', 'string', 'max:80'], 'minimum_experience' => ['required', 'integer', 'min:0'],
        ]);
        $id = DB::transaction(function () use ($request, $data, $auditLogger): int {
            abort_if(DB::table('user_levels')->where('minimum_experience', $data['minimum_experience'])->exists(), 422,
                'Another level already has this experience threshold.');
            $id = (int) DB::table('user_levels')->insertGetId([
                'level_number' => $data['level_number'], 'name' => trim($data['name']),
                'minimum_experience' => $data['minimum_experience'], 'created_at' => now('UTC'),
            ]);
            $auditLogger->record($request->user('admin'), 'rankings.level_created', 'user_level', $id, null, $data);

            return $id;
        }, 3);

        return back()->with('status', 'User level created. Experience awarding rules still depend on backend event sources.');
    }

    public function updateLevel(Request $request, int $levelId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'level_number' => ['required', 'integer', 'min:1', 'max:10000', Rule::unique('user_levels', 'level_number')->ignore($levelId)],
            'name' => ['required', 'string', 'max:80'], 'minimum_experience' => ['required', 'integer', 'min:0'],
        ]);
        DB::transaction(function () use ($request, $levelId, $data, $auditLogger): void {
            $level = DB::table('user_levels')->where('id', $levelId)->lockForUpdate()->first();
            abort_unless($level !== null, 404);
            abort_if(DB::table('user_levels')->where('minimum_experience', $data['minimum_experience'])->where('id', '!=', $levelId)->exists(), 422,
                'Another level already has this experience threshold.');
            DB::table('user_levels')->where('id', $levelId)->update([
                'level_number' => $data['level_number'], 'name' => trim($data['name']), 'minimum_experience' => $data['minimum_experience'],
            ]);
            $auditLogger->record($request->user('admin'), 'rankings.level_updated', 'user_level', $levelId,
                ['level_number' => $level->level_number, 'name' => $level->name, 'minimum_experience' => $level->minimum_experience], $data);
        }, 3);

        return back()->with('status', 'Level threshold updated. Existing experience entries were not changed.');
    }

    public function storeReward(Request $request, int $levelId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'reward_type' => ['required', Rule::in(['badge', 'frame', 'title', 'gift', 'coins', 'experience'])],
            'reward_code' => ['required', 'string', 'max:80'], 'reward_quantity' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);
        $rewardId = DB::transaction(function () use ($request, $levelId, $data, $auditLogger): int {
            abort_unless(DB::table('user_levels')->where('id', $levelId)->lockForUpdate()->exists(), 404);
            $rewardId = (int) DB::table('level_rewards')->insertGetId([
                'user_level_id' => $levelId, 'reward_type' => $data['reward_type'], 'reward_code' => $data['reward_code'],
                'reward_quantity' => $data['reward_quantity'], 'created_at' => now('UTC'),
            ]);
            $auditLogger->record($request->user('admin'), 'rankings.reward_created', 'level_reward', $rewardId, null,
                ['user_level_id' => $levelId] + $data);

            return $rewardId;
        }, 3);

        return back()->with('status', 'Level reward created.');
    }

    public function destroyReward(Request $request, int $levelId, int $rewardId, AuditLogger $auditLogger): RedirectResponse
    {
        DB::transaction(function () use ($request, $levelId, $rewardId, $auditLogger): void {
            $reward = DB::table('level_rewards')->where('id', $rewardId)->where('user_level_id', $levelId)->lockForUpdate()->first();
            abort_unless($reward !== null, 404);
            DB::table('level_rewards')->where('id', $rewardId)->delete();
            $auditLogger->record($request->user('admin'), 'rankings.reward_deleted', 'level_reward', $rewardId,
                ['user_level_id' => $levelId, 'reward_type' => $reward->reward_type, 'reward_code' => $reward->reward_code], null);
        }, 3);

        return back()->with('status', 'Level reward removed from future level configuration.');
    }
}
