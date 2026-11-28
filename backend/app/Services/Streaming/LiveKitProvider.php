<?php

namespace App\Services\Streaming;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class LiveKitProvider implements StreamingProvider
{
    public function createRoom(string $roomName): void
    {
        $response = Http::timeout(8)
            ->withToken($this->serverToken(['roomCreate' => true]))
            ->post(rtrim($this->serverUrl(), '/').'/twirp/livekit.RoomService/CreateRoom', [
                'name' => $roomName,
                'emptyTimeout' => 60,
                'maxParticipants' => 5000,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('The LiveKit room service rejected the request.');
        }
    }

    public function createToken(string $roomName, string $identity, bool $canPublish): string
    {
        $now = now('UTC')->timestamp;

        return JWT::encode([
            'iss' => $this->requiredConfig('streaming.livekit.api_key'),
            'sub' => $identity,
            'nbf' => $now - 5,
            'iat' => $now,
            'exp' => $now + max(60, (int) config('streaming.token_ttl_seconds')),
            'video' => [
                'roomJoin' => true,
                'room' => $roomName,
                'canPublish' => $canPublish,
                'canSubscribe' => true,
                'canPublishData' => true,
            ],
        ], $this->requiredConfig('streaming.livekit.api_secret'), 'HS256');
    }

    public function endRoom(string $roomName): void
    {
        $response = Http::timeout(8)
            ->withToken($this->serverToken(['roomCreate' => true]))
            ->post(rtrim($this->serverUrl(), '/').'/twirp/livekit.RoomService/DeleteRoom', ['room' => $roomName]);

        if (! $response->successful() && $response->json('code') !== 'not_found') {
            throw new RuntimeException('The LiveKit room service rejected the request.');
        }
    }

    public function removeParticipant(string $roomName, string $identity): void
    {
        $response = Http::timeout(8)
            ->withToken($this->serverToken(['roomAdmin' => true], $roomName))
            ->post(rtrim($this->serverUrl(), '/').'/twirp/livekit.RoomService/RemoveParticipant', [
                'room' => $roomName,
                'identity' => $identity,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('The LiveKit room service rejected participant removal.');
        }
    }

    public function setParticipantMicrophoneMuted(string $roomName, string $identity, bool $muted): void
    {
        $baseUrl = rtrim($this->serverUrl(), '/').'/twirp/livekit.RoomService/';
        $authorization = $this->serverToken(['roomAdmin' => true], $roomName);
        $participant = Http::timeout(8)->withToken($authorization)->post($baseUrl.'GetParticipant', [
            'room' => $roomName,
            'identity' => $identity,
        ]);

        if (! $participant->successful()) {
            throw new RuntimeException('The LiveKit room service could not inspect the participant tracks.');
        }

        $tracks = $participant->json('tracks', []);
        $microphoneTrackSids = collect(is_array($tracks) ? $tracks : [])
            ->filter(static fn (mixed $track): bool => is_array($track)
                && ((strtoupper((string) ($track['type'] ?? '')) === 'AUDIO')
                    || (strtoupper((string) ($track['source'] ?? '')) === 'MICROPHONE')))
            ->pluck('sid')
            ->filter(static fn (mixed $trackSid): bool => is_string($trackSid) && $trackSid !== '')
            ->unique()
            ->values();

        if ($microphoneTrackSids->isEmpty()) {
            throw new RuntimeException('The LiveKit participant has no published microphone track to moderate.');
        }

        foreach ($microphoneTrackSids as $trackSid) {
            $response = Http::timeout(8)->withToken($authorization)->post($baseUrl.'MutePublishedTrack', [
                'room' => $roomName,
                'identity' => $identity,
                'track_sid' => $trackSid,
                'muted' => $muted,
            ]);

            if (! $response->successful()) {
                throw new RuntimeException('The LiveKit room service rejected microphone moderation.');
            }
        }
    }

    public function mode(): string
    {
        return 'livekit';
    }

    /** @param array<string, bool> $permissions */
    private function serverToken(array $permissions, ?string $roomName = null): string
    {
        $now = now('UTC')->timestamp;
        if ($roomName !== null) {
            $permissions['room'] = $roomName;
        }

        return JWT::encode([
            'iss' => $this->requiredConfig('streaming.livekit.api_key'),
            'nbf' => $now - 5,
            'iat' => $now,
            'exp' => $now + 60,
            'video' => $permissions,
        ], $this->requiredConfig('streaming.livekit.api_secret'), 'HS256');
    }

    private function serverUrl(): string
    {
        return $this->requiredConfig('streaming.livekit.url');
    }

    private function requiredConfig(string $key): string
    {
        $value = config($key);

        if (! is_string($value) || $value === '') {
            throw new RuntimeException('LiveKit credentials are not configured.');
        }

        return $value;
    }
}
