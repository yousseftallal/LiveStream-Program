<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PostPollController extends Controller
{
    public function vote(Request $request, int $pollId): JsonResponse
    {
        $data = $request->validate(['option_ids' => ['required', 'array', 'min:1', 'max:6'], 'option_ids.*' => ['required', 'integer', 'distinct']]);
        $result = DB::transaction(function () use ($request, $pollId, $data): array {
            $poll = DB::table('post_polls')->where('id', $pollId)->lockForUpdate()->first();
            abort_unless($poll !== null, 404);
            abort_if($poll->status !== 'open' || ($poll->closes_at !== null && now('UTC')->greaterThan($poll->closes_at)), 422, 'This poll is closed.');
            abort_if(! $poll->allows_multiple && count($data['option_ids']) !== 1, 422, 'Choose one option for this poll.');
            $validCount = DB::table('post_poll_options')->where('poll_id', $pollId)->whereIn('id', $data['option_ids'])->count();
            abort_unless($validCount === count(array_unique($data['option_ids'])), 422, 'One or more options do not belong to this poll.');

            if (! $poll->allows_multiple) {
                DB::table('post_poll_votes')->where('poll_id', $pollId)->where('user_id', $request->user()->id)->delete();
            }

            foreach ($data['option_ids'] as $optionId) {
                DB::table('post_poll_votes')->insertOrIgnore([
                    'poll_id' => $pollId, 'option_id' => $optionId, 'user_id' => $request->user()->id, 'created_at' => now('UTC'),
                ]);
            }

            return DB::table('post_poll_options')->leftJoin('post_poll_votes', 'post_poll_votes.option_id', '=', 'post_poll_options.id')
                ->where('post_poll_options.poll_id', $pollId)
                ->groupBy('post_poll_options.id', 'post_poll_options.option_text', 'post_poll_options.sort_order')
                ->orderBy('post_poll_options.sort_order')
                ->get(['post_poll_options.id', 'post_poll_options.option_text', DB::raw('COUNT(post_poll_votes.id) AS votes')])
                ->map(static fn (object $option): array => ['id' => $option->id, 'text' => $option->option_text, 'votes' => (int) $option->votes])
                ->all();
        }, 3);

        return ApiResponse::success(['options' => $result], 'Vote recorded');
    }
}
