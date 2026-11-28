<?php

namespace Tests\Unit;

use App\Services\AdminTotpService;
use PHPUnit\Framework\TestCase;

class AdminTotpServiceTest extends TestCase
{
    public function test_generated_secret_produces_a_time_bound_six_digit_code(): void
    {
        $totp = new AdminTotpService;
        $secret = $totp->generateSecret();
        $timestamp = 1_800_000_000;
        $code = $totp->code($secret, $timestamp);

        $this->assertMatchesRegularExpression('/^[0-9]{6}$/D', $code);
        $this->assertTrue($totp->verify($secret, $code, $timestamp));
        $this->assertTrue($totp->verify($secret, $code, $timestamp + 25));
        $this->assertFalse($totp->verify($secret, $code, $timestamp + 120));
        $this->assertFalse($totp->verify($secret, 'invalid', $timestamp));
    }

    public function test_provisioning_uri_escapes_issuer_and_account_label(): void
    {
        $uri = (new AdminTotpService)->provisioningUri('ABC234', 'admin+ops@example.test', 'Live Platform');

        $this->assertStringStartsWith('otpauth://totp/Live%20Platform%3Aadmin%2Bops%40example.test?', $uri);
        $this->assertStringContainsString('algorithm=SHA1', $uri);
        $this->assertStringContainsString('digits=6', $uri);
        $this->assertStringContainsString('period=30', $uri);
    }
}
