<?php

namespace App\Services;

use App\Models\AdminUser;
use Illuminate\Support\Facades\DB;

class AuditLogger
{
    /** @param array<string, mixed>|null $before @param array<string, mixed>|null $after */
    public function record(AdminUser $admin, string $action, ?string $subjectType = null, ?int $subjectId = null, ?array $before = null, ?array $after = null): void
    {
        $ip = request()->ip();
        DB::table('admin_activity_logs')->insert([
            'admin_user_id' => $admin->getKey(),
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'ip_address' => is_string($ip) ? inet_pton($ip) : null,
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 512),
            'before_data' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after_data' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'created_at' => now('UTC'),
        ]);
    }
}
