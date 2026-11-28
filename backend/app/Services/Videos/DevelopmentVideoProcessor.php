<?php

namespace App\Services\Videos;

class DevelopmentVideoProcessor implements VideoProcessor
{
    public function process(string $disk, string $storageKey): array
    {
        throw new VideoProcessorUnavailable('No video transcoder is configured.');
    }
}
