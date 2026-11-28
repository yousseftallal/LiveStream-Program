<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\AdminTotpService;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Throwable;

class SecurityController extends Controller
{
    public function index(Request $request): View|Response
    {
        /** @var AdminUser $admin */
        $admin = $request->user('admin');
        $mfaEnabled = is_string($admin->mfa_secret_encrypted) && $admin->mfa_secret_encrypted !== '';

        $remainingRecoveryCodes = $mfaEnabled
            ? DB::table('admin_mfa_recovery_codes')->where('admin_user_id', $admin->getKey())->whereNull('used_at')->count()
            : 0;

        return response()->view('admin.security.index', compact('mfaEnabled', 'remainingRecoveryCodes'))
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }

    public function beginMfa(Request $request, AdminTotpService $totp): View|RedirectResponse|Response
    {
        $data = $request->validate(['current_password' => ['required', 'string', 'max:255']]);
        /** @var AdminUser $admin */
        $admin = $request->user('admin');
        abort_if(is_string($admin->mfa_secret_encrypted) && $admin->mfa_secret_encrypted !== '', 409, 'Multi-factor authentication is already enabled.');
        if (! Hash::check($data['current_password'], $admin->password_hash)) {
            return back()->withErrors(['current_password' => 'The current password is incorrect.']);
        }

        $secret = $totp->generateSecret();
        $request->session()->put('admin_mfa_setup', ['secret' => $secret, 'expires_at' => now('UTC')->addMinutes(10)->timestamp]);

        return response()->view('admin.security.setup', [
            'secret' => $secret,
            'provisioningUri' => $totp->provisioningUri($secret, $admin->email, (string) config('app.name')),
        ])->withHeaders([
            'Cache-Control' => 'private, no-store', 'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function enableMfa(Request $request, AdminTotpService $totp, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:255'], 'code' => ['required', 'digits:6'],
        ]);
        $setup = $request->session()->get('admin_mfa_setup');
        if (! is_array($setup) || (int) ($setup['expires_at'] ?? 0) <= now('UTC')->timestamp || ! is_string($setup['secret'] ?? null)) {
            $request->session()->forget('admin_mfa_setup');

            return redirect()->route('admin.security.index')->withErrors(['code' => 'Start the setup again; the pending secret expired.']);
        }
        /** @var AdminUser $authenticatedAdmin */
        $authenticatedAdmin = $request->user('admin');
        $recoveryCodes = $totp->generateRecoveryCodes();
        DB::transaction(function () use ($authenticatedAdmin, $auditLogger, $data, $setup, $totp, $recoveryCodes): void {
            $admin = AdminUser::query()->whereKey($authenticatedAdmin->getKey())->lockForUpdate()->firstOrFail();
            abort_if(is_string($admin->mfa_secret_encrypted) && $admin->mfa_secret_encrypted !== '', 409, 'Multi-factor authentication is already enabled.');
            abort_unless(Hash::check($data['current_password'], $admin->password_hash), 422, 'The current password is incorrect.');
            abort_unless($totp->verify($setup['secret'], $data['code'], now('UTC')->timestamp)
                && $totp->claimCodeOnce((int) $admin->getKey(), $data['code']), 422, 'The authenticator code is invalid, expired, or already used.');
            $enabledAt = now('UTC');
            DB::table('admin_users')->where('id', $admin->getKey())->update([
                'mfa_secret_encrypted' => Crypt::encryptString($setup['secret']), 'updated_at' => $enabledAt,
            ]);
            $totp->storeRecoveryCodes((int) $admin->getKey(), $recoveryCodes);
            $auditLogger->record($admin, 'admin.mfa_enabled', 'admin_user', (int) $admin->getKey(), null, [
                'enabled_at' => $enabledAt->toISOString(),
                'recovery_code_count' => count($recoveryCodes),
            ]);
        });
        $request->session()->forget('admin_mfa_setup');
        $request->session()->regenerate();

        return redirect()->route('admin.security.index')->with('status', 'Authenticator verification is enabled for your next admin sign-in.')
            ->with('admin_mfa_recovery_codes', $recoveryCodes);
    }

    public function regenerateRecoveryCodes(Request $request, AdminTotpService $totp, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'min:6', 'max:20'],
        ]);
        /** @var AdminUser $authenticatedAdmin */
        $authenticatedAdmin = $request->user('admin');
        $recoveryCodes = $totp->generateRecoveryCodes();

        DB::transaction(function () use ($authenticatedAdmin, $auditLogger, $data, $totp, $recoveryCodes): void {
            $admin = AdminUser::query()->whereKey($authenticatedAdmin->getKey())->lockForUpdate()->firstOrFail();
            abort_unless(Hash::check($data['current_password'], $admin->password_hash), 422, 'The current password is incorrect.');
            abort_unless(is_string($admin->mfa_secret_encrypted) && $admin->mfa_secret_encrypted !== '', 409, 'Authenticator verification is not enabled.');
            try {
                $secret = Crypt::decryptString($admin->mfa_secret_encrypted);
            } catch (Throwable) {
                abort(409, 'The stored authenticator secret is unreadable. Contact an administrator to recover this account.');
            }
            abort_unless($totp->verify($secret, $data['code'], now('UTC')->timestamp)
                && $totp->claimCodeOnce((int) $admin->getKey(), $data['code']), 422, 'The authenticator code is invalid, expired, or already used.');
            $totp->storeRecoveryCodes((int) $admin->getKey(), $recoveryCodes);
            $auditLogger->record($admin, 'admin.mfa_recovery_codes_regenerated', 'admin_user', (int) $admin->getKey(), null, [
                'recovery_code_count' => count($recoveryCodes),
            ]);
        });

        return back()->with('status', 'New recovery codes generated. Previously issued codes no longer work.')
            ->with('admin_mfa_recovery_codes', $recoveryCodes);
    }

    public function disableMfa(Request $request, AdminTotpService $totp, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:255'], 'code' => ['required', 'digits:6'],
        ]);
        /** @var AdminUser $authenticatedAdmin */
        $authenticatedAdmin = $request->user('admin');
        DB::transaction(function () use ($authenticatedAdmin, $auditLogger, $data, $totp): void {
            $admin = AdminUser::query()->whereKey($authenticatedAdmin->getKey())->lockForUpdate()->firstOrFail();
            abort_unless(Hash::check($data['current_password'], $admin->password_hash), 422, 'The current password is incorrect.');
            abort_unless(is_string($admin->mfa_secret_encrypted) && $admin->mfa_secret_encrypted !== '', 409, 'Multi-factor authentication is not enabled.');
            try {
                $secret = Crypt::decryptString($admin->mfa_secret_encrypted);
            } catch (Throwable) {
                abort(409, 'The stored authenticator secret is unreadable. Contact an administrator to recover this account.');
            }
            abort_unless($totp->verify($secret, $data['code'], now('UTC')->timestamp)
                && $totp->claimCodeOnce((int) $admin->getKey(), $data['code']), 422, 'The authenticator code is invalid, expired, or already used.');
            DB::table('admin_users')->where('id', $admin->getKey())->update([
                'mfa_secret_encrypted' => null, 'updated_at' => now('UTC'),
            ]);
            DB::table('admin_mfa_recovery_codes')->where('admin_user_id', $admin->getKey())->delete();
            $auditLogger->record($admin, 'admin.mfa_disabled', 'admin_user', (int) $admin->getKey());
        });

        return back()->with('status', 'Authenticator verification has been disabled for your admin account.');
    }
}
