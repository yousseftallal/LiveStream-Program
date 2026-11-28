<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use JsonException;

class WithdrawalMethodController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $methods = DB::table('withdrawal_methods')->where('user_id', $request->user()->id)->whereNull('deleted_at')
            ->orderByDesc('is_default')->orderByDesc('id')
            ->get(['id', 'method_type', 'provider', 'account_holder_name', 'is_default', 'status', 'verified_at', 'created_at']);

        return ApiResponse::success($methods);
    }

    /** @throws JsonException */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'method_type' => ['required', 'string', 'in:bank,mobile_money,e_wallet,paypal'],
            'provider' => ['required', 'string', 'max:64'],
            'account_holder_name' => ['required', 'string', 'max:160'],
            'account_details' => ['required', 'array', 'min:1', 'max:12'],
            'account_details.*' => ['required', 'string', 'max:160'],
            'is_default' => ['sometimes', 'boolean'],
        ]);
        $details = $data['account_details'];
        ksort($details);
        $serializedDetails = json_encode($details, JSON_THROW_ON_ERROR);
        abort_if(strlen($serializedDetails) > 1200, 422, 'Payout details are too large.');
        $fingerprint = hash('sha256', json_encode([
            'method_type' => $data['method_type'],
            'provider' => mb_strtolower(trim($data['provider'])),
            'account_details' => $details,
        ], JSON_THROW_ON_ERROR), true);

        $methodId = DB::transaction(function () use ($request, $data, $serializedDetails, $fingerprint): int {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            abort_if(DB::table('withdrawal_methods')->where('user_id', $request->user()->id)->where('details_fingerprint', $fingerprint)->exists(), 409, 'This payout account has already been submitted.');

            if ((bool) ($data['is_default'] ?? false)) {
                DB::table('withdrawal_methods')->where('user_id', $request->user()->id)->update(['is_default' => false]);
            }

            $now = now('UTC');

            return (int) DB::table('withdrawal_methods')->insertGetId([
                'user_id' => $request->user()->id,
                'method_type' => $data['method_type'],
                'provider' => trim($data['provider']),
                'account_holder_name' => trim($data['account_holder_name']),
                'account_details_encrypted' => Crypt::encryptString($serializedDetails),
                'details_fingerprint' => $fingerprint,
                'is_default' => (bool) ($data['is_default'] ?? false),
                'status' => 'pending',
                'verified_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ]);
        }, 3);
        $method = DB::table('withdrawal_methods')->where('id', $methodId)
            ->first(['id', 'method_type', 'provider', 'account_holder_name', 'is_default', 'status', 'verified_at', 'created_at']);

        return ApiResponse::success($method, 'Payout method submitted for verification', 201);
    }

    public function makeDefault(Request $request, int $methodId): JsonResponse
    {
        DB::transaction(function () use ($request, $methodId): void {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            $method = DB::table('withdrawal_methods')->where('id', $methodId)->where('user_id', $request->user()->id)
                ->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($method !== null, 404);
            abort_if(in_array($method->status, ['rejected', 'disabled'], true), 409, 'This payout method cannot be selected.');

            DB::table('withdrawal_methods')->where('user_id', $request->user()->id)->update(['is_default' => false]);
            DB::table('withdrawal_methods')->where('id', $methodId)->update(['is_default' => true, 'updated_at' => now('UTC')]);
        }, 3);

        return ApiResponse::success(['method_id' => $methodId, 'is_default' => true], 'Default payout method updated');
    }

    public function disable(Request $request, int $methodId): JsonResponse
    {
        $updated = DB::table('withdrawal_methods')->where('id', $methodId)->where('user_id', $request->user()->id)
            ->whereNull('deleted_at')->update(['status' => 'disabled', 'is_default' => false, 'deleted_at' => now('UTC'), 'updated_at' => now('UTC')]);
        abort_unless($updated === 1, 404);

        return ApiResponse::success(null, 'Payout method removed');
    }
}
