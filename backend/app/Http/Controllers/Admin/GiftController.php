<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class GiftController extends Controller
{
    public function index(): View
    {
        $gifts = DB::table('gifts')->leftJoin('gift_categories', 'gift_categories.id', '=', 'gifts.category_id')
            ->select('gifts.*', 'gift_categories.name AS category_name')
            ->orderBy('gifts.sort_order')->orderByDesc('gifts.id')->paginate(25);
        $categories = DB::table('gift_categories')->orderBy('sort_order')->get();
        $animations = DB::table('gift_animations')->orderBy('name')->get();

        return view('admin.gifts.index', compact('gifts', 'categories', 'animations'));
    }

    public function store(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:48', 'alpha_dash:ascii', 'unique:gifts,code'],
            'name' => ['required', 'string', 'max:100'],
            'icon_url' => ['required', 'url', 'max:2048'],
            'category_id' => ['nullable', 'integer', 'exists:gift_categories,id'],
            'animation_id' => ['nullable', 'integer', 'exists:gift_animations,id'],
            'price_coins' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $auditLogger, $data): void {
            $giftId = DB::table('gifts')->insertGetId([
                'category_id' => $data['category_id'] ?? null, 'animation_id' => $data['animation_id'] ?? null, 'code' => $data['code'],
                'name' => $data['name'], 'icon_url' => $data['icon_url'], 'price_coins' => $data['price_coins'],
                'is_active' => $request->boolean('is_active'), 'sort_order' => $data['sort_order'] ?? 0,
                'available_from' => null, 'available_until' => null, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            $auditLogger->record($request->user('admin'), 'gifts.created', 'gift', $giftId, null, ['code' => $data['code'], 'price_coins' => $data['price_coins']]);
        }, 3);

        return back()->with('status', 'Gift added to the catalog.');
    }

    public function update(Request $request, int $giftId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'icon_url' => ['required', 'url', 'max:2048'],
            'category_id' => ['nullable', 'integer', 'exists:gift_categories,id'],
            'animation_id' => ['nullable', 'integer', 'exists:gift_animations,id'],
            'price_coins' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'], 'is_active' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $giftId, $auditLogger, $data): void {
            $gift = DB::table('gifts')->where('id', $giftId)->lockForUpdate()->first();
            abort_unless($gift !== null, 404);
            DB::table('gifts')->where('id', $giftId)->update([
                'category_id' => $data['category_id'] ?? null, 'animation_id' => $data['animation_id'] ?? null,
                'name' => $data['name'], 'icon_url' => $data['icon_url'],
                'price_coins' => $data['price_coins'], 'sort_order' => $data['sort_order'], 'is_active' => $data['is_active'], 'updated_at' => now('UTC'),
            ]);
            $auditLogger->record($request->user('admin'), 'gifts.updated', 'gift', $giftId,
                ['name' => $gift->name, 'price_coins' => (int) $gift->price_coins, 'is_active' => (bool) $gift->is_active],
                ['name' => $data['name'], 'price_coins' => $data['price_coins'], 'is_active' => $data['is_active']]);
        }, 3);

        return back()->with('status', 'Gift catalog entry updated.');
    }

    public function storeCategory(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'slug' => ['required', 'alpha_dash:ascii', 'max:80', 'unique:gift_categories,slug'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'], 'is_active' => ['sometimes', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $auditLogger, $data): void {
            $categoryId = DB::table('gift_categories')->insertGetId([
                'name' => trim($data['name']), 'slug' => strtolower($data['slug']), 'sort_order' => $data['sort_order'],
                'is_active' => $request->boolean('is_active'), 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            $auditLogger->record($request->user('admin'), 'gift_categories.created', 'gift_category', $categoryId, null, $data);
        }, 3);

        return back()->with('status', 'Gift category created.');
    }

    public function updateCategory(Request $request, int $categoryId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['required', 'alpha_dash:ascii', 'max:80', Rule::unique('gift_categories', 'slug')->ignore($categoryId)],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'], 'is_active' => ['required', 'boolean'],
        ]);
        $after = ['name' => trim($data['name']), 'slug' => strtolower($data['slug']), 'sort_order' => $data['sort_order'],
            'is_active' => (bool) $data['is_active'], 'updated_at' => now('UTC')];
        DB::transaction(function () use ($request, $categoryId, $auditLogger, $after): void {
            $category = DB::table('gift_categories')->where('id', $categoryId)->lockForUpdate()->first();
            abort_unless($category !== null, 404);
            DB::table('gift_categories')->where('id', $categoryId)->update($after);
            $auditLogger->record($request->user('admin'), 'gift_categories.updated', 'gift_category', $categoryId,
                ['name' => $category->name, 'slug' => $category->slug, 'sort_order' => $category->sort_order, 'is_active' => (bool) $category->is_active], $after);
        }, 3);

        return back()->with('status', 'Gift category updated.');
    }

    public function storeAnimation(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'asset_key' => ['required', 'string', 'max:1024', 'regex:~^(?!/)(?!.*\.\.)[A-Za-z0-9][A-Za-z0-9_./-]*$~'],
            'preview_key' => ['nullable', 'string', 'max:1024', 'regex:~^(?!/)(?!.*\.\.)[A-Za-z0-9][A-Za-z0-9_./-]*$~'],
            'duration_ms' => ['nullable', 'integer', 'min:1', 'max:300000'],
            'renderer' => ['required', Rule::in(['lottie', 'video', 'sprite', 'native'])], 'version' => ['required', 'string', 'max:32'],
        ]);
        DB::transaction(function () use ($request, $auditLogger, $data): void {
            $animationId = DB::table('gift_animations')->insertGetId([
                'name' => trim($data['name']), 'asset_key' => $data['asset_key'], 'preview_key' => $data['preview_key'] ?? null,
                'duration_ms' => $data['duration_ms'] ?? null, 'renderer' => $data['renderer'], 'version' => trim($data['version']), 'created_at' => now('UTC'),
            ]);
            $auditLogger->record($request->user('admin'), 'gift_animations.created', 'gift_animation', $animationId, null, $data);
        }, 3);

        return back()->with('status', 'Gift animation metadata created.');
    }
}
