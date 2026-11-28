<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicStorageTest extends TestCase
{
    public function test_android_package_download_has_the_android_mime_type(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('downloads/test.apk', 'sample package');

        $this->get('/storage/downloads/test.apk')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.android.package-archive');
    }
}
