<?php

namespace Tests\Feature;

use Tests\TestCase;

class AdminAuthIsolationTest extends TestCase
{
    public function test_admin_login_screen_is_available_without_mobile_api_authentication(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('id="identifier"', false)
            ->assertSee('Sign in securely');
    }

    public function test_a_mobile_bearer_token_cannot_authenticate_to_admin_routes(): void
    {
        $this->withHeader('Authorization', 'Bearer an-unrelated-sanctum-token')
            ->get('/admin')
            ->assertRedirect('/admin/login');
    }
}
