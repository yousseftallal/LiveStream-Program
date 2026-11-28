<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class HomeBannerController extends Controller
{
    public function index(): View
    {
        $banners = DB::table('banners')
            ->where('placement', 'explore')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(24);

        return view('admin.home-banners.index', compact('banners'));
    }

    public function store(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $admin = $request->user('admin');
        abort_unless($admin instanceof AdminUser, 403);

        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'images' => ['required', 'array', 'min:1', 'max:12'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'locale_code' => ['required', 'string', Rule::in(['*', 'ar', 'en'])],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'status' => ['required', Rule::in(['draft', 'published'])],
        ]);

        $storedPaths = [];

        try {
            $images = [];
            foreach ($request->file('images', []) as $index => $image) {
                $path = $image->store('banners/explore', 'public');
                if (! is_string($path)) {
                    throw new RuntimeException('A home banner image could not be stored.');
                }
                $storedPaths[] = $path;
                $title = trim((string) ($data['title'] ?? ''));
                if ($title === '') {
                    $title = mb_substr(pathinfo($image->getClientOriginalName(), PATHINFO_FILENAME), 0, 160);
                }

                $images[] = [
                    'title' => $title,
                    'image_url' => Storage::disk('public')->url($path),
                    'sort_order' => min(65535, (int) $data['sort_order'] + $index),
                ];
            }

            DB::transaction(function () use ($admin, $auditLogger, $data, $images): void {
                foreach ($images as $image) {
                    $bannerId = DB::table('banners')->insertGetId([
                        'title' => $image['title'],
                        'image_url' => $image['image_url'],
                        'target_url' => null,
                        'placement' => 'explore',
                        'locale_code' => $data['locale_code'],
                        'sort_order' => $image['sort_order'],
                        'status' => $data['status'],
                        'starts_at' => null,
                        'ends_at' => null,
                        'created_by' => $admin->getKey(),
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]);

                    $auditLogger->record($admin, 'home_banners.created', 'banner', $bannerId, null, [
                        'title' => $image['title'],
                        'image_url' => $image['image_url'],
                        'locale_code' => $data['locale_code'],
                        'status' => $data['status'],
                    ]);
                }
            }, 3);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);
            throw $exception;
        }

        return redirect()->route('admin.home-banners.index')
            ->with('status', count($images).' home banner(s) saved.');
    }

    public function update(Request $request, int $bannerId, AuditLogger $auditLogger): RedirectResponse
    {
        $admin = $request->user('admin');
        abort_unless($admin instanceof AdminUser, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'locale_code' => ['required', 'string', Rule::in(['*', 'ar', 'en'])],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'status' => ['required', Rule::in(['draft', 'published', 'archived'])],
        ]);

        $existing = DB::table('banners')
            ->where('placement', 'explore')
            ->where('id', $bannerId)
            ->first();
        abort_unless($existing !== null, 404);

        $imagePath = $request->file('image')?->store('banners/explore', 'public');
        if ($request->hasFile('image') && ! is_string($imagePath)) {
            throw new RuntimeException('The home banner image could not be stored.');
        }

        $imageUrl = is_string($imagePath)
            ? Storage::disk('public')->url($imagePath)
            : $existing->image_url;

        try {
            DB::transaction(function () use ($admin, $auditLogger, $bannerId, $data, $imageUrl): void {
                $banner = DB::table('banners')
                    ->where('placement', 'explore')
                    ->where('id', $bannerId)
                    ->lockForUpdate()
                    ->first();
                abort_unless($banner !== null, 404);

                DB::table('banners')->where('id', $bannerId)->update([
                    'title' => $data['title'],
                    'image_url' => $imageUrl,
                    'locale_code' => $data['locale_code'],
                    'sort_order' => $data['sort_order'],
                    'status' => $data['status'],
                    'updated_at' => now('UTC'),
                ]);

                $auditLogger->record($admin, 'home_banners.updated', 'banner', $bannerId, [
                    'title' => $banner->title,
                    'image_url' => $banner->image_url,
                    'locale_code' => $banner->locale_code,
                    'sort_order' => $banner->sort_order,
                    'status' => $banner->status,
                ], [
                    'title' => $data['title'],
                    'image_url' => $imageUrl,
                    'locale_code' => $data['locale_code'],
                    'sort_order' => $data['sort_order'],
                    'status' => $data['status'],
                ]);
            }, 3);
        } catch (Throwable $exception) {
            if (is_string($imagePath)) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $exception;
        }

        if (is_string($imagePath)) {
            $previousImagePath = $this->storedImagePath($existing->image_url);
            if ($previousImagePath !== null) {
                Storage::disk('public')->delete($previousImagePath);
            }
        }

        return redirect()->route('admin.home-banners.index')->with('status', 'Home banner updated.');
    }

    private function storedImagePath(string $imageUrl): ?string
    {
        $publicUrl = rtrim((string) config('filesystems.disks.public.url'), '/');
        if ($publicUrl === '' || ! str_starts_with($imageUrl, $publicUrl.'/')) {
            return null;
        }

        return substr($imageUrl, strlen($publicUrl) + 1);
    }
}
