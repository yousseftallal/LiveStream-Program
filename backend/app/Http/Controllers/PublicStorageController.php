<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicStorageController extends Controller
{
    public function __invoke(string $path): StreamedResponse
    {
        $segments = explode('/', $path);

        abort_if(
            $path === ''
                || str_contains($path, "\0")
                || str_contains($path, '\\')
                || collect($segments)->contains(static fn (string $segment): bool => $segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')
                ),
            404,
        );

        $disk = Storage::disk('public');
        abort_unless($disk->exists($path), 404);

        $headers = [
            'Cache-Control' => 'public, max-age=3600, stale-while-revalidate=86400',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'apk') {
            $headers['Content-Type'] = 'application/vnd.android.package-archive';
        }

        return $disk->response($path, null, $headers);
    }
}
