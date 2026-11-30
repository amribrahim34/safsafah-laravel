<?php

namespace App\Http\Resources\Concerns;

use App\Http\Controllers\App\ProductController as AppProductController;
use App\Http\Controllers\Website\ProductController as WebsiteProductController;
use App\Models\ProductMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

trait FormatsProductMedia
{
    private bool $includeMedia = false;

    public function withMedia(bool $include = true): static
    {
        $this->includeMedia = $include;

        return $this;
    }

    protected function shouldIncludeMedia(Request $request): bool
    {
        if ($this->includeMedia) {
            return true;
        }

        $route = $request->route();
        if (! $route) {
            return false;
        }

        return $route->getActionMethod() === 'show' && in_array(
            $route->getControllerClass(),
            [WebsiteProductController::class, AppProductController::class],
            true
        );
    }

    /**
     * Resolve the primary image URL, falling back to products.image when no media rows exist.
     */
    protected function resolvePrimaryImageUrl(): ?string
    {
        $mediaItems = $this->orderedMediaCollection();

        if ($mediaItems->isEmpty()) {
            return $this->image_url;
        }

        $images = $mediaItems
            ->where('type', ProductMedia::TYPE_IMAGE)
            ->values();

        if ($images->isEmpty()) {
            return $this->image_url;
        }

        $primary = $images->firstWhere('is_primary', true);

        return ($primary ?? $images->first())->url ?? $this->image_url;
    }

    /**
     * Ordered image URLs: primary image first, then remaining images by sort_order.
     * Falls back to [image] when no media rows exist.
     *
     * @return array<int, string>
     */
    protected function resolvePublicImages(): array
    {
        $mediaItems = $this->orderedMediaCollection();

        if ($mediaItems->isEmpty()) {
            return $this->image_url ? [$this->image_url] : [];
        }

        $images = $mediaItems
            ->where('type', ProductMedia::TYPE_IMAGE)
            ->values();

        if ($images->isEmpty()) {
            return $this->image_url ? [$this->image_url] : [];
        }

        $primary = $images->firstWhere('is_primary', true);

        if ($primary) {
            $images = collect([$primary])
                ->concat($images->reject(static fn (ProductMedia $item): bool => $item->id === $primary->id))
                ->values();
        }

        return $images
            ->map(static fn (ProductMedia $item): ?string => $item->url)
            ->filter(static fn (?string $url): bool => $url !== null && $url !== '')
            ->values()
            ->all();
    }

    /**
     * Display-ordered public media items for the product show endpoint.
     * Mixed images and videos in sort_order, with primary image at index 0.
     *
     * @return array<int, array{type: string, url: ?string, thumbnail: ?string, alt: ?string}>
     */
    protected function resolvePublicMedia(): array
    {
        $mediaItems = $this->orderedMediaCollection();

        if ($mediaItems->isEmpty()) {
            if (! $this->image_url) {
                return [];
            }

            return [[
                'type' => ProductMedia::TYPE_IMAGE,
                'url' => $this->image_url,
                'thumbnail' => null,
                'alt' => null,
            ]];
        }

        $primaryImage = $mediaItems->first(
            static fn (ProductMedia $item): bool => $item->type === ProductMedia::TYPE_IMAGE && $item->is_primary
        );

        $ordered = $primaryImage
            ? collect([$primaryImage])
                ->concat($mediaItems->reject(static fn (ProductMedia $item): bool => $item->id === $primaryImage->id))
                ->values()
            : $mediaItems;

        $locale = app()->getLocale();

        return $ordered->map(static function (ProductMedia $item) use ($locale): array {
            return [
                'type' => $item->type,
                'url' => $item->url,
                'thumbnail' => $item->thumbnail_url,
                'alt' => $locale === 'ar' ? $item->alt_ar : $item->alt_en,
            ];
        })->values()->all();
    }

    /**
     * @return Collection<int, ProductMedia>
     */
    private function orderedMediaCollection(): Collection
    {
        $items = $this->resource->relationLoaded('media')
            ? $this->resource->getRelation('media')
            : $this->resource->media()->get();

        return $items
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->values();
    }
}
