<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('username', 32)->unique();
            $table->string('email', 254)->nullable()->unique();
            $table->string('phone_e164', 20)->nullable()->unique();
            $table->string('password_hash');
            $table->string('account_status', 24)->default('active');
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamp('registered_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('user_profiles', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->primary();
            $table->string('display_name', 80);
            $table->string('bio', 500)->nullable();
            $table->string('avatar_url', 2048)->nullable();
            $table->string('cover_url', 2048)->nullable();
            $table->string('gender', 24)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('region', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('profile_visibility', 16)->default('public');
            $table->timestamps();
        });

        Schema::create('wallets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('account_code', 64)->nullable();
            $table->string('wallet_type', 24);
            $table->string('unit_code', 12)->default('COIN');
            $table->unsignedBigInteger('available_balance')->default(0);
            $table->unsignedBigInteger('held_balance')->default(0);
            $table->unsignedBigInteger('version')->default(0);
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('wallets');
        Schema::dropIfExists('user_profiles');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_registration_creates_a_user_profile_zero_balance_wallet_and_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'username' => 'host_one',
            'display_name' => 'Host One',
            'email' => 'host@example.test',
            'password' => 'StrongPass1234',
            'password_confirmation' => 'StrongPass1234',
            'device_name' => 'test-device',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.username', 'host_one')
            ->assertJsonPath('data.user.display_name', 'Host One')
            ->assertJsonPath('data.token_type', 'Bearer');

        $this->assertDatabaseHas('wallets', ['user_id' => 1, 'wallet_type' => 'coins', 'available_balance' => 0]);
        $this->assertDatabaseHas('user_profiles', ['user_id' => 1, 'display_name' => 'Host One']);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_login_and_logout_issue_and_revoke_a_sanctum_token(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'username' => 'viewer_one',
            'display_name' => 'Viewer One',
            'email' => 'viewer@example.test',
            'password' => 'StrongPass1234',
            'password_confirmation' => 'StrongPass1234',
        ])->assertCreated();

        $login = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'viewer@example.test',
            'password' => 'StrongPass1234',
        ])->assertOk()->assertJsonPath('success', true);

        $token = $login->json('data.access_token');
        $this->assertIsString($token);

        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.username', 'viewer_one');
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }
}
