<?php

namespace App\Services\Streaming;

class MockStreamingProvider implements StreamingProvider
{
    public function createRoom(string $roomName): void {}

    public function createToken(string $roomName, string $identity, bool $canPublish): string
    {
        return 'mock://'.rawurlencode($roomName).'/'.rawurlencode($identity).'?publish='.($canPublish ? '1' : '0');
    }

    public function endRoom(string $roomName): void {}

    public function removeParticipant(string $roomName, string $identity): void {}

    public function setParticipantMicrophoneMuted(string $roomName, string $identity, bool $muted): void {}

    public function mode(): string
    {
        return 'mock';
    }
}
