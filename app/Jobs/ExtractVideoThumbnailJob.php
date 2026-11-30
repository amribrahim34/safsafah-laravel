<?php

namespace App\Jobs;

use App\Models\ProductMedia;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ExtractVideoThumbnailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $productMediaId) {}

    public function handle(): void
    {
        $media = ProductMedia::query()->find($this->productMediaId);

        if (! $media || $media->type !== ProductMedia::TYPE_VIDEO) {
            return;
        }

        $diskName = (string) config('products.media.disk', 'public');
        $disk = Storage::disk($diskName);

        if (! $media->path || ! $disk->exists($media->path)) {
            return;
        }

        $ffmpegBin = (string) config('products.media.ffmpeg_bin', 'ffmpeg');
        $ffprobeBin = (string) config('products.media.ffprobe_bin', 'ffprobe');
        $inputPath = $disk->path($media->path);

        if (! $this->isBinaryAvailable($ffmpegBin)) {
            return;
        }

        $updates = [];

        if ($this->isBinaryAvailable($ffprobeBin)) {
            $updates = array_merge($updates, $this->probeMetadata($ffprobeBin, $inputPath));
        }

        $tempThumb = sys_get_temp_dir().'/safsafah-thumb-'.Str::uuid()->toString().'.jpg';

        try {
            $extracted = $this->extractFrame($ffmpegBin, $inputPath, $tempThumb, '00:00:01')
                || $this->extractFrame($ffmpegBin, $inputPath, $tempThumb, '00:00:00');

            if ($extracted && is_file($tempThumb) && filesize($tempThumb) > 0) {
                $thumbPath = "products/{$media->product_id}/".Str::uuid()->toString().'-thumb.jpg';
                $contents = @file_get_contents($tempThumb);

                if ($contents !== false && $disk->put($thumbPath, $contents)) {
                    $updates['thumbnail_path'] = $thumbPath;
                }
            }
        } catch (Throwable $e) {
            Log::warning('Failed to extract video thumbnail', [
                'product_media_id' => $media->id,
                'error' => $e->getMessage(),
            ]);
        } finally {
            if (is_file($tempThumb)) {
                @unlink($tempThumb);
            }
        }

        if ($updates !== []) {
            $media->update($updates);
        }
    }

    private function isBinaryAvailable(string $binary): bool
    {
        try {
            return Process::run([$binary, '-version'])->successful();
        } catch (Throwable) {
            return false;
        }
    }

    private function extractFrame(string $ffmpegBin, string $inputPath, string $outputPath, string $timestamp): bool
    {
        try {
            $result = Process::run([
                $ffmpegBin,
                '-y',
                '-ss',
                $timestamp,
                '-i',
                $inputPath,
                '-frames:v',
                '1',
                '-q:v',
                '2',
                $outputPath,
            ]);

            return $result->successful() && is_file($outputPath) && filesize($outputPath) > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array{width?: int, height?: int, duration_seconds?: int}
     */
    private function probeMetadata(string $ffprobeBin, string $inputPath): array
    {
        try {
            $result = Process::run([
                $ffprobeBin,
                '-v',
                'quiet',
                '-print_format',
                'json',
                '-show_format',
                '-show_streams',
                $inputPath,
            ]);

            if (! $result->successful()) {
                return [];
            }

            $decoded = json_decode($result->output(), true);
            if (! is_array($decoded)) {
                return [];
            }

            $meta = [];
            foreach ($decoded['streams'] ?? [] as $stream) {
                if (($stream['codec_type'] ?? null) === 'video') {
                    if (isset($stream['width']) && (int) $stream['width'] > 0) {
                        $meta['width'] = (int) $stream['width'];
                    }
                    if (isset($stream['height']) && (int) $stream['height'] > 0) {
                        $meta['height'] = (int) $stream['height'];
                    }
                    break;
                }
            }

            if (isset($decoded['format']['duration']) && is_numeric($decoded['format']['duration'])) {
                $meta['duration_seconds'] = max(0, (int) round((float) $decoded['format']['duration']));
            }

            return $meta;
        } catch (Throwable) {
            return [];
        }
    }
}
