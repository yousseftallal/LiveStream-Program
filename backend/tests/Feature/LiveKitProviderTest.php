<?php

namespace Tests\Feature;

use App\Services\Streaming\LiveKitProvider;
use Firebase\JWT\Key;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LiveKitProviderTest extends TestCase
{
    public function test_room_creation_grant_authorizes_deleting_a_room(): void
    {
        $this->configureProvider();
        Http::fake(['http://livekit.test/*' => Http::response([], 200)]);

        app(LiveKitProvider::class)->endRoom('smoke-room');

        Http::assertSent(function (Request $request): bool {
            $claims = JWT::decode($this->bearerToken($request), new Key(str_repeat('s', 32), 'HS256'));

            return str_contains($request->url(), 'RoomService/DeleteRoom')
                && ($claims->video->roomCreate ?? false) === true;
        });
    }

    public function test_ending_a_room_that_already_expired_is_idempotent(): void
    {
        $this->configureProvider();
        Http::fake(['http://livekit.test/*' => Http::response([
            'code' => 'not_found',
            'msg' => 'requested room does not exist',
        ], 404)]);

        app(LiveKitProvider::class)->endRoom('expired-room');

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'RoomService/DeleteRoom'));
    }

    public function test_room_admin_token_is_scoped_to_the_target_room_when_removing_a_participant(): void
    {
        $this->configureProvider();
        Http::fake(['http://livekit.test/*' => Http::response([], 200)]);

        app(LiveKitProvider::class)->removeParticipant('smoke-room', 'viewer-1');

        Http::assertSent(function (Request $request): bool {
            $claims = JWT::decode($this->bearerToken($request), new Key(str_repeat('s', 32), 'HS256'));

            return str_contains($request->url(), 'RoomService/RemoveParticipant')
                && ($claims->video->roomAdmin ?? false) === true
                && ($claims->video->room ?? null) === 'smoke-room';
        });
    }

    private function configureProvider(): void
    {
        config([
            'streaming.livekit.url' => 'http://livekit.test',
            'streaming.livekit.api_key' => 'test-key',
            'streaming.livekit.api_secret' => str_repeat('s', 32),
        ]);
    }

    private function bearerToken(Request $request): string
    {
        $headers = $request->header('Authorization');
        $authorization = is_array($headers) ? ($headers[0] ?? '') : (string) $headers;

        return substr($authorization, strlen('Bearer '));
    }
}
