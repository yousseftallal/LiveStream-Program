<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PlatformSettings;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StartupAdvertisementController extends Controller
{
    public function show(Request $request, PlatformSettings $settings): JsonResponse
    {
        $data = $request->validate([
            'locale_code' => ['sometimes', 'string', 'max:12'],
        ]);
        $localeCode = $data['locale_code'] ?? '*';
        $now = now('UTC');

        $advertisement = DB::table('banners')
            ->where('placement', 'startup')
            ->where('status', 'published')
            ->where(static function ($query) use ($now): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(static function ($query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->where(static function ($query) use ($localeCode): void {
                $query->where('locale_code', '*');
                if ($localeCode !== '*') {
                    $query->orWhere('locale_code', $localeCode);
                }
            })
            ->orderByRaw('CASE WHEN locale_code = ? THEN 0 ELSE 1 END', [$localeCode])
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->first(['id', 'title', 'image_url', 'target_url']);

        $payload = $advertisement === null ? [] : [
            'id' => (int) $advertisement->id,
            'title' => $advertisement->title,
            'image_url' => $advertisement->image_url,
            'target_url' => $advertisement->target_url,
        ];
        $loginBackgroundUrl = $settings->get('auth.login_background_url');
        if (is_string($loginBackgroundUrl) && $loginBackgroundUrl !== '') {
            $payload['login_background_url'] = $loginBackgroundUrl;
        }

        return ApiResponse::success($payload === [] ? null : $payload);
    }
}
