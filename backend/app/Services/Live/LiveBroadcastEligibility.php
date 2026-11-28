<?php

namespace App\Services\Live;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class LiveBroadcastEligibility
{
    public function forUser(User $user): array
    {
        $userId = (int) $user->getKey();
        $hostStatus = DB::table('host_profiles')->where('user_id', $userId)->value('host_status');
        $application = DB::table('host_applications')->where('user_id', $userId)->orderByDesc('id')->first(['status']);
        $coverUrl = DB::table('user_profiles')->where('user_id', $userId)->value('cover_url');

        $experience = (int) DB::table('user_experience')->where('user_id', $userId)->sum('experience_delta');
        $levelFiveExperience = DB::table('user_levels')->where('level_number', 5)->value('minimum_experience');
        $currentLevel = (int) (DB::table('user_levels')->where('minimum_experience', '<=', $experience)->max('level_number') ?? 0);

        $identityVerified = $hostStatus === 'active';
        $applicationStatus = $application->status ?? null;
        $identityStatus = match (true) {
            $identityVerified => 'approved',
            in_array($hostStatus, ['paused', 'terminated'], true) => $hostStatus,
            in_array($applicationStatus, ['submitted', 'under_review', 'rejected'], true) => $applicationStatus,
            default => 'required',
        };
        $coverUploaded = is_string($coverUrl) && trim($coverUrl) !== '';
        $wealthLevelConfigured = $levelFiveExperience !== null;
        $wealthLevelReached = $wealthLevelConfigured && $currentLevel >= 5;

        return [
            'identity_verification' => [
                'verified' => $identityVerified,
                'status' => $identityStatus,
            ],
            'cover_image' => [
                'uploaded' => $coverUploaded,
                'url' => $coverUploaded ? $coverUrl : null,
            ],
            'wealth_level' => [
                'current' => $currentLevel,
                'required' => 5,
                'configured' => $wealthLevelConfigured,
                'reached' => $wealthLevelReached,
            ],
            'can_start_live' => $identityVerified && $coverUploaded && $wealthLevelReached,
        ];
    }

    public function assertEligible(User $user): array
    {
        $requirements = $this->forUser($user);
        abort_unless($requirements['can_start_live'], 403, 'أكمل شروط طلب البث المباشر أولًا.');

        return $requirements;
    }
}
