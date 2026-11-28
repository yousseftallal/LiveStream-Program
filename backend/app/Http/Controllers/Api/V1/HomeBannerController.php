<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HomeBannerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'locale_code' => ['sometimes', 'string', 'max:12'],
        ]);
        $localeCode = $data['locale_code'] ?? '*';
        $now = now('UTC');

        $banners = DB::table('banners')
            ->where('placement', 'explore')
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
            ->orderBy('id')
            ->limit(20)
            ->get(['id', 'title', 'image_url', 'target_url']);

        return ApiResponse::success($banners);
    }
}
