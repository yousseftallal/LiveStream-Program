<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiContractTest extends TestCase
{
    public function test_protected_api_returns_the_documented_unauthenticated_shape(): void
    {
        $this->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Unauthenticated.')
            ->assertJsonStructure(['success', 'message', 'errors']);
    }

    public function test_auth_validation_uses_the_documented_error_shape(): void
    {
        $this->postJson('/api/v1/auth/register', [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed')
            ->assertJsonStructure(['success', 'message', 'errors' => ['username', 'email', 'password', 'display_name']]);
    }

    public function test_payment_webhook_rejects_unsigned_requests_before_database_access(): void
    {
        $this->postJson('/api/v1/payments/webhook', ['order_id' => '01J00000000000000000000000', 'event' => 'payment.failed'])
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }
}
