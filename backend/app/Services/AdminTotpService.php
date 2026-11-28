<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AdminTotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function generateSecret(): string
    {
        return $this->base32Encode(random_bytes(20));
    }

    public function code(string $secret, ?int $timestamp = null): string
    {
        $counter = intdiv($timestamp ?? time(), 30);
        $message = pack('N2', intdiv($counter, 4_294_967_296), $counter % 4_294_967_296);
        $hash = hash_hmac('sha1', $message, $this->base32Decode($secret), true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($binary % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    public function verify(string $secret, string $code, ?int $timestamp = null): bool
    {
        if (preg_match('/^[0-9]{6}$/D', $code) !== 1) {
            return false;
        }

        $timestamp ??= time();
        foreach ([-30, 0, 30] as $window) {
            if (hash_equals($this->code($secret, $timestamp + $window), $code)) {
                return true;
            }
        }

        return false;
    }

    public function claimCodeOnce(int $adminId, string $code): bool
    {
        return Cache::add('admin-mfa:used-code:'.$adminId.':'.hash('sha256', $code), true, 90);
    }

    /** @return list<string> */
    public function generateRecoveryCodes(int $count = 10): array
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $codes = [];
        for ($index = 0; $index < $count; $index++) {
            $code = '';
            for ($character = 0; $character < 10; $character++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $codes[] = substr($code, 0, 5).'-'.substr($code, 5);
        }

        return $codes;
    }

    public function storeRecoveryCodes(int $adminId, array $codes): void
    {
        DB::table('admin_mfa_recovery_codes')->where('admin_user_id', $adminId)->delete();
        $now = now('UTC');
        $rows = array_map(fn (string $code): array => [
            'admin_user_id' => $adminId,
            'code_hash' => $this->recoveryCodeHash($code),
            'used_at' => null,
            'created_at' => $now,
        ], $codes);
        DB::table('admin_mfa_recovery_codes')->insert($rows);
    }

    public function claimRecoveryCodeOnce(int $adminId, string $code): bool
    {
        $normalized = strtoupper(str_replace(['-', ' '], '', trim($code)));
        if (preg_match('/^[A-HJ-NP-Z2-9]{10}$/D', $normalized) !== 1) {
            return false;
        }

        return DB::table('admin_mfa_recovery_codes')
            ->where('admin_user_id', $adminId)
            ->where('code_hash', $this->recoveryCodeHash($normalized))
            ->whereNull('used_at')
            ->update(['used_at' => now('UTC')]) === 1;
    }

    private function recoveryCodeHash(string $code): string
    {
        $normalized = strtoupper(str_replace(['-', ' '], '', trim($code)));

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }

    public function provisioningUri(string $secret, string $email, string $issuer): string
    {
        $label = rawurlencode($issuer.':'.$email);

        return 'otpauth://totp/'.$label.'?'.http_build_query([
            'secret' => $secret, 'issuer' => $issuer, 'algorithm' => 'SHA1', 'digits' => 6, 'period' => 30,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    private function base32Encode(string $binary): string
    {
        $encoded = '';
        $buffer = 0;
        $bits = 0;
        for ($index = 0, $length = strlen($binary); $index < $length; $index++) {
            $buffer = ($buffer << 8) | ord($binary[$index]);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $encoded .= self::BASE32_ALPHABET[($buffer >> $bits) & 0x1F];
            }
            $buffer &= (1 << $bits) - 1;
        }
        if ($bits > 0) {
            $encoded .= self::BASE32_ALPHABET[($buffer << (5 - $bits)) & 0x1F];
        }

        return $encoded;
    }

    private function base32Decode(string $encoded): string
    {
        $encoded = strtoupper(rtrim($encoded, '='));
        $binary = '';
        $buffer = 0;
        $bits = 0;
        for ($index = 0, $length = strlen($encoded); $index < $length; $index++) {
            $value = strpos(self::BASE32_ALPHABET, $encoded[$index]);
            if ($value === false) {
                throw new InvalidArgumentException('Invalid base32 TOTP secret.');
            }
            $buffer = ($buffer << 5) | $value;
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $binary .= chr(($buffer >> $bits) & 0xFF);
                $buffer &= (1 << $bits) - 1;
            }
        }
        if ($binary === '') {
            throw new InvalidArgumentException('Invalid base32 TOTP secret.');
        }

        return $binary;
    }
}
