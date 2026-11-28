<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['open', 'resolved', 'dismissed'])],
            'context_type' => ['nullable', 'string', 'max:24'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);
        $query = DB::table('user_reports')->join('users AS reporter', 'reporter.id', '=', 'user_reports.reporter_user_id')
            ->join('users AS target', 'target.id', '=', 'user_reports.reported_user_id');
        if (isset($filters['status'])) {
            $query->where('user_reports.status', $filters['status']);
        }
        if (isset($filters['context_type']) && $filters['context_type'] !== '') {
            $query->where('user_reports.context_type', $filters['context_type']);
        }
        if (isset($filters['q']) && $filters['q'] !== '') {
            $term = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(static function ($builder) use ($term): void {
                $builder->where('reporter.username', 'like', $term)->orWhere('target.username', 'like', $term)
                    ->orWhere('user_reports.reason_code', 'like', $term)->orWhere('user_reports.details', 'like', $term);
            });
        }
        $reports = $query->orderByRaw("CASE WHEN user_reports.status = 'open' THEN 0 ELSE 1 END")
            ->orderByDesc('user_reports.id')
            ->select([
                'user_reports.id', 'user_reports.reporter_user_id', 'user_reports.reported_user_id', 'user_reports.context_type',
                'user_reports.context_id', 'user_reports.reason_code', 'user_reports.details', 'user_reports.status', 'user_reports.created_at',
                'reporter.username AS reporter_username', 'target.username AS target_username',
            ])->paginate(25)->withQueryString();

        return view('admin.reports.index', compact('reports', 'filters'));
    }

    public function review(Request $request, int $reportId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:resolved,dismissed'], 'note' => ['nullable', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $data, $reportId, $auditLogger): void {
            $report = DB::table('user_reports')->where('id', $reportId)->lockForUpdate()->first();
            abort_unless($report !== null, 404);
            abort_unless($report->status === 'open', 409, 'This report has already been reviewed.');

            DB::table('user_reports')->where('id', $reportId)->update(['status' => $data['decision'], 'updated_at' => now('UTC')]);
            DB::table('moderation_actions')->insert([
                'admin_user_id' => $request->user('admin')->id, 'report_id' => $reportId,
                'target_type' => $report->context_type === 'short_video' ? 'short_video' : 'user',
                'target_id' => $report->context_type === 'short_video' ? $report->context_id : $report->reported_user_id,
                'action_type' => 'report_'.$data['decision'],
                'reason' => $data['note'] ?? 'Report reviewed', 'duration_seconds' => null, 'metadata' => null, 'created_at' => now('UTC'),
            ]);
            $auditLogger->record($request->user('admin'), 'reports.reviewed', 'user_report', $reportId,
                ['status' => $report->status], ['status' => $data['decision'], 'note' => $data['note'] ?? null]);
        });

        return back()->with('status', 'Report reviewed.');
    }
}
