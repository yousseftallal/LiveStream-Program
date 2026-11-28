<?php

namespace App\Services;

use App\Jobs\SendFcmPush;
use Illuminate\Support\Facades\DB;

class NotificationService
{
    /** @param array<string, mixed> $payload */
    public function sendToUser(int $userId, string $type, string $title, string $body, array $payload = []): int
    {
        $preferences = DB::table('notification_preferences')->where('user_id', $userId)->first(['push_enabled', 'in_app_enabled']);
        $inAppEnabled = $preferences === null || (bool) $preferences->in_app_enabled;
        $pushEnabled = $preferences === null || (bool) $preferences->push_enabled;

        if (! $inAppEnabled && ! $pushEnabled) {
            return 0;
        }

        $id = 0;

        if ($inAppEnabled) {
            $id = DB::table('notifications')->insertGetId([
                'user_id' => $userId,
                'notification_type' => $type,
                'title' => $title,
                'body' => $body,
                'payload' => $payload === [] ? null : json_encode($payload, JSON_THROW_ON_ERROR),
                'read_at' => null,
                'expires_at' => null,
                'created_at' => now('UTC'),
            ]);
        }

        if ($pushEnabled) {
            $deliveryIds = DB::table('user_devices')->where('user_id', $userId)->whereNull('revoked_at')
                ->whereNotNull('push_token_encrypted')->orderBy('id')->get(['id'])->map(function (object $device) use ($userId, $id): int {
                    return (int) DB::table('notification_delivery_attempts')->insertGetId([
                        'notification_id' => $id > 0 ? $id : null,
                        'user_id' => $userId,
                        'device_id' => $device->id,
                        'status' => 'queued',
                        'attempt_count' => 0,
                        'queued_at' => now('UTC'),
                        'created_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                    ]);
                })->all();

            if ($deliveryIds !== []) {
                SendFcmPush::dispatch(
                    $userId,
                    $title,
                    $body,
                    array_map(static fn ($value): string => is_scalar($value) ? (string) $value : json_encode($value, JSON_THROW_ON_ERROR), $payload),
                    $deliveryIds,
                )->afterCommit();
            }
        }

        return $id;
    }
}
