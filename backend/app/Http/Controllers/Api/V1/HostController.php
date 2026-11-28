<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UploadLiveCoverRequest;
use App\Models\User;
use App\Services\Live\LiveBroadcastEligibility;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class HostController extends Controller
{
    public function apply(Request $request): JsonResponse
    {
        $data = $request->validate([
            'legal_name' => ['required', 'string', 'max:160'],
            'country_code' => ['required', 'string', 'size:2', 'alpha:ascii'],
            'experience_level' => ['required', 'integer', 'min:0', 'max:5'],
            'face_consent' => ['required', 'accepted'],
            'selfie' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);
        $userId = (int) $request->user()->getKey();
        $disk = Storage::disk('local');
        $photoPath = $request->file('selfie')->store('host-verification/'.$userId, 'local');
        abort_unless(is_string($photoPath), 500, 'تعذر حفظ صورة التحقق. حاول مرة أخرى.');

        try {
            $submittedAt = now('UTC');
            $applicationId = DB::transaction(function () use ($data, $photoPath, $submittedAt, $userId): int {
                DB::table('users')->where('id', $userId)->lockForUpdate()->first(['id']);
                abort_if(DB::table('host_applications')->where('user_id', $userId)->whereIn('status', ['submitted', 'under_review'])->exists(), 409, 'يوجد طلب تحقق قيد المراجعة بالفعل.');

                return DB::table('host_applications')->insertGetId([
                    'user_id' => $userId,
                    'requested_agency_id' => null,
                    'legal_name' => $data['legal_name'],
                    'country_code' => strtoupper($data['country_code']),
                    'application_data' => json_encode([
                        'experience_level' => (int) $data['experience_level'],
                        'face_photo_path' => $photoPath,
                        'face_consent_at' => $submittedAt->toIso8601String(),
                    ], JSON_THROW_ON_ERROR),
                    'status' => 'submitted', 'reviewed_by' => null, 'review_note' => null,
                    'submitted_at' => $submittedAt, 'reviewed_at' => null, 'updated_at' => $submittedAt,
                ]);
            }, 3);
        } catch (Throwable $exception) {
            $disk->delete($photoPath);
            throw $exception;
        }

        return ApiResponse::success(['application_id' => $applicationId, 'status' => 'submitted'], 'Host application submitted', 201);
    }

    public function status(Request $request, LiveBroadcastEligibility $eligibility): JsonResponse
    {
        $application = DB::table('host_applications')->where('user_id', $request->user()->id)->orderByDesc('id')->first(['id', 'status', 'review_note', 'submitted_at', 'reviewed_at']);
        $profile = DB::table('host_profiles')->where('user_id', $request->user()->id)->first(['host_status', 'revenue_share_bps', 'approved_at', 'payout_minimum_coins']);

        return ApiResponse::success([
            'application' => $application,
            'host_profile' => $profile,
            'broadcast_requirements' => $eligibility->forUser($request->user()),
        ]);
    }

    public function uploadLiveCover(UploadLiveCoverRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = $user->profile()->first();
        $previousUrl = $profile?->cover_url;
        $disk = Storage::disk('public');
        $path = $request->file('cover')->storePublicly('live-covers/'.$user->getKey(), 'public');
        abort_unless(is_string($path), 500, 'تعذر حفظ صورة الغلاف. حاول مرة أخرى.');
        $coverUrl = $disk->url($path);

        try {
            $profile ??= $user->profile()->firstOrCreate(
                ['user_id' => $user->getKey()],
                ['display_name' => $user->username],
            );
            $profile->forceFill(['cover_url' => $coverUrl])->save();
        } catch (Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }

        $previousPath = $this->ownedLiveCoverPath($previousUrl, (int) $user->getKey());
        if ($previousPath !== null && $previousPath !== $path) {
            $disk->delete($previousPath);
        }

        return ApiResponse::success(['cover_url' => $coverUrl], 'Live cover uploaded', 201);
    }

    private function ownedLiveCoverPath(?string $url, int $userId): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);
        $prefix = '/storage/live-covers/'.$userId.'/';
        if (! is_string($path) || ! str_starts_with($path, $prefix)) {
            return null;
        }

        return substr($path, strlen('/storage/'));
    }
}
