<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'admin_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $query = $this->query($data);
        $logs = $query->select(['admin_activity_logs.*', 'admin_users.name AS admin_name'])
            ->paginate(30)->withQueryString();
        $admins = DB::table('admin_users')->orderBy('name')->get(['id', 'name']);

        return view('admin.audit-logs.index', compact('logs', 'admins'));
    }

    public function export(Request $request, AuditLogger $auditLogger): StreamedResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'admin_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $auditLogger->record($request->user('admin'), 'admin_audit_logs.exported', 'admin_activity_log', null, null, [
            'filters' => $data, 'row_limit' => 10000,
        ]);
        $logs = $this->query($data)->select([
            'admin_activity_logs.id', 'admin_activity_logs.admin_user_id', 'admin_users.name AS admin_name',
            'admin_activity_logs.action', 'admin_activity_logs.subject_type', 'admin_activity_logs.subject_id',
            'admin_activity_logs.ip_address', 'admin_activity_logs.user_agent', 'admin_activity_logs.before_data',
            'admin_activity_logs.after_data', 'admin_activity_logs.created_at',
        ])->limit(10000)->cursor();

        return response()->streamDownload(static function () use ($logs): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, ['id', 'created_at_utc', 'admin_id', 'admin_name', 'action', 'subject_type', 'subject_id', 'ip_address', 'user_agent', 'before_data', 'after_data']);
            foreach ($logs as $log) {
                $ip = is_string($log->ip_address) && $log->ip_address !== '' ? @inet_ntop($log->ip_address) : '';
                fputcsv($output, array_map(self::csvSafe(...), [
                    (string) $log->id, (string) $log->created_at, (string) ($log->admin_user_id ?? ''),
                    (string) ($log->admin_name ?? 'Deleted admin'), (string) $log->action,
                    (string) ($log->subject_type ?? ''), (string) ($log->subject_id ?? ''), (string) ($ip ?: ''),
                    (string) ($log->user_agent ?? ''), (string) ($log->before_data ?? ''), (string) ($log->after_data ?? ''),
                ]));
            }
            fclose($output);
        }, 'admin-audit-logs.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param array<string, mixed> $data */
    private function query(array $data): Builder
    {
        $query = DB::table('admin_activity_logs')->leftJoin('admin_users', 'admin_users.id', '=', 'admin_activity_logs.admin_user_id')
            ->orderByDesc('admin_activity_logs.id');
        if (! empty($data['q'])) {
            $term = '%'.addcslashes($data['q'], '%_\\').'%';
            $query->where(static function ($filter) use ($term): void {
                $filter->where('admin_activity_logs.action', 'like', $term)
                    ->orWhere('admin_activity_logs.subject_type', 'like', $term)
                    ->orWhere('admin_users.name', 'like', $term);
            });
        }
        if (! empty($data['admin_id'])) {
            $query->where('admin_activity_logs.admin_user_id', $data['admin_id']);
        }
        if (! empty($data['from'])) {
            $query->whereDate('admin_activity_logs.created_at', '>=', $data['from']);
        }
        if (! empty($data['to'])) {
            $query->whereDate('admin_activity_logs.created_at', '<=', $data['to']);
        }

        return $query;
    }

    private static function csvSafe(string $value): string
    {
        $first = ltrim($value)[0] ?? '';
        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
