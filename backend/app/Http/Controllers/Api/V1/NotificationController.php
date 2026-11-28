<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::table('notifications')->where('user_id', $request->user()->id)
            ->where(static function ($builder): void {
                $builder->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC'));
            })->orderByDesc('id');
        $notifications = $query->paginate(min(50, max(1, $request->integer('per_page', 20))));
        $unread = DB::table('notifications')->where('user_id', $request->user()->id)->whereNull('read_at')->count();

        return ApiResponse::success($notifications->items(), meta: ApiResponse::pagination($notifications) + ['unread_count' => $unread]);
    }

    public function markRead(Request $request, int $notificationId): JsonResponse
    {
        $updated = DB::table('notifications')->where('id', $notificationId)->where('user_id', $request->user()->id)->whereNull('read_at')
            ->update(['read_at' => now('UTC')]);
        abort_unless($updated > 0 || DB::table('notifications')->where('id', $notificationId)->where('user_id', $request->user()->id)->exists(), 404);

        return ApiResponse::success(['read' => true], 'Notification marked as read');
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = DB::table('notifications')->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now('UTC')]);

        return ApiResponse::success(['updated' => $updated], 'Notifications marked as read');
    }
}
