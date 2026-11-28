<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RankingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:user_level,host_gifts,weekly_gifts,monthly_gifts,pk_wins'],
            'region' => ['sometimes', 'string', 'max:12'],
        ]);
        $snapshot = DB::table('ranking_snapshots')->where('ranking_type', $data['type'])
            ->where('region_code', $data['region'] ?? 'global')->where('period_end', '>=', now('UTC'))
            ->orderByDesc('period_end')->first();
        if ($snapshot === null) {
            return ApiResponse::success(['snapshot' => null, 'entries' => []], 'No ranking data is available yet.');
        }
        $entries = DB::table('ranking_entries')->join('users', 'users.id', '=', 'ranking_entries.user_id')
            ->leftJoin('user_profiles', 'user_profiles.user_id', '=', 'users.id')
            ->where('ranking_snapshot_id', $snapshot->id)->orderBy('rank_position')->limit(100)
            ->get(['rank_position', 'score', 'metadata', 'users.id AS user_id', 'users.username', 'user_profiles.display_name', 'user_profiles.avatar_url']);

        return ApiResponse::success(['snapshot' => $snapshot, 'entries' => $entries]);
    }
}
