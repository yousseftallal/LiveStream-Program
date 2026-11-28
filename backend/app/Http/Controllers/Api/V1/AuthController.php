<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = DB::transaction(function () use ($data): User {
            $user = User::query()->create([
                'username' => $data['username'],
                'email' => strtolower($data['email']),
                'password_hash' => $data['password'],
                'account_status' => 'active',
                'registered_at' => now('UTC'),
            ]);

            $user->profile()->create([
                'display_name' => $data['display_name'],
                'birth_date' => $data['birth_date'] ?? null,
                'country_code' => isset($data['country_code']) ? strtoupper($data['country_code']) : null,
                'gender' => $data['gender'] ?? null,
            ]);
            DB::table('wallets')->insert([
                'user_id' => $user->getKey(), 'account_code' => null, 'wallet_type' => 'coins', 'unit_code' => 'COIN',
                'available_balance' => 0, 'held_balance' => 0, 'version' => 0, 'status' => 'active',
                'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);

            return $user;
        });

        $token = $user->createToken($request->string('device_name')->toString() ?: 'mobile', ['*'])->plainTextToken;

        return ApiResponse::success([
            'user' => new UserResource($user->load('profile')),
            'access_token' => $token,
            'token_type' => 'Bearer',
        ], 'Account created', 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $identifier = trim($request->string('identifier')->toString());
        $user = User::query()->where(static function ($query) use ($identifier): void {
            $query->where('email', strtolower($identifier))->orWhere('username', $identifier)->orWhere('phone_e164', $identifier);
        })->first();

        if ($user === null || ! Hash::check($request->string('password')->toString(), $user->password_hash) || $user->account_status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'The supplied credentials are invalid or the account is unavailable.',
                'errors' => (object) [],
            ], 401);
        }

        $user->forceFill(['last_active_at' => now('UTC')])->save();
        $token = $user->createToken($request->string('device_name')->toString() ?: 'mobile', ['*'])->plainTextToken;

        return ApiResponse::success([
            'user' => new UserResource($user->load('profile')),
            'access_token' => $token,
            'token_type' => 'Bearer',
        ], 'Signed in');
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(new UserResource($request->user()->load('profile')));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return ApiResponse::success(null, 'Signed out');
    }
}
