<?php

namespace App\Services;

use App\Models\AdminUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PlatformSettings
{
    public function get(string $key, mixed $default = null): mixed
    {
        if (! Schema::hasTable('system_settings')) {
            return $default;
        }
        $row = DB::table('system_settings')->where('setting_key', $key)->first(['setting_value']);
        if ($row === null) {
            return $default;
        }
        $decoded = json_decode((string) $row->setting_value, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $default;
    }

    public function set(string $key, mixed $value, string $description, AdminUser $admin): void
    {
        $now = now('UTC');
        $encoded = json_encode($value, JSON_THROW_ON_ERROR);
        $existing = DB::table('system_settings')->where('setting_key', $key)->exists();
        if ($existing) {
            DB::table('system_settings')->where('setting_key', $key)->update([
                'setting_value' => $encoded, 'description' => $description, 'is_secret' => false,
                'updated_by' => $admin->id, 'updated_at' => $now,
            ]);
        } else {
            DB::table('system_settings')->insert([
                'setting_key' => $key, 'setting_value' => $encoded, 'description' => $description,
                'is_secret' => false, 'updated_by' => $admin->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function agencyCommissionBps(): int
    {
        $stored = $this->get('wallet.agency_commission_bps');
        if (is_int($stored) && $stored >= 0 && $stored <= 10000) {
            return $stored;
        }

        return (int) config('wallet.agency_commission_bps', 0);
    }

    public function withdrawalFiatPerCoin(): ?string
    {
        if (! Schema::hasTable('system_settings')) {
            $configured = config('wallet.withdrawal_fiat_per_coin');

            return is_string($configured) && $configured !== '' ? $configured : null;
        }
        $row = DB::table('system_settings')->where('setting_key', 'wallet.withdrawal_fiat_per_coin')->first(['setting_value']);
        if ($row !== null) {
            $stored = json_decode((string) $row->setting_value, true);

            return is_string($stored) && $stored !== '' ? $stored : null;
        }

        $configured = config('wallet.withdrawal_fiat_per_coin');

        return is_string($configured) ? $configured : null;
    }

    public function withdrawalCurrencyCode(): string
    {
        $stored = $this->get('wallet.withdrawal_currency_code');

        return strtoupper(is_string($stored) && $stored !== '' ? $stored : (string) config('wallet.withdrawal_currency_code', 'USD'));
    }
}
