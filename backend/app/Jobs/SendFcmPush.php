<?php

namespace App\Jobs;

use App\Services\FcmService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendFcmPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public array $backoff = [5, 20, 60];

    /** @param array<string, scalar|null> $data */
    /** @param array<string, scalar|null> $data
     * @param  array<int>  $deliveryIds
     */
    public function __construct(
        public int $userId,
        public string $title,
        public string $body,
        public array $data = [],
        public array $deliveryIds = [],
    ) {}

    public function handle(FcmService $fcmService): void
    {
        if ($this->deliveryIds === []) {
            return;
        }

        $deliveries = DB::table('notification_delivery_attempts')->leftJoin('user_devices', 'user_devices.id', '=', 'notification_delivery_attempts.device_id')
            ->whereIn('notification_delivery_attempts.id', $this->deliveryIds)
            ->where('notification_delivery_attempts.user_id', $this->userId)
            ->where('notification_delivery_attempts.status', 'queued')
            ->orderBy('notification_delivery_attempts.id')
            ->get([
                'notification_delivery_attempts.id AS delivery_id', 'user_devices.id AS device_id',
                'user_devices.push_token_encrypted', 'user_devices.revoked_at',
            ]);

        $firstException = null;
        foreach ($deliveries as $delivery) {
            if ($delivery->device_id === null || $delivery->revoked_at !== null || ! is_string($delivery->push_token_encrypted) || $delivery->push_token_encrypted === '') {
                DB::table('notification_delivery_attempts')->where('id', $delivery->delivery_id)->where('status', 'queued')->update([
                    'status' => 'skipped', 'last_error_code' => 'device_unavailable', 'updated_at' => now('UTC'),
                ]);

                continue;
            }

            DB::table('notification_delivery_attempts')->where('id', $delivery->delivery_id)->where('status', 'queued')->update([
                'attempt_count' => DB::raw('attempt_count + 1'), 'attempted_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            try {
                $fcmService->send(Crypt::decryptString($delivery->push_token_encrypted), $this->title, $this->body, $this->data);
                DB::table('notification_delivery_attempts')->where('id', $delivery->delivery_id)->where('status', 'queued')->update([
                    'status' => 'sent', 'delivered_at' => now('UTC'), 'last_error_code' => null, 'updated_at' => now('UTC'),
                ]);
            } catch (Throwable $exception) {
                report($exception);
                DB::table('notification_delivery_attempts')->where('id', $delivery->delivery_id)->where('status', 'queued')->update([
                    'last_error_code' => $this->safeErrorCode($exception), 'updated_at' => now('UTC'),
                ]);
                $firstException ??= $exception;
            }
        }

        if ($firstException !== null) {
            throw $firstException;
        }
    }

    public function failed(Throwable $exception): void
    {
        DB::table('notification_delivery_attempts')->whereIn('id', $this->deliveryIds)
            ->where('user_id', $this->userId)->where('status', 'queued')->update([
                'status' => 'failed', 'last_error_code' => $this->safeErrorCode($exception), 'updated_at' => now('UTC'),
            ]);
    }

    private function safeErrorCode(Throwable $exception): string
    {
        if (preg_match('/HTTP\s+(\d{3})/', $exception->getMessage(), $matches) === 1) {
            return 'provider_http_'.$matches[1];
        }

        return str_contains($exception->getMessage(), 'not configured') || str_contains($exception->getMessage(), 'configuration is incomplete')
            ? 'provider_configuration_error'
            : 'provider_delivery_error';
    }
}
