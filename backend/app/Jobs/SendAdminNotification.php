<?php

namespace App\Jobs;

use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class SendAdminNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** @param array<string, scalar|null> $payload */
    public function __construct(
        public readonly string $audience,
        public readonly string $title,
        public readonly string $body,
        public readonly ?int $targetUserId = null,
        public readonly ?string $countryCode = null,
        public readonly array $payload = [],
    ) {}

    public function handle(NotificationService $notifications): void
    {
        if (! in_array($this->audience, ['all_active', 'single_user', 'country', 'active_hosts'], true)) {
            return;
        }

        $usersQuery = DB::table('users')->where('users.account_status', 'active')->whereNull('users.deleted_at');
        if ($this->audience === 'single_user') {
            if ($this->targetUserId === null) {
                return;
            }

            $usersQuery->where('users.id', $this->targetUserId);
        } elseif ($this->audience === 'country') {
            if ($this->countryCode === null) {
                return;
            }

            $usersQuery->join('user_profiles', 'user_profiles.user_id', '=', 'users.id')
                ->where('user_profiles.country_code', $this->countryCode);
        } elseif ($this->audience === 'active_hosts') {
            $usersQuery->join('host_profiles', 'host_profiles.user_id', '=', 'users.id')
                ->where('host_profiles.host_status', 'active');
        }

        $usersQuery->orderBy('users.id')->select('users.id as id')->chunkById(500, function ($users) use ($notifications): void {
            foreach ($users as $user) {
                $notifications->sendToUser((int) $user->id, 'admin_broadcast', $this->title, $this->body, $this->payload);
            }
        }, 'users.id', 'id');
    }
}
