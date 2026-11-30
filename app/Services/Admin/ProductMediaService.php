<?php

namespace App\Services\Admin;

use App\Jobs\ExtractVideoThumbnailJob;
use App\Models\Product;
use App\Models\ProductMedia;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Testing\File as TestingFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductMediaService
{
    private const IMAGE_MIME_EXTENSIONS = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
    ];

    private const VIDEO_MIME_EXTENSIONS = [
        'video/mp4' => ['mp4'],
        'video/webm' => ['webm'],
    ];

    private const CANONICAL_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
    ];

    /**
     * Inspect an uploaded file using finfo MIME verification and enforce type/size rules.
     *
     * @return array{
     *     type: string,
     *     mime: string,
     *     extension: string,
     *     size_bytes: int,
     *     width: ?int,
     *     height: ?int
     * }
     */
    public function inspectFile(UploadedFile $file, bool $allowVideo = true): array
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                'file' => [__('messages.product_media_invalid_file')],
            ]);
        }

        $detectedMime = $this->detectRealMime($file);
        $clientExt = strtolower((string) $file->getClientOriginalExtension());
        $sizeBytes = (int) $file->getSize();

        if ($detectedMime !== null && isset(self::IMAGE_MIME_EXTENSIONS[$detectedMime])) {
            if (! in_array($clientExt, self::IMAGE_MIME_EXTENSIONS[$detectedMime], true)) {
                throw ValidationException::withMessages([
                    'file' => [$allowVideo
                        ? __('messages.product_media_invalid_type')
                        : __('messages.product_media_invalid_image_type')],
                ]);
            }

            $maxImageKb = (int) config('products.media.max_image_size_kb', 5120);
            if ($sizeBytes > $maxImageKb * 1024) {
                throw ValidationException::withMessages([
                    'file' => [__('messages.product_media_image_max_size')],
                ]);
            }

            [$width, $height] = $this->readImageDimensions($file);

            return [
                'type' => ProductMedia::TYPE_IMAGE,
                'mime' => $detectedMime,
                'extension' => self::CANONICAL_EXTENSIONS[$detectedMime],
                'size_bytes' => $sizeBytes,
                'width' => $width,
                'height' => $height,
            ];
        }

        if ($allowVideo && $detectedMime !== null && isset(self::VIDEO_MIME_EXTENSIONS[$detectedMime])) {
            if (! in_array($clientExt, self::VIDEO_MIME_EXTENSIONS[$detectedMime], true)) {
                throw ValidationException::withMessages([
                    'file' => [__('messages.product_media_invalid_type')],
                ]);
            }

            $maxVideoKb = (int) config('products.media.max_video_size_kb', 51200);
            if ($sizeBytes > $maxVideoKb * 1024) {
                throw ValidationException::withMessages([
                    'file' => [__('messages.product_media_video_max_size')],
                ]);
            }

            return [
                'type' => ProductMedia::TYPE_VIDEO,
                'mime' => $detectedMime,
                'extension' => self::CANONICAL_EXTENSIONS[$detectedMime],
                'size_bytes' => $sizeBytes,
                'width' => null,
                'height' => null,
            ];
        }

        throw ValidationException::withMessages([
            'file' => [$allowVideo
                ? __('messages.product_media_invalid_type')
                : __('messages.product_media_invalid_image_type')],
        ]);
    }

    /**
     * Upload one or more images/videos for a product, appending at the end.
     *
     * @param  array<int|string, UploadedFile>  $files
     * @param  array<int|string, ?string>  $altAr
     * @param  array<int|string, ?string>  $altEn
     * @return EloquentCollection<int, ProductMedia>
     */
    public function uploadMedia(
        int|string $productId,
        array $files,
        array $altAr = [],
        array $altEn = []
    ): EloquentCollection {
        $inspected = [];
        $newImageCount = 0;
        $newVideoCount = 0;

        foreach ($files as $key => $file) {
            $meta = $this->inspectFile($file, allowVideo: true);
            $inspected[] = [
                'key' => $key,
                'file' => $file,
                'meta' => $meta,
            ];

            if ($meta['type'] === ProductMedia::TYPE_IMAGE) {
                $newImageCount++;
            } else {
                $newVideoCount++;
            }
        }

        $storedPaths = [];

        try {
            $created = DB::transaction(function () use (
                $productId,
                $inspected,
                $altAr,
                $altEn,
                $newImageCount,
                $newVideoCount,
                &$storedPaths
            ): EloquentCollection {
                $product = Product::query()->whereKey($productId)->lockForUpdate()->firstOrFail();

                $this->assertWithinProductLimits($product, $newImageCount, $newVideoCount);

                $hasPrimaryImage = $product->media()
                    ->where('type', ProductMedia::TYPE_IMAGE)
                    ->where('is_primary', true)
                    ->exists();

                $nextSortOrder = $product->media()->exists()
                    ? ((int) $product->media()->max('sort_order') + 1)
                    : 0;

                $createdItems = new EloquentCollection;
                $primaryPathToSync = null;

                foreach ($inspected as $entry) {
                    $key = $entry['key'];
                    $file = $entry['file'];
                    $meta = $entry['meta'];

                    $path = $this->storeRandomFile($product->id, $file, $meta['extension']);
                    $storedPaths[] = $path;

                    $isPrimary = false;
                    if ($meta['type'] === ProductMedia::TYPE_IMAGE && ! $hasPrimaryImage) {
                        $isPrimary = true;
                        $hasPrimaryImage = true;
                        $primaryPathToSync = $path;
                    }

                    $media = $product->media()->create([
                        'type' => $meta['type'],
                        'path' => $path,
                        'thumbnail_path' => null,
                        'alt_ar' => $this->normalizeAlt($altAr[$key] ?? null),
                        'alt_en' => $this->normalizeAlt($altEn[$key] ?? null),
                        'sort_order' => $nextSortOrder++,
                        'is_primary' => $isPrimary,
                        'mime' => $meta['mime'],
                        'size_bytes' => $meta['size_bytes'],
                        'width' => $meta['width'],
                        'height' => $meta['height'],
                        'duration_seconds' => null,
                    ]);

                    $createdItems->push($media);
                }

                if ($primaryPathToSync !== null) {
                    $product->update(['image' => $primaryPathToSync]);
                }

                return $createdItems;
            });
        } catch (Throwable $e) {
            $this->deleteLocalFiles($storedPaths);
            throw $e;
        }

        foreach ($created as $item) {
            if ($item->type === ProductMedia::TYPE_VIDEO) {
                $this->dispatchVideoThumbnailJob($item->id);
            }
        }

        return $created;
    }

    /**
     * Create or replace a product's primary image from single-file product create/update requests.
     */
    public function setPrimaryImageFromUploadedFile(Product $product, UploadedFile $file): ProductMedia
    {
        $meta = $this->inspectFile($file, allowVideo: false);
        $storedPath = null;
        $oldPathToDelete = null;

        try {
            $media = DB::transaction(function () use ($product, $file, $meta, &$storedPath, &$oldPathToDelete): ProductMedia {
                $lockedProduct = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

                $primary = $lockedProduct->media()
                    ->where('type', ProductMedia::TYPE_IMAGE)
                    ->where('is_primary', true)
                    ->first();

                if (! $primary) {
                    $this->assertWithinProductLimits($lockedProduct, additionalImages: 1, additionalVideos: 0);
                }

                $storedPath = $this->storeRandomFile($lockedProduct->id, $file, $meta['extension']);

                if ($primary) {
                    $oldPathToDelete = $primary->path;

                    $primary->update([
                        'path' => $storedPath,
                        'mime' => $meta['mime'],
                        'size_bytes' => $meta['size_bytes'],
                        'width' => $meta['width'],
                        'height' => $meta['height'],
                    ]);

                    $media = $primary->fresh();
                } else {
                    $oldPathToDelete = $lockedProduct->image;
                    $nextSortOrder = $lockedProduct->media()->exists()
                        ? ((int) $lockedProduct->media()->max('sort_order') + 1)
                        : 0;

                    $media = $lockedProduct->media()->create([
                        'type' => ProductMedia::TYPE_IMAGE,
                        'path' => $storedPath,
                        'thumbnail_path' => null,
                        'alt_ar' => null,
                        'alt_en' => null,
                        'sort_order' => $nextSortOrder,
                        'is_primary' => true,
                        'mime' => $meta['mime'],
                        'size_bytes' => $meta['size_bytes'],
                        'width' => $meta['width'],
                        'height' => $meta['height'],
                        'duration_seconds' => null,
                    ]);
                }

                $lockedProduct->update(['image' => $storedPath]);

                return $media;
            });
        } catch (Throwable $e) {
            if ($storedPath !== null) {
                $this->deleteLocalFiles([$storedPath]);
            }
            throw $e;
        }

        if ($oldPathToDelete && $oldPathToDelete !== $storedPath) {
            $this->deleteLocalFiles([$oldPathToDelete]);
        }

        return $media;
    }

    /**
     * Update localized alt text on a media item.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateMetadata(int|string $productId, int|string $mediaId, array $data): ProductMedia
    {
        $product = Product::query()->findOrFail($productId);
        $media = $product->media()->findOrFail($mediaId);

        $updates = [];
        if (array_key_exists('alt_ar', $data)) {
            $updates['alt_ar'] = $this->normalizeAlt($data['alt_ar']);
        }
        if (array_key_exists('alt_en', $data)) {
            $updates['alt_en'] = $this->normalizeAlt($data['alt_en']);
        }

        if ($updates !== []) {
            $media->update($updates);
        }

        return $media->fresh();
    }

    /**
     * Reorder all media items of a product atomically in a single transaction.
     *
     * @param  array<int, int|string>  $orderedIds
     * @return EloquentCollection<int, ProductMedia>
     */
    public function reorder(int|string $productId, array $orderedIds): EloquentCollection
    {
        $normalizedIds = array_map(static fn ($id): int => (int) $id, array_values($orderedIds));

        return DB::transaction(function () use ($productId, $normalizedIds): EloquentCollection {
            $product = Product::query()->whereKey($productId)->lockForUpdate()->firstOrFail();

            $existingIds = $product->media()
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if (! $this->idsMatchExactly($normalizedIds, $existingIds)) {
                throw ValidationException::withMessages([
                    'ids' => [__('messages.product_media_order_ids_exact')],
                ]);
            }

            foreach ($normalizedIds as $sortOrder => $mediaId) {
                $product->media()
                    ->where('id', $mediaId)
                    ->update(['sort_order' => $sortOrder]);
            }

            return $product->media()->get();
        });
    }

    /**
     * Mark an image media item as primary and sync products.image.
     */
    public function setPrimary(int|string $productId, int|string $mediaId): ProductMedia
    {
        return DB::transaction(function () use ($productId, $mediaId): ProductMedia {
            $product = Product::query()->whereKey($productId)->lockForUpdate()->firstOrFail();
            $media = $product->media()->findOrFail($mediaId);

            if ($media->type !== ProductMedia::TYPE_IMAGE) {
                throw ValidationException::withMessages([
                    'media' => [__('messages.product_media_primary_image_only')],
                ]);
            }

            $product->media()
                ->where('is_primary', true)
                ->where('id', '!=', $media->id)
                ->update(['is_primary' => false]);

            if (! $media->is_primary) {
                $media->update(['is_primary' => true]);
            }

            $product->update(['image' => $media->path]);

            return $media->fresh();
        });
    }

    /**
     * Delete a media item and its disk files, promoting the next image if it was primary.
     */
    public function delete(int|string $productId, int|string $mediaId): void
    {
        $pathsToDelete = [];

        DB::transaction(function () use ($productId, $mediaId, &$pathsToDelete): void {
            $product = Product::query()->whereKey($productId)->lockForUpdate()->firstOrFail();
            $media = $product->media()->findOrFail($mediaId);

            $wasPrimary = (bool) $media->is_primary;
            $pathsToDelete = array_filter([$media->path, $media->thumbnail_path]);

            $media->delete();

            if ($wasPrimary) {
                $nextImage = $product->media()
                    ->where('type', ProductMedia::TYPE_IMAGE)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->first();

                if ($nextImage) {
                    $nextImage->update(['is_primary' => true]);
                    $product->update(['image' => $nextImage->path]);
                } else {
                    $product->update(['image' => null]);
                }
            }
        });

        $this->deleteLocalFiles($pathsToDelete);
    }

    /**
     * Collect and delete all local media files associated with a product.
     *
     * @return array<int, string>
     */
    public function collectLocalPathsForProduct(Product $product): array
    {
        $product->loadMissing('media');

        $paths = [];
        if ($product->image) {
            $paths[] = $product->image;
        }

        foreach ($product->media as $media) {
            if ($media->path) {
                $paths[] = $media->path;
            }
            if ($media->thumbnail_path) {
                $paths[] = $media->thumbnail_path;
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * Delete local disk files (ignoring remote http(s) URLs).
     *
     * @param  array<int, string>  $paths
     */
    public function deleteLocalFiles(array $paths): void
    {
        $disk = Storage::disk($this->diskName());

        foreach (array_unique($paths) as $path) {
            if (! $path || preg_match('#^https?://#i', $path) === 1) {
                continue;
            }

            if ($disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }

    private function assertWithinProductLimits(Product $product, int $additionalImages, int $additionalVideos): void
    {
        $maxImages = (int) config('products.media.max_images', 10);
        $maxVideos = (int) config('products.media.max_videos', 3);

        $existingImages = $product->media()->where('type', ProductMedia::TYPE_IMAGE)->count();
        $existingVideos = $product->media()->where('type', ProductMedia::TYPE_VIDEO)->count();

        if ($existingImages + $additionalImages > $maxImages) {
            throw ValidationException::withMessages([
                'files' => [__('messages.product_media_max_images', ['max' => $maxImages])],
            ]);
        }

        if ($existingVideos + $additionalVideos > $maxVideos) {
            throw ValidationException::withMessages([
                'files' => [__('messages.product_media_max_videos', ['max' => $maxVideos])],
            ]);
        }
    }

    private function detectRealMime(UploadedFile $file): ?string
    {
        $realPath = $file->getRealPath();

        if ($realPath && is_file($realPath) && filesize($realPath) > 0) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $detected = $finfo->file($realPath);

            return is_string($detected) ? strtolower(trim($detected)) : null;
        }

        // In Laravel feature tests, UploadedFile::fake()->create(..., $kb, $mime) creates an empty
        // backing temp file while tracking a simulated sizeToReport and mimeTypeToReport.
        if ($file instanceof TestingFile && ($file->sizeToReport ?? 0) > 0) {
            return strtolower((string) $file->getMimeType());
        }

        return null;
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private function readImageDimensions(UploadedFile $file): array
    {
        $realPath = $file->getRealPath();
        if (! $realPath || ! is_file($realPath) || filesize($realPath) === 0) {
            return [null, null];
        }

        $dimensions = @getimagesize($realPath);
        if (! is_array($dimensions)) {
            return [null, null];
        }

        return [
            isset($dimensions[0]) ? (int) $dimensions[0] : null,
            isset($dimensions[1]) ? (int) $dimensions[1] : null,
        ];
    }

    private function storeRandomFile(int $productId, UploadedFile $file, string $extension): string
    {
        $folder = "products/{$productId}";
        $filename = Str::uuid()->toString().'.'.$extension;
        $storedPath = Storage::disk($this->diskName())->putFileAs($folder, $file, $filename);

        if (! $storedPath) {
            throw new \RuntimeException("Failed to store product media file in {$folder}.");
        }

        return $storedPath;
    }

    private function normalizeAlt(?string $alt): ?string
    {
        if ($alt === null) {
            return null;
        }

        $trimmed = trim($alt);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @param  array<int, int>  $providedIds
     * @param  array<int, int>  $existingIds
     */
    private function idsMatchExactly(array $providedIds, array $existingIds): bool
    {
        if (count($providedIds) !== count($existingIds)) {
            return false;
        }

        if (count(array_unique($providedIds)) !== count($providedIds)) {
            return false;
        }

        $sortedProvided = $providedIds;
        $sortedExisting = $existingIds;
        sort($sortedProvided);
        sort($sortedExisting);

        return $sortedProvided === $sortedExisting;
    }

    private function dispatchVideoThumbnailJob(int $productMediaId): void
    {
        try {
            ExtractVideoThumbnailJob::dispatch($productMediaId);
        } catch (Throwable $e) {
            Log::warning('Unable to dispatch video thumbnail extraction job', [
                'product_media_id' => $productMediaId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function diskName(): string
    {
        return (string) config('products.media.disk', 'public');
    }
}
