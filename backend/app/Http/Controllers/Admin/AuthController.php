<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LoginRequest;
use App\Models\AdminUser;
use App\Services\AdminTotpService;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Throwable;

class AuthController extends Controller
{
    public function create(): View
    {
        return view('admin.auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $credentials = $request->safe()->only(['identifier', 'password']);
        $identifier = trim($credentials['identifier']);
        $normalizedIdentifier = mb_strtolower($identifier);
        $admin = AdminUser::query()->where('status', 'active')->where(static function ($query) use ($normalizedIdentifier): void {
            $query->whereRaw('LOWER(email) = ?', [$normalizedIdentifier])
                ->orWhereRaw('LOWER(name) = ?', [$normalizedIdentifier]);
        })->first();

        if ($admin === null || ! Hash::check($credentials['password'], $admin->password_hash)) {
            return back()->withErrors(['identifier' => 'The supplied credentials are invalid or the account is unavailable.'])->onlyInput('identifier');
        }

        if (is_string($admin->mfa_secret_encrypted) && $admin->mfa_secret_encrypted !== '') {
            $request->session()->put('admin_mfa_challenge', [
                'admin_id' => $admin->getKey(), 'expires_at' => now('UTC')->addMinutes(5)->timestamp,
            ]);
            $request->session()->regenerate();

            return redirect()->route('admin.mfa.challenge');
        }

        Auth::guard('admin')->login($admin);
        DB::table('admin_users')->where('id', $admin->getKey())->update(['last_login_at' => now('UTC')]);
        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'));
    }

    public function mfaChallenge(Request $request): View|RedirectResponse|Response
    {
        if (! $this->pendingMfaAdmin($request)) {
            $request->session()->forget('admin_mfa_challenge');

            return redirect()->route('admin.login')->withErrors(['email' => 'Sign in again to continue.']);
        }

        return response()->view('admin.auth.mfa-challenge')->withHeaders([
            'Cache-Control' => 'private, no-store', 'Pragma' => 'no-cache', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function completeMfa(Request $request, AdminTotpService $totp, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'min:6', 'max:20']]);
        $admin = $this->pendingMfaAdmin($request);
        if ($admin === null || ! is_string($admin->mfa_secret_encrypted) || $admin->mfa_secret_encrypted === '') {
            $request->session()->forget('admin_mfa_challenge');

            return redirect()->route('admin.login')->withErrors(['email' => 'Sign in again to continue.']);
        }

        try {
            $secret = Crypt::decryptString($admin->mfa_secret_encrypted);
            $validTotp = $totp->verify($secret, $data['code'], now('UTC')->timestamp)
                && $totp->claimCodeOnce((int) $admin->getKey(), $data['code']);
        } catch (Throwable) {
            $request->session()->forget('admin_mfa_challenge');

            return redirect()->route('admin.login')->withErrors(['email' => 'Multi-factor authentication needs to be reset by an administrator.']);
        }
        if (! $validTotp && ! $totp->claimRecoveryCodeOnce((int) $admin->getKey(), $data['code'])) {
            return back()->withErrors(['code' => 'The authenticator code is invalid or expired.']);
        }

        Auth::guard('admin')->login($admin);
        $request->session()->forget('admin_mfa_challenge');
        $request->session()->regenerate();
        DB::table('admin_users')->where('id', $admin->getKey())->update(['last_login_at' => now('UTC')]);
        $auditLogger->record($admin, $validTotp ? 'admin.mfa_authenticated' : 'admin.mfa_recovery_code_used', 'admin_user', (int) $admin->getKey());

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    public function editPassword(): View
    {
        return view('admin.auth.password');
    }

    public function updatePassword(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed', 'different:current_password'],
        ]);
        /** @var AdminUser $authenticatedAdmin */
        $authenticatedAdmin = $request->user('admin');

        $changed = DB::transaction(function () use ($authenticatedAdmin, $auditLogger, $data): bool {
            $admin = AdminUser::query()->whereKey($authenticatedAdmin->getKey())->lockForUpdate()->firstOrFail();
            if (! Hash::check($data['current_password'], $admin->password_hash)) {
                return false;
            }

            $changedAt = now('UTC');
            DB::table('admin_users')->where('id', $admin->getKey())->update([
                'password_hash' => Hash::make($data['password']), 'updated_at' => $changedAt,
            ]);
            $auditLogger->record($admin, 'admin.password_changed', 'admin_user', (int) $admin->getKey(), null, [
                'password_changed_at' => $changedAt->toISOString(),
            ]);

            return true;
        });

        if (! $changed) {
            return back()->withErrors(['current_password' => 'The current password is incorrect.']);
        }

        $request->session()->regenerate();

        return back()->with('status', 'Your admin password has been changed.');
    }

    private function pendingMfaAdmin(Request $request): ?AdminUser
    {
        $challenge = $request->session()->get('admin_mfa_challenge');
        if (! is_array($challenge) || (int) ($challenge['expires_at'] ?? 0) <= now('UTC')->timestamp) {
            return null;
        }

        return AdminUser::query()->whereKey((int) ($challenge['admin_id'] ?? 0))->where('status', 'active')->first();
    }
}
