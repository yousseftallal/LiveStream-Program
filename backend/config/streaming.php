<?php

return [
    'mode' => env('STREAMING_MODE', 'mock'),
    'token_ttl_seconds' => (int) env('STREAMING_TOKEN_TTL_SECONDS', 600),
    'host_share_percent' => (int) env('STREAMING_HOST_SHARE_PERCENT', 70),
    'livekit' => [
        'url' => env('STREAMING_LIVEKIT_URL'),
        'api_key' => env('STREAMING_LIVEKIT_API_KEY'),
        'api_secret' => env('STREAMING_LIVEKIT_API_SECRET'),
    ],
];
