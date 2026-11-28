<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AgencyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $agencies = DB::table('agencies')
            ->leftJoin('agency_members', function ($join) use ($request): void {
                $join->on('agency_members.agency_id', '=', 'agencies.id')->where('agency_members.user_id', '=', $request->user()->id);
            })
            ->whereNull('agencies.deleted_at')
            ->where(static function ($query) use ($request): void {
                $query->where('agencies.status', 'active')
                    ->orWhere(static function ($pending) use ($request): void {
                        $pending->where('agencies.status', 'pending')->where('agencies.owner_user_id', $request->user()->id);
                    });
            })
            ->orderByRaw("CASE WHEN agencies.status = 'pending' THEN 0 ELSE 1 END")
            ->orderBy('agencies.name')
            ->paginate(min(50, max(1, $request->integer('per_page', 25))), [
                'agencies.id', 'agencies.name', 'agencies.code', 'agencies.status AS agency_status',
                'agency_members.member_role', 'agency_members.status AS membership_status',
            ]);

        return ApiResponse::success($agencies->items(), meta: ApiResponse::pagination($agencies));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha:ascii'],
            'contact_email' => ['nullable', 'email:rfc', 'max:254'],
        ]);
        $agencyId = DB::transaction(function () use ($request, $data): int {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            abort_if(DB::table('agencies')->where('owner_user_id', $request->user()->id)->whereIn('status', ['pending', 'active'])->whereNull('deleted_at')->exists(), 409, 'An active or pending agency is already connected to this account.');
            $now = now('UTC');
            $agencyId = DB::table('agencies')->insertGetId([
                'name' => $data['name'], 'code' => Str::upper(Str::random(12)), 'owner_user_id' => $request->user()->id,
                'status' => 'pending', 'country_code' => isset($data['country_code']) ? strtoupper($data['country_code']) : null,
                'contact_email' => $data['contact_email'] ?? null, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null,
            ]);
            DB::table('agency_members')->insert([
                'agency_id' => $agencyId, 'user_id' => $request->user()->id, 'member_role' => 'owner', 'status' => 'pending',
                'joined_at' => null, 'left_at' => null, 'created_at' => $now, 'updated_at' => $now,
            ]);

            return $agencyId;
        });

        return ApiResponse::success(['agency_id' => $agencyId, 'status' => 'pending'], 'Agency application submitted', 201);
    }

    public function join(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:48']]);
        $agency = DB::transaction(function () use ($request, $data): object {
            $agency = DB::table('agencies')->where('code', Str::upper($data['code']))->where('status', 'active')
                ->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($agency !== null, 404, 'Active agency not found.');
            abort_if((int) $agency->owner_user_id === (int) $request->user()->id, 422, 'Agency owners cannot apply to join their own agency.');
            $membership = DB::table('agency_members')->where('agency_id', $agency->id)->where('user_id', $request->user()->id)->lockForUpdate()->first();
            abort_if($membership !== null && in_array($membership->status, ['pending', 'active'], true), 409, 'A membership request already exists.');
            $now = now('UTC');

            if ($membership === null) {
                DB::table('agency_members')->insert([
                    'agency_id' => $agency->id, 'user_id' => $request->user()->id, 'member_role' => 'host',
                    'status' => 'pending', 'joined_at' => null, 'left_at' => null, 'created_at' => $now, 'updated_at' => $now,
                ]);
            } else {
                DB::table('agency_members')->where('id', $membership->id)->update([
                    'member_role' => 'host', 'status' => 'pending', 'joined_at' => null, 'left_at' => null, 'updated_at' => $now,
                ]);
            }

            return $agency;
        }, 3);

        return ApiResponse::success(['agency_id' => $agency->id, 'status' => 'pending'], 'Agency membership request submitted', 201);
    }
}
