<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RankingApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('ranking_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->string('ranking_type');
            $table->string('region_code');
            $table->timestamp('period_end');
        });

        $user = new User;
        $user->forceFill(['id' => 1, 'username' => 'ranking-viewer']);
        Sanctum::actingAs($user);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('ranking_snapshots');
        parent::tearDown();
    }

    public function test_missing_ranking_snapshot_returns_an_empty_success_payload(): void
    {
        $this->getJson('/api/v1/rankings?type=user_level&region=global')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.snapshot', null)
            ->assertJsonPath('data.entries', []);
    }
}
