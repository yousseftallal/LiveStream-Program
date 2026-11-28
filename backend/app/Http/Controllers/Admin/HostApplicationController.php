<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HostApplicationController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'app_q' => ['nullable', 'string', 'max:120'],
            'app_status' => ['nullable', Rule::in(['submitted', 'under_review', 'approved', 'rejected', 'withdrawn'])],
            'host_q' => ['nullable', 'string', 'max:120'],
            'host_status' => ['nullable', Rule::in(['active', 'paused', 'terminated'])],
        ]);
        $applicationsQuery = DB::table('host_applications')->join('users', 'users.id', '=', 'host_applications.user_id')
            ->leftJoin('user_profiles', 'user_profiles.user_id', '=', 'users.id')
            ->orderByRaw("CASE WHEN host_applications.status IN ('submitted','under_review') THEN 0 ELSE 1 END")
            ->orderByDesc('host_applications.id')
            ->select([
                'host_applications.id', 'host_applications.user_id', 'host_applications.legal_name', 'host_applications.country_code',
                'host_applications.status', 'host_applications.review_note', 'host_applications.submitted_at', 'host_applications.application_data',
                'users.username', 'user_profiles.display_name', 'user_profiles.avatar_url',
            ]);
        if (isset($filters['app_status'])) {
            $applicationsQuery->where('host_applications.status', $filters['app_status']);
        }
        if (isset($filters['app_q']) && $filters['app_q'] !== '') {
            $term = '%'.addcslashes($filters['app_q'], '%_\\').'%';
            $applicationsQuery->where(static function ($query) use ($term): void {
                $query->where('users.username', 'like', $term)->orWhere('user_profiles.display_name', 'like', $term)
                    ->orWhere('host_applications.legal_name', 'like', $term);
            });
        }
        $applications = $applicationsQuery->paginate(25, ['*'], 'applications_page')->withQueryString();
        $applications->getCollection()->transform(static function (object $application): object {
            $applicationData = json_decode((string) $application->application_data, true);
            $application->experience_level = is_array($applicationData) ? ($applicationData['experience_level'] ?? null) : null;
            $application->has_identity_photo = is_array($applicationData) && is_string($applicationData['face_photo_path'] ?? null);
            $application->face_consent_recorded = is_array($applicationData) && is_string($applicationData['face_consent_at'] ?? null);
            unset($application->application_data);

            return $application;
        });
        $hostsQuery = DB::table('host_profiles')->join('users', 'users.id', '=', 'host_profiles.user_id')
            ->leftJoin('wallets', static function ($join): void {
                $join->on('wallets.user_id', '=', 'host_profiles.user_id')->where('wallets.wallet_type', '=', 'host_earnings');
            })
            ->whereIn('host_profiles.host_status', ['active', 'paused', 'terminated'])
            ->orderByRaw("CASE WHEN host_profiles.host_status = 'active' THEN 0 ELSE 1 END")->orderByDesc('host_profiles.user_id')
            ->select([
                'host_profiles.user_id', 'host_profiles.host_status', 'host_profiles.revenue_share_bps', 'host_profiles.agency_id',
                'host_profiles.started_at', 'users.username', 'wallets.available_balance', 'wallets.held_balance',
                DB::raw('(SELECT COALESCE(SUM(host_coins), 0) FROM host_earnings WHERE host_earnings.host_user_id = host_profiles.user_id) AS lifetime_host_coins'),
                DB::raw('(SELECT COUNT(*) FROM live_rooms WHERE live_rooms.host_user_id = host_profiles.user_id) AS room_count'),
            ]);
        if (isset($filters['host_status'])) {
            $hostsQuery->where('host_profiles.host_status', $filters['host_status']);
        }
        if (isset($filters['host_q']) && $filters['host_q'] !== '') {
            $term = '%'.addcslashes($filters['host_q'], '%_\\').'%';
            $hostsQuery->where(static function ($query) use ($term): void {
                $query->where('users.username', 'like', $term)->orWhere('host_profiles.user_id', 'like', $term);
            });
        }
        $hosts = $hostsQuery->paginate(25, ['*'], 'hosts_page')->withQueryString();

        return view('admin.hosts.index', compact('applications', 'hosts', 'filters'));
    }

    public function identityPhoto(Request $request, int $applicationId, AuditLogger $auditLogger): BinaryFileResponse
    {
        $application = DB::table('host_applications')->where('id', $applicationId)->first(['id', 'user_id', 'status', 'application_data']);
        abort_unless($application !== null && in_array($application->status, ['submitted', 'under_review'], true), 404);

        $applicationData = json_decode((string) $application->application_data, true);
        $photoPath = is_array($applicationData) ? ($applicationData['face_photo_path'] ?? null) : null;
        abort_unless(is_string($photoPath) && $this->isOwnedIdentityPhotoPath($photoPath, (int) $application->user_id), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($photoPath), 404);
        $mimeType = $disk->mimeType($photoPath);
        abort_unless(in_array($mimeType, ['image/jpeg', 'image/png'], true), 404);

        $auditLogger->record($request->user('admin'), 'hosts.identity_photo_viewed', 'host_application', $applicationId);

        return response()->file($disk->path($photoPath), [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function show(int $userId): View
    {
        $host = DB::table('host_profiles')->join('users', 'users.id', '=', 'host_profiles.user_id')
            ->leftJoin('user_profiles', 'user_profiles.user_id', '=', 'users.id')
            ->leftJoin('agencies', 'agencies.id', '=', 'host_profiles.agency_id')
            ->leftJoin('wallets', static function ($join): void {
                $join->on('wallets.user_id', '=', 'host_profiles.user_id')->where('wallets.wallet_type', '=', 'host_earnings');
            })->where('host_profiles.user_id', $userId)
            ->select([
                'host_profiles.*', 'users.username', 'users.account_status', 'user_profiles.display_name', 'user_profiles.avatar_url',
                'agencies.name AS agency_name', 'wallets.id AS wallet_id', 'wallets.available_balance', 'wallets.held_balance',
            ])->first();
        abort_unless($host !== null, 404);

        $application = DB::table('host_applications')->where('user_id', $userId)->orderByDesc('id')->first([
            'id', 'legal_name', 'country_code', 'status', 'review_note', 'submitted_at', 'reviewed_at',
        ]);
        $earnings = DB::table('host_earnings')->join('wallet_transactions', 'wallet_transactions.id', '=', 'host_earnings.wallet_transaction_id')
            ->where('host_earnings.host_user_id', $userId)->orderByDesc('host_earnings.id')
            ->select([
                'host_earnings.id', 'host_earnings.source_type', 'host_earnings.source_id', 'host_earnings.gross_coins',
                'host_earnings.host_coins', 'host_earnings.agency_coins', 'host_earnings.platform_coins', 'host_earnings.earned_at',
                'wallet_transactions.id AS transaction_id', 'wallet_transactions.status AS transaction_status',
            ])->paginate(20, ['*'], 'earnings_page')->withQueryString();
        $rooms = DB::table('live_rooms')->where('host_user_id', $userId)->orderByDesc('id')
            ->select(['id', 'title', 'status', 'current_viewer_count', 'peak_viewer_count', 'started_at', 'ended_at'])
            ->paginate(15, ['*'], 'rooms_page')->withQueryString();

        return view('admin.hosts.show', compact('host', 'application', 'earnings', 'rooms'));
    }

    public function review(Request $request, int $applicationId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'review_note' => ['nullable', 'string', 'max:1000']]);
        $now = now('UTC');

        $identityPhotoPath = DB::transaction(function () use ($request, $data, $applicationId, $auditLogger, $now): ?string {
            $application = DB::table('host_applications')->where('id', $applicationId)->lockForUpdate()->first();
            abort_unless($application !== null, 404);
            abort_unless(in_array($application->status, ['submitted', 'under_review'], true), 409, 'This application has already been reviewed.');

            $applicationData = json_decode((string) $application->application_data, true);
            $identityPhotoPath = is_array($applicationData) && is_string($applicationData['face_photo_path'] ?? null)
                ? $applicationData['face_photo_path']
                : null;
            if ($identityPhotoPath !== null && ! $this->isOwnedIdentityPhotoPath($identityPhotoPath, (int) $application->user_id)) {
                $identityPhotoPath = null;
            }
            if (is_array($applicationData)) {
                unset($applicationData['face_photo_path']);
                $applicationData['face_photo_removed_at'] = $now->toIso8601String();
            }

            DB::table('host_applications')->where('id', $applicationId)->update([
                'status' => $data['decision'], 'reviewed_by' => $request->user('admin')->id,
                'review_note' => $data['review_note'] ?? null, 'reviewed_at' => $now, 'updated_at' => $now,
                'application_data' => json_encode($applicationData ?? [], JSON_THROW_ON_ERROR),
            ]);

            if ($data['decision'] === 'approved') {
                DB::table('host_profiles')->updateOrInsert(['user_id' => $application->user_id], [
                    'host_status' => 'active', 'approved_by' => $request->user('admin')->id,
                    'approved_at' => $now, 'started_at' => $now, 'updated_at' => $now,
                ]);
                DB::table('wallets')->insertOrIgnore([
                    'user_id' => $application->user_id, 'account_code' => null, 'wallet_type' => 'host_earnings', 'unit_code' => 'COIN',
                    'available_balance' => 0, 'held_balance' => 0, 'version' => 0, 'status' => 'active',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            $auditLogger->record($request->user('admin'), 'hosts.application_reviewed', 'host_application', $applicationId,
                ['status' => $application->status], ['status' => $data['decision'], 'review_note' => $data['review_note'] ?? null]);

            return $identityPhotoPath;
        });

        if ($identityPhotoPath !== null && ! Storage::disk('local')->delete($identityPhotoPath)) {
            Log::warning('A reviewed host identity image could not be deleted.', ['application_id' => $applicationId]);
        }

        return back()->with('status', 'Host application reviewed.');
    }

    private function isOwnedIdentityPhotoPath(string $path, int $userId): bool
    {
        return preg_match('#^host-verification/'.$userId.'/[A-Za-z0-9][A-Za-z0-9._-]*\.(?:jpe?g|png)$#D', $path) === 1;
    }

    public function updateStatus(Request $request, int $userId, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate(['host_status' => ['required', 'in:active,paused,terminated'], 'reason' => ['required', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $userId, $data, $auditLogger): void {
            $profile = DB::table('host_profiles')->where('user_id', $userId)->lockForUpdate()->first();
            abort_unless($profile !== null && in_array($profile->host_status, ['active', 'paused', 'terminated'], true), 404);
            $now = now('UTC');
            DB::table('host_profiles')->where('user_id', $userId)->update([
                'host_status' => $data['host_status'], 'ended_at' => $data['host_status'] === 'terminated' ? $now : null,
                'updated_at' => $now,
            ]);
            if ($data['host_status'] !== 'active') {
                DB::table('live_rooms')->where('host_user_id', $userId)->whereIn('status', ['scheduled', 'live'])->update([
                    'status' => 'suspended', 'current_viewer_count' => 0, 'updated_at' => $now,
                ]);
                DB::table('live_room_viewers')->whereIn('room_id', DB::table('live_rooms')->select('id')->where('host_user_id', $userId))
                    ->whereNull('left_at')->update(['left_at' => $now]);
                DB::table('group_rooms')->where('owner_user_id', $userId)->where('status', 'live')->update([
                    'status' => 'suspended', 'ended_at' => $now, 'updated_at' => $now,
                ]);
                DB::table('group_room_participants')->whereIn('room_id', DB::table('group_rooms')->select('id')->where('owner_user_id', $userId))
                    ->whereNull('left_at')->update(['left_at' => $now]);
                DB::table('group_room_seats')->whereIn('room_id', DB::table('group_rooms')->select('id')->where('owner_user_id', $userId))->update([
                    'user_id' => null, 'microphone_enabled' => false, 'camera_enabled' => false, 'assigned_at' => null,
                ]);
            }
            DB::table('moderation_actions')->insert([
                'admin_user_id' => $request->user('admin')->id, 'report_id' => null, 'target_type' => 'host_profile',
                'target_id' => $userId, 'action_type' => 'host_'.$data['host_status'], 'reason' => $data['reason'],
                'duration_seconds' => null, 'metadata' => null, 'created_at' => $now,
            ]);
            $auditLogger->record($request->user('admin'), 'hosts.status_changed', 'host_profile', $userId,
                ['host_status' => $profile->host_status], ['host_status' => $data['host_status'], 'reason' => $data['reason']]);
        }, 3);

        return back()->with('status', 'Host status changed. Non-active hosts have their rooms closed server-side.');
    }
}
