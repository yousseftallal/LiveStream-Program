<?php

namespace App\Services\Videos;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class FfmpegVideoProcessor implements VideoProcessor
{
    public function process(string $diskName, string $storageKey): array
    {
        $ffmpeg = (string) config('videos.ffmpeg_binary', 'ffmpeg');
        $ffprobe = (string) config('videos.ffprobe_binary', 'ffprobe');
        if (! $this->binaryIsAvailable($ffmpeg) || ! $this->binaryIsAvailable($ffprobe)) {
            throw new VideoProcessorUnavailable('FFmpeg and FFprobe must both be installed and configured.');
        }

        $disk = Storage::disk($diskName);
        if (! $disk->exists($storageKey)) {
            throw new RuntimeException('The uploaded video is missing from private storage.');
        }

        $workspace = rtrim(sys_get_temp_dir(), '\\/').DIRECTORY_SEPARATOR.'short-video-'.Str::uuid();
        if (! File::makeDirectory($workspace, 0700, true, true)) {
            throw new RuntimeException('A temporary video processing directory could not be created.');
        }

        $extension = strtolower(pathinfo($storageKey, PATHINFO_EXTENSION) ?: 'mp4');
        $sourcePath = $workspace.DIRECTORY_SEPARATOR.'source.'.$extension;
        $processedPath = $workspace.DIRECTORY_SEPARATOR.'processed.mp4';
        $thumbnailPath = $workspace.DIRECTORY_SEPARATOR.'thumbnail.jpg';
        $writtenKeys = [];

        try {
            $this->copyFromStorage($disk, $storageKey, $sourcePath);
            $sourceProbe = $this->probe($ffprobe, $sourcePath);
            $sourceVideo = $this->videoStream($sourceProbe);
            $audioStream = $this->audioStream($sourceProbe);
            $mustTranscode = ! $this->isCompatibleMp4($extension, $sourceVideo, $audioStream);
            $finalPath = $sourcePath;
            $finalStorageKey = $storageKey;

            if ($mustTranscode) {
                $this->transcode($ffmpeg, $sourcePath, $processedPath, $audioStream !== null);
                $finalPath = $processedPath;
                $finalStorageKey = $this->processedStorageKey($storageKey);
            }

            $finalProbe = $mustTranscode ? $this->probe($ffprobe, $finalPath) : $sourceProbe;
            $video = $this->videoStream($finalProbe);
            $durationSeconds = (float) ($finalProbe['format']['duration'] ?? 0);
            $seekSeconds = $durationSeconds > 0 ? min(1.0, $durationSeconds / 3) : 0.0;
            $this->extractThumbnail($ffmpeg, $finalPath, $thumbnailPath, $seekSeconds);

            if ($mustTranscode) {
                $this->writeToStorage($disk, $finalStorageKey, $processedPath);
                $writtenKeys[] = $finalStorageKey;
            }

            $thumbnailKey = $this->thumbnailStorageKey($storageKey);
            $this->writeToStorage($disk, $thumbnailKey, $thumbnailPath);
            $writtenKeys[] = $thumbnailKey;

            $durationMs = $durationSeconds > 0 ? (int) round($durationSeconds * 1000) : null;
            $width = (int) ($video['width'] ?? 0);
            $height = (int) ($video['height'] ?? 0);
            if ($width < 1 || $height < 1) {
                throw new RuntimeException('FFprobe did not return valid video dimensions.');
            }

            $byteSize = filesize($finalPath);
            if (! is_int($byteSize) || $byteSize < 1) {
                throw new RuntimeException('The processed video has no readable content.');
            }

            return [
                'storage_key' => $finalStorageKey,
                'mime_type' => 'video/mp4',
                'byte_size' => $byteSize,
                'duration_ms' => $durationMs,
                'width_px' => $width,
                'height_px' => $height,
                'thumbnail_key' => $thumbnailKey,
            ];
        } catch (Throwable $exception) {
            foreach ($writtenKeys as $writtenKey) {
                $disk->delete($writtenKey);
            }

            throw $exception;
        } finally {
            File::deleteDirectory($workspace);
        }
    }

    private function binaryIsAvailable(string $binary): bool
    {
        if (str_contains($binary, '/') || str_contains($binary, '\\')) {
            return is_file($binary);
        }

        return true;
    }

    private function copyFromStorage(FilesystemAdapter $disk, string $storageKey, string $localPath): void
    {
        $source = $disk->readStream($storageKey);
        if (! is_resource($source)) {
            throw new RuntimeException('The uploaded video could not be opened from private storage.');
        }

        $destination = fopen($localPath, 'wb');
        if (! is_resource($destination)) {
            fclose($source);
            throw new RuntimeException('The uploaded video could not be copied to the processing workspace.');
        }

        try {
            $copiedBytes = stream_copy_to_stream($source, $destination);
            if (! is_int($copiedBytes) || $copiedBytes < 1) {
                throw new RuntimeException('The uploaded video could not be copied to the processing workspace.');
            }
        } finally {
            fclose($source);
            fclose($destination);
        }
    }

    /** @return array<string, mixed> */
    private function probe(string $ffprobe, string $path): array
    {
        $process = new Process([
            $ffprobe,
            '-v', 'error',
            '-show_entries', 'format=duration:stream=codec_type,codec_name,width,height',
            '-of', 'json',
            $path,
        ]);
        $process->setTimeout((int) config('videos.processing_timeout_seconds', 1800));
        $process->mustRun();

        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($result)) {
            throw new RuntimeException('FFprobe returned an invalid video response.');
        }

        return $result;
    }

    /** @param array<string, mixed> $probe @return array<string, mixed> */
    private function videoStream(array $probe): array
    {
        foreach (($probe['streams'] ?? []) as $stream) {
            if (is_array($stream) && ($stream['codec_type'] ?? null) === 'video') {
                return $stream;
            }
        }

        throw new RuntimeException('The uploaded file does not contain a video stream.');
    }

    /** @param array<string, mixed> $probe @return array<string, mixed>|null */
    private function audioStream(array $probe): ?array
    {
        foreach (($probe['streams'] ?? []) as $stream) {
            if (is_array($stream) && ($stream['codec_type'] ?? null) === 'audio') {
                return $stream;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $video @param array<string, mixed>|null $audio */
    private function isCompatibleMp4(string $extension, array $video, ?array $audio): bool
    {
        return $extension === 'mp4'
            && ($video['codec_name'] ?? null) === 'h264'
            && ($audio === null || ($audio['codec_name'] ?? null) === 'aac');
    }

    private function transcode(string $ffmpeg, string $sourcePath, string $processedPath, bool $hasAudio): void
    {
        $arguments = [$ffmpeg, '-y', '-i', $sourcePath, '-map', '0:v:0'];
        if ($hasAudio) {
            $arguments = [...$arguments, '-map', '0:a:0'];
        }
        $arguments = [...$arguments,
            '-vf', "scale='min(1080,iw)':-1,pad=ceil(iw/2)*2:ceil(ih/2)*2",
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-pix_fmt', 'yuv420p',
        ];
        if ($hasAudio) {
            $arguments = [...$arguments, '-c:a', 'aac', '-b:a', '128k', '-strict', 'experimental'];
        }
        $arguments = [...$arguments, '-movflags', '+faststart', '-f', 'mp4', $processedPath];

        $process = new Process($arguments);
        $process->setTimeout((int) config('videos.processing_timeout_seconds', 1800));
        $process->mustRun();
        if (! is_file($processedPath) || filesize($processedPath) < 1) {
            throw new RuntimeException('FFmpeg did not produce a playable MP4 file.');
        }
    }

    private function extractThumbnail(string $ffmpeg, string $videoPath, string $thumbnailPath, float $seekSeconds): void
    {
        $process = new Process([
            $ffmpeg,
            '-y', '-ss', number_format($seekSeconds, 3, '.', ''), '-i', $videoPath,
            '-map', '0:v:0', '-frames:v', '1', '-vf', 'scale=480:-1', '-q:v', '5', $thumbnailPath,
        ]);
        $process->setTimeout((int) config('videos.processing_timeout_seconds', 1800));
        $process->mustRun();
        if (! is_file($thumbnailPath) || filesize($thumbnailPath) < 1) {
            throw new RuntimeException('FFmpeg did not produce a video thumbnail.');
        }
    }

    private function processedStorageKey(string $storageKey): string
    {
        $directory = str_replace('\\', '/', dirname($storageKey));
        $filename = pathinfo($storageKey, PATHINFO_FILENAME);

        return ($directory === '.' ? '' : $directory.'/').$filename.'.processed.mp4';
    }

    private function thumbnailStorageKey(string $storageKey): string
    {
        $directory = str_replace('\\', '/', dirname($storageKey));
        $filename = pathinfo($storageKey, PATHINFO_FILENAME);

        return ($directory === '.' ? '' : $directory.'/').$filename.'.jpg';
    }

    private function writeToStorage(FilesystemAdapter $disk, string $storageKey, string $localPath): void
    {
        $stream = fopen($localPath, 'rb');
        if (! is_resource($stream)) {
            throw new RuntimeException('A processed video asset could not be opened for storage.');
        }

        try {
            if (! $disk->writeStream($storageKey, $stream)) {
                throw new RuntimeException('A processed video asset could not be written to private storage.');
            }
        } finally {
            fclose($stream);
        }
    }
}
