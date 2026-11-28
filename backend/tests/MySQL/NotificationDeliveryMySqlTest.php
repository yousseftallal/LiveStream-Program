<?php

namespace Tests\MySQL;

use App\Jobs\SendFcmPush;
use App\Models\AdminUser;
use App\Models\User;
use App\Services\FcmService;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class NotificationDeliveryMySqlTest extends TestCase
{
    public function test_push_attempts_record_success_failure_retry_code_and_admin_status_view(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'This suite must use a disposable MySQL database.');
        Queue::fake();
        $now = now('UTC');
        $user = User::query()->create([
            'username' => 'delivery_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $userId = (int) $user->id;
        $deviceToken = 'test-fcm-device-token-'.Str::random(32);
        DB::table('user_devices')->insert([
            'user_id' => $userId, 'device_uuid' => (string) Str::uuid(), 'platform' => 'android', 'app_version' => 'integration-test',
            'push_token_encrypted' => Crypt::encryptString($deviceToken), 'push_token_hash' => hash('sha256', $deviceToken, true),
            'last_seen_at' => $now, 'revoked_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $notificationId = app(NotificationService::class)->sendToUser($userId, 'integration_test', 'Delivery tracking', 'Provider attempt body');
        $successful = DB::table('notification_delivery_attempts')->where('notification_id', $notificationId)->first();
        $this->assertNotNull($successful);
        $this->assertSame('queued', $successful->status);
        $this->assertSame(0, (int) $successful->attempt_count);

        $fcm = \Mockery::mock(FcmService::class);
        $fcm->shouldReceive('send')->once()->with($deviceToken, 'Delivery tracking', 'Provider attempt body', [])->andReturnNull();
        (new SendFcmPush($userId, 'Delivery tracking', 'Provider attempt body', [], [(int) $successful->id]))->handle($fcm);

        $this->assertDatabaseHas('notification_delivery_attempts', [
            'id' => $successful->id, 'status' => 'sent', 'attempt_count' => 1, 'last_error_code' => null,
        ]);
        $this->assertNotNull(DB::table('notification_delivery_attempts')->where('id', $successful->id)->value('delivered_at'));

        $failedNotificationId = app(NotificationService::class)->sendToUser($userId, 'integration_test', 'Retry tracking', 'Second provider attempt');
        $failed = DB::table('notification_delivery_attempts')->where('notification_id', $failedNotificationId)->first();
        $failingProvider = \Mockery::mock(FcmService::class);
        $providerFailure = new RuntimeException('FCM rejected a push delivery with HTTP 503.');
        $failingProvider->shouldReceive('send')->once()->andThrow($providerFailure);

        try {
            (new SendFcmPush($userId, 'Retry tracking', 'Second provider attempt', [], [(int) $failed->id]))->handle($failingProvider);
            $this->fail('The failed provider attempt must be retried by the queue.');
        } catch (RuntimeException $exception) {
            $this->assertSame($providerFailure, $exception);
        }
        $this->assertDatabaseHas('notification_delivery_attempts', [
            'id' => $failed->id, 'status' => 'queued', 'attempt_count' => 1, 'last_error_code' => 'provider_http_503',
        ]);
        (new SendFcmPush($userId, 'Retry tracking', 'Second provider attempt', [], [(int) $failed->id]))->failed($providerFailure);
        $this->assertDatabaseHas('notification_delivery_attempts', [
            'id' => $failed->id, 'status' => 'failed', 'last_error_code' => 'provider_http_503',
        ]);

        $permissionId = DB::table('admin_permissions')->where('slug', 'settings.manage')->value('id');
        $this->assertNotNull($permissionId);
        $roleId = (int) DB::table('admin_roles')->insertGetId([
            'name' => 'Notification delivery reader', 'slug' => 'delivery-reader-'.Str::lower(Str::random(10)),
            'is_system' => false, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $admin = AdminUser::query()->create([
            'name' => 'Notification Delivery Admin', 'email' => 'delivery_'.Str::lower(Str::random(14)).'@example.test',
            'password_hash' => 'mysql-integration-only', 'status' => 'active',
        ]);
        DB::table('admin_user_roles')->insert([
            'admin_user_id' => $admin->id, 'admin_role_id' => $roleId, 'assigned_by' => null, 'created_at' => $now,
        ]);
        DB::table('admin_role_permissions')->insert([
            'admin_role_id' => $roleId, 'admin_permission_id' => $permissionId, 'created_at' => $now,
        ]);

        $this->actingAs($admin, 'admin')->get('/admin/notifications')->assertOk()
            ->assertSee('Push delivery attempts')->assertSee('Accepted by FCM')
            ->assertSee('provider_http_503')->assertSee($user->username);
    }

    public function test_final_failure_callback_does_not_store_provider_exception_text(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $user = User::query()->create([
            'username' => 'deliveryerr_'.Str::lower(Str::random(18)), 'password_hash' => 'mysql-integration-only', 'account_status' => 'active',
        ]);
        $now = now('UTC');
        $deliveryId = (int) DB::table('notification_delivery_attempts')->insertGetId([
            'notification_id' => null, 'user_id' => $user->id, 'device_id' => null, 'status' => 'queued', 'attempt_count' => 4,
            'queued_at' => $now, 'attempted_at' => $now, 'delivered_at' => null, 'last_error_code' => null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $job = new SendFcmPush((int) $user->id, 'Secret title', 'Sensitive body', [], [$deliveryId]);
        $job->failed(new RuntimeException('Provider failure includes a private bearer token and body text.'));

        $delivery = DB::table('notification_delivery_attempts')->where('id', $deliveryId)->first();
        $this->assertSame('failed', $delivery->status);
        $this->assertSame('provider_delivery_error', $delivery->last_error_code);
        $this->assertStringNotContainsString('bearer', $delivery->last_error_code);
    }
}
