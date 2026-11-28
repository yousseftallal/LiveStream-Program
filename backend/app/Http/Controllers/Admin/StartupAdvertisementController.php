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

class StartupAdvertisementController extends Controller
{
    public function index(): View
    {
        $advertisements = DB::table('banners')
            ->where('placement', 'startup')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate(20);

        return view('admin.startup-advertisements.index', compact('advertisements'));
    }

    public function store(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $admin = $request->user('admin');
        abort_unless($admin instanceof AdminUser, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'locale_code' => ['required', 'string', Rule::in(['*', 'ar', 'en'])],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'status' => ['required', Rule::in(['draft', 'published'])],
        ]);

        $imagePath = $request->file('image')?->store('banners/startup', 'public');
        if (! is_string($imagePath)) {
            throw new RuntimeException('The startup advertisement image could not be stored.');
        }

        $imageUrl = Storage::disk('public')->url($imagePath);

        try {
            DB::transaction(function () use ($admin, $auditLogger, $data, $imageUrl): void {
                $advertisementId = DB::table('banners')->insertGetId([
                    'title' => $data['title'],
                    'image_url' => $imageUrl,
                    'target_url' => null,
                    'placement' => 'startup',
                    'locale_code' => $data['locale_code'],
                    'sort_order' => $data['sort_order'],
                    'status' => $data['status'],
                    'starts_at' => null,
                    'ends_at' => null,
                    'created_by' => $admin->getKey(),
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);

                $auditLogger->record($admin, 'startup_advertisements.created', 'banner', $advertisementId, null, [
                    'title' => $data['title'],
                    'image_url' => $imageUrl,
                    'locale_code' => $data['locale_code'],
                    'status' => $data['status'],
                ]);
            }, 3);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($imagePath);
            throw $exception;
        }

        return back()->with('status', 'Startup advertisement saved.');
    }

    public function update(Request $request, int $advertisementId, AuditLogger $auditLogger): RedirectResponse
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

        $existing = DB::table('banners')->where('placement', 'startup')->where('id', $advertisementId)->first();
        abort_unless($existing !== null, 404);

        $imagePath = $request->file('image')?->store('banners/startup', 'public');
        if ($request->hasFile('image') && ! is_string($imagePath)) {
            throw new RuntimeException('The startup advertisement image could not be stored.');
        }

        $imageUrl = is_string($imagePath) ? Storage::disk('public')->url($imagePath) : $existing->image_url;

        try {
            DB::transaction(function () use ($admin, $advertisementId, $auditLogger, $data, $imageUrl): void {
                $advertisement = DB::table('banners')
                    ->where('placement', 'startup')
                    ->where('id', $advertisementId)
                    ->lockForUpdate()
                    ->first();
                abort_unless($advertisement !== null, 404);

                DB::table('banners')->where('id', $advertisementId)->update([
                    'title' => $data['title'],
                    'image_url' => $imageUrl,
                    'locale_code' => $data['locale_code'],
                    'sort_order' => $data['sort_order'],
                    'status' => $data['status'],
                    'updated_at' => now('UTC'),
                ]);

                $auditLogger->record($admin, 'startup_advertisements.updated', 'banner', $advertisementId, [
                    'title' => $advertisement->title,
                    'image_url' => $advertisement->image_url,
                    'locale_code' => $advertisement->locale_code,
                    'status' => $advertisement->status,
                ], [
                    'title' => $data['title'],
                    'image_url' => $imageUrl,
                    'locale_code' => $data['locale_code'],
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

        return back()->with('status', 'Startup advertisement updated.');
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
