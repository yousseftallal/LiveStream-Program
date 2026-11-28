<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class DeviceController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_uuid' => ['required', 'uuid'],
            'platform' => ['required', 'in:ios,android,web,other'],
            'app_version' => ['nullable', 'string', 'max:32'],
            'push_token' => ['nullable', 'string', 'max:4096'],
        ]);
        $token = $data['push_token'] ?? null;
        $tokenHash = $token === null ? null : hash('sha256', $token, true);

        DB::transaction(function () use ($request, $data, $token, $tokenHash): void {
            if ($tokenHash !== null) {
                DB::table('user_devices')->where('push_token_hash', $tokenHash)->where('user_id', '<>', $request->user()->id)
                    ->update(['push_token_encrypted' => null, 'push_token_hash' => null, 'revoked_at' => now('UTC'), 'updated_at' => now('UTC')]);
            }

            DB::table('user_devices')->updateOrInsert(
                ['user_id' => $request->user()->id, 'device_uuid' => $data['device_uuid']],
                [
                    'platform' => $data['platform'], 'app_version' => $data['app_version'] ?? null,
                    'push_token_encrypted' => $token === null ? null : Crypt::encryptString($token),
                    'push_token_hash' => $tokenHash, 'last_seen_at' => now('UTC'), 'revoked_at' => null,
                    'updated_at' => now('UTC'), 'created_at' => now('UTC'),
                ],
            );
        });

        return ApiResponse::success(['registered' => true], 'Device registered');
    }

    public function revoke(Request $request, string $deviceUuid): JsonResponse
    {
        $updated = DB::table('user_devices')->where('user_id', $request->user()->id)->where('device_uuid', $deviceUuid)->whereNull('revoked_at')->update([
            'push_token_encrypted' => null, 'push_token_hash' => null, 'revoked_at' => now('UTC'), 'updated_at' => now('UTC'),
        ]);
        abort_unless($updated > 0, 404);

        return ApiResponse::success(['revoked' => true], 'Device push registration revoked');
    }
}
