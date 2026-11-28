<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\VerificationCodeNotification;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rules\Password;

class VerificationController extends Controller
{
    public function sendEmailVerification(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->email === null, 422, 'Add an email address before requesting email verification.');

        if ($user->email_verified_at !== null) {
            return ApiResponse::success(['verified' => true], 'Email address is already verified');
        }

        $this->issueCode($user, $user->email, 'email_verification');

        return ApiResponse::success(['delivery' => 'email', 'expires_in_seconds' => 600], 'Verification code requested');
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $verified = DB::transaction(function () use ($request, $data): bool {
            $user = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_if($user->email === null, 422, 'No email address is attached to this account.');

            if ($user->email_verified_at !== null) {
                return true;
            }

            $record = DB::table('verification_codes')->where('user_id', $user->id)->where('destination', $user->email)
                ->where('channel', 'email')->where('purpose', 'email_verification')->whereNull('consumed_at')
                ->where('attempts', '<', 5)->where('expires_at', '>', now('UTC'))->orderByDesc('id')->lockForUpdate()->first();
            if ($record === null) {
                return false;
            }

            DB::table('verification_codes')->where('id', $record->id)->increment('attempts');

            if (! hash_equals($record->code_hash, hash('sha256', $data['code'], true))) {
                return false;
            }

            $now = now('UTC');
            DB::table('verification_codes')->where('id', $record->id)->update(['consumed_at' => $now]);
            $user->forceFill(['email_verified_at' => $now])->save();

            return true;
        }, 3);

        abort_unless($verified, 422, 'The verification code is invalid or expired.');

        return ApiResponse::success(['verified' => true], 'Email address verified');
    }

    public function requestPasswordReset(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:254']]);
        $email = strtolower($data['email']);
        $user = User::query()->where('email', $email)->first();

        if ($user !== null && $user->account_status === 'active') {
            $this->issueCode($user, $email, 'password_reset');
        }

        return ApiResponse::success(['delivery' => 'email', 'expires_in_seconds' => 600], 'If the account can receive a reset code, instructions have been sent');
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
        ]);

        $reset = DB::transaction(function () use ($data): bool {
            $email = strtolower($data['email']);
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            abort_unless($user !== null && $user->account_status === 'active', 422, 'The reset code is invalid or expired.');
            $record = DB::table('verification_codes')->where('user_id', $user->id)->where('destination', $email)
                ->where('channel', 'email')->where('purpose', 'password_reset')->whereNull('consumed_at')
                ->where('attempts', '<', 5)->where('expires_at', '>', now('UTC'))->orderByDesc('id')->lockForUpdate()->first();

            if ($record === null || ! hash_equals($record->code_hash, hash('sha256', $data['code'], true))) {
                if ($record !== null) {
                    DB::table('verification_codes')->where('id', $record->id)->increment('attempts');
                }

                return false;
            }

            $now = now('UTC');
            DB::table('verification_codes')->where('id', $record->id)->update(['consumed_at' => $now]);
            $user->forceFill(['password_hash' => Hash::make($data['password'])])->save();
            DB::table('personal_access_tokens')->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->id)->delete();
            DB::table('user_sessions')->where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => $now]);

            return true;
        }, 3);

        abort_unless($reset, 422, 'The reset code is invalid or expired.');

        return ApiResponse::success(['password_reset' => true], 'Password updated; sign in with the new password');
    }

    private function issueCode(User $user, string $destination, string $purpose): void
    {
        $code = (string) random_int(100000, 999999);
        DB::table('verification_codes')->insert([
            'user_id' => $user->id, 'destination' => $destination, 'channel' => 'email', 'purpose' => $purpose,
            'code_hash' => hash('sha256', $code, true), 'attempts' => 0, 'expires_at' => now('UTC')->addMinutes(10),
            'consumed_at' => null, 'created_at' => now('UTC'),
        ]);
        Notification::route('mail', $destination)->notify((new VerificationCodeNotification($code, $purpose))->afterCommit());
    }
}
