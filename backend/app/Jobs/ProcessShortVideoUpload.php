<?php

namespace App\Jobs;

use App\Services\Videos\VideoProcessor;
use App\Services\Videos\VideoProcessorUnavailable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessShortVideoUpload implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $mediaId) {}

    public function handle(VideoProcessor $processor): void
    {
        $media = DB::table('post_media')->where('id', $this->mediaId)->where('media_type', 'video')->first();
        if ($media === null || $media->processing_status === 'processed') {
            return;
        }

        try {
            $metadata = $processor->process(config('videos.disk'), $media->storage_key);
            DB::table('post_media')->where('id', $this->mediaId)->update([
                'storage_key' => $metadata['storage_key'], 'mime_type' => $metadata['mime_type'],
                'byte_size' => $metadata['byte_size'], 'processing_status' => 'processed',
                'duration_ms' => $metadata['duration_ms'], 'width_px' => $metadata['width_px'],
                'height_px' => $metadata['height_px'], 'thumbnail_key' => $metadata['thumbnail_key'],
            ]);
            if ($metadata['storage_key'] !== $media->storage_key) {
                Storage::disk((string) config('videos.disk'))->delete($media->storage_key);
            }
        } catch (VideoProcessorUnavailable $exception) {
            DB::table('post_media')->where('id', $this->mediaId)->update(['processing_status' => 'unavailable']);
            Log::notice('Short video remains private because no processor is configured.', ['media_id' => $this->mediaId]);
        } catch (Throwable $exception) {
            DB::table('post_media')->where('id', $this->mediaId)->update(['processing_status' => 'failed']);
            Log::error('Short video processing failed.', ['media_id' => $this->mediaId, 'exception' => $exception::class]);
            throw $exception;
        }
    }
}
