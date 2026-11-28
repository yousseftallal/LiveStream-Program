<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\AuditLogger;
use App\Services\FeatureFlags;
use App\Services\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class SettingsController extends Controller
{
    public function index(PlatformSettings $settings, FeatureFlags $features): View
    {
        $values = [
            'agency_commission_bps' => $settings->agencyCommissionBps(),
            'withdrawal_fiat_per_coin' => $settings->withdrawalFiatPerCoin() ?? '',
            'withdrawal_currency_code' => $settings->withdrawalCurrencyCode(),
            'payment_gateway' => config('payment.gateway'),
            'streaming_mode' => config('streaming.mode'),
            'fcm_configured' => is_string(config('fcm.service_account_json')) && is_file(config('fcm.service_account_json'))
                && is_string(config('fcm.project_id')) && config('fcm.project_id') !== '',
            'login_background_url' => $settings->get('auth.login_background_url'),
        ];
        $stored = DB::table('system_settings')->leftJoin('admin_users', 'admin_users.id', '=', 'system_settings.updated_by')
            ->where('system_settings.is_secret', false)->orderBy('system_settings.setting_key')
            ->get(['system_settings.setting_key', 'system_settings.setting_value', 'system_settings.description',
                'system_settings.updated_at', 'admin_users.name AS updated_by_name']);

        $featureFlags = $features->all();
        $featureDescriptions = [
            'gifts' => 'Gift catalog and gift sending.',
            'live_rooms' => 'Live room discovery, creation, starting and joining.',
            'recharge' => 'Recharge package listing and new recharge orders; signed webhooks still settle existing orders.',
            'short_videos' => 'Short-video feed, uploads, playback, and interactions.',
        ];

        return view('admin.settings.index', compact('values', 'stored', 'featureFlags', 'featureDescriptions'));
    }

    public function update(Request $request, PlatformSettings $settings, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'agency_commission_bps' => ['required', 'integer', 'min:0', 'max:10000'],
            'withdrawal_fiat_per_coin' => ['nullable', 'regex:/^\d{1,6}(?:\.\d{1,8})?$/'],
            'withdrawal_currency_code' => ['required', 'regex:/^[A-Z]{3}$/'],
        ]);
        abort_if(isset($data['withdrawal_fiat_per_coin']) && preg_match('/^0+(?:\.0+)?$/', $data['withdrawal_fiat_per_coin']) === 1,
            422, 'A withdrawal quote must be greater than zero, or left blank to disable new withdrawals.');
        $admin = $request->user('admin');
        $before = [
            'agency_commission_bps' => $settings->agencyCommissionBps(),
            'withdrawal_fiat_per_coin' => $settings->withdrawalFiatPerCoin(),
            'withdrawal_currency_code' => $settings->withdrawalCurrencyCode(),
        ];
        $after = [
            'agency_commission_bps' => (int) $data['agency_commission_bps'],
            'withdrawal_fiat_per_coin' => ($data['withdrawal_fiat_per_coin'] ?? '') === '' ? null : $data['withdrawal_fiat_per_coin'],
            'withdrawal_currency_code' => strtoupper($data['withdrawal_currency_code']),
        ];

        DB::transaction(function () use ($settings, $admin, $auditLogger, $before, $after): void {
            $settings->set('wallet.agency_commission_bps', $after['agency_commission_bps'],
                'Share of the host gift pool allocated to the approved agency, in basis points.', $admin);
            $settings->set('wallet.withdrawal_fiat_per_coin', $after['withdrawal_fiat_per_coin'],
                'Approved fiat amount per COIN used to snapshot future host withdrawal requests.', $admin);
            $settings->set('wallet.withdrawal_currency_code', $after['withdrawal_currency_code'],
                'ISO 4217 currency used for future withdrawal quotes.', $admin);
            $auditLogger->record($admin, 'system_settings.updated', 'system_settings', null, $before, $after);
        }, 3);

        return back()->with('status', 'Financial platform settings updated and audited. Existing withdrawal quotes are unchanged.');
    }

    public function updateFeatures(Request $request, FeatureFlags $features, PlatformSettings $settings, AuditLogger $auditLogger): RedirectResponse
    {
        $featureNames = array_keys(FeatureFlags::DEFAULTS);
        $data = $request->validate(collect($featureNames)->mapWithKeys(static fn (string $name): array => [
            'feature_'.$name => ['required', 'boolean'],
        ])->all());
        $before = $features->all();
        $after = [];
        $admin = $request->user('admin');
        DB::transaction(function () use ($featureNames, $data, $before, &$after, $admin, $settings, $auditLogger): void {
            foreach ($featureNames as $name) {
                $enabled = (bool) $data['feature_'.$name];
                $after[$name] = $enabled;
                $settings->set('features.'.$name, $enabled, 'Enable or disable the '.$name.' feature for new and user-facing requests.', $admin);
            }
            $auditLogger->record($admin, 'system_features.updated', 'system_settings', null, $before, $after);
        }, 3);

        return back()->with('status', 'Feature availability updated and audited.');
    }

    public function updateLoginBackground(Request $request, PlatformSettings $settings, AuditLogger $auditLogger): RedirectResponse
    {
        $admin = $request->user('admin');
        abort_unless($admin instanceof AdminUser, 403);

        $data = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $imagePath = $request->file('image')?->store('auth/login-backgrounds', 'public');
        if (! is_string($imagePath)) {
            throw new RuntimeException('The login background image could not be stored.');
        }

        $imageUrl = Storage::disk('public')->url($imagePath);
        $previousImageUrl = $settings->get('auth.login_background_url');

        try {
            DB::transaction(function () use ($admin, $auditLogger, $imageUrl, $previousImageUrl, $settings): void {
                $settings->set(
                    'auth.login_background_url',
                    $imageUrl,
                    'Public image used as the mobile app login background.',
                    $admin,
                );
                $auditLogger->record($admin, 'auth.login_background.updated', 'system_settings', null, [
                    'login_background_url' => $previousImageUrl,
                ], [
                    'login_background_url' => $imageUrl,
                ]);
            }, 3);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($imagePath);
            throw $exception;
        }

        if (is_string($previousImageUrl)) {
            $previousImagePath = $this->storedPublicImagePath($previousImageUrl);
            if ($previousImagePath !== null && $previousImagePath !== $imagePath) {
                Storage::disk('public')->delete($previousImagePath);
            }
        }

        return back()->with('status', 'Login background updated and audited.');
    }

    private function storedPublicImagePath(string $imageUrl): ?string
    {
        $publicUrl = rtrim((string) config('filesystems.disks.public.url'), '/');
        if ($publicUrl === '' || ! str_starts_with($imageUrl, $publicUrl.'/')) {
            return null;
        }

        return substr($imageUrl, strlen($publicUrl) + 1);
    }
}
