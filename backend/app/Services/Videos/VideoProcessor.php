<?php

namespace App\Services\Videos;

interface VideoProcessor
{
    /** @return array{storage_key:string,mime_type:string,byte_size:int,duration_ms:int|null,width_px:int,height_px:int,thumbnail_key:string} */
    public function process(string $disk, string $storageKey): array;
}
