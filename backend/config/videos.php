<?php

use App\Services\Videos\FfmpegVideoProcessor;

return [
    'disk' => env('VIDEO_STORAGE_DISK', 'local'),
    'max_upload_kilobytes' => (int) env('VIDEO_MAX_UPLOAD_KILOBYTES', 102400),
    'processor' => env('VIDEO_PROCESSOR', 'development'),
    'processor_class' => env('VIDEO_PROCESSOR_CLASS', FfmpegVideoProcessor::class),
    'ffmpeg_binary' => env('FFMPEG_BINARY', 'ffmpeg'),
    'ffprobe_binary' => env('FFPROBE_BINARY', 'ffprobe'),
    'processing_timeout_seconds' => (int) env('VIDEO_PROCESSING_TIMEOUT_SECONDS', 1800),
];
