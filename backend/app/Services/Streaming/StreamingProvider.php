<?php

namespace App\Services\Streaming;

interface StreamingProvider
{
    public function createRoom(string $roomName): void;

    public function createToken(string $roomName, string $identity, bool $canPublish): string;

    public function endRoom(string $roomName): void;

    public function removeParticipant(string $roomName, string $identity): void;

    public function setParticipantMicrophoneMuted(string $roomName, string $identity, bool $muted): void;

    public function mode(): string;
}
