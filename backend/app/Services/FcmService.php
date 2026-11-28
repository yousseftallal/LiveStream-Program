<?php

namespace App\Services;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use JsonException;
use RuntimeException;

class FcmService
{
    /** @param array<string, scalar|null> $data */
    public function send(string $deviceToken, string $title, string $body, array $data = []): void
    {
        $serviceAccountPath = config('fcm.service_account_json');

        if (! is_string($serviceAccountPath) || $serviceAccountPath === '' || ! is_file($serviceAccountPath)) {
            throw new RuntimeException('FCM service account file is not configured.');
        }

        try {
            $serviceAccount = json_decode((string) file_get_contents($serviceAccountPath), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('FCM service account file is not valid JSON.', previous: $exception);
        }

        $projectId = config('fcm.project_id') ?: ($serviceAccount['project_id'] ?? null);

        if (! is_string($projectId) || $projectId === '' || ! is_string($serviceAccount['client_email'] ?? null) || ! is_string($serviceAccount['private_key'] ?? null)) {
            throw new RuntimeException('FCM service account configuration is incomplete.');
        }

        $now = now('UTC')->timestamp;
        $assertion = JWT::encode([
            'iss' => $serviceAccount['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => $serviceAccount['token_uri'] ?? 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ], $serviceAccount['private_key'], 'RS256');
        $tokenResponse = Http::timeout(8)->asForm()->post($serviceAccount['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $assertion,
        ])->throw()->json();
        $accessToken = $tokenResponse['access_token'] ?? null;

        if (! is_string($accessToken) || $accessToken === '') {
            throw new RuntimeException('Google OAuth did not return an FCM access token.');
        }

        $response = Http::timeout(8)->withToken($accessToken)
            ->post('https://fcm.googleapis.com/v1/projects/'.rawurlencode($projectId).'/messages:send', [
                'message' => [
                    'token' => $deviceToken,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => collect($data)->map(static fn ($value): string => is_scalar($value) ? (string) $value : json_encode($value, JSON_THROW_ON_ERROR))->all(),
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('FCM rejected a push delivery with HTTP '.$response->status().'.');
        }
    }
}
