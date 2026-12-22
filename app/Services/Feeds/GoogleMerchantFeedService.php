<?php

namespace App\Services\Feeds;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Models\Setting;
use App\Rules\ValidGtin;
use App\Support\ProductSeoTitle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use XMLWriter;

class GoogleMerchantFeedService
{
    private const GOOGLE_NS = 'http://base.google.com/ns/1.0';

    /**
     * Get the supported feed locales.
     *
     * @return array<int, string>
     */
    public function supportedLocales(): array
    {
        return config('feeds.google_merchant.locales', ['en', 'ar']);
    }

    /**
     * Resolve the cached file path for a given locale and format.
     */
    public function getFeedFilePath(string $locale, string $format = 'xml'): string
    {
        $this->assertSupportedLocale($locale);
        $this->assertSupportedFormat($format);

        $directory = rtrim((string) config('feeds.google_merchant.storage_directory', storage_path('app/public/feeds')), '/');

        return "{$directory}/google-merchant-{$locale}.{$format}";
    }

    /**
     * Ensure the cached feed file exists, generating it on demand if missing.
     */
    public function ensureFeedExists(string $locale, string $format = 'xml'): string
    {
        $path = $this->getFeedFilePath($locale, $format);

        if (is_file($path)) {
            return $path;
        }

        $lock = Cache::lock("feeds:google-merchant:{$locale}", 60);

        $lock->block(30, function () use ($locale, $path): void {
            if (! is_file($path)) {
                $this->generate($locale);
            }
        });

        return $path;
    }

    /**
     * Generate feed files for all configured locales.
     *
     * @return array<string, array<string, mixed>>
     */
    public function generateAll(): array
    {
        $results = [];

        foreach ($this->supportedLocales() as $locale) {
            $results[$locale] = $this->generate($locale);
        }

        return $results;
    }

    /**
     * Generate and cache both XML and TSV feed files for a single locale.
     *
     * @return array<string, mixed>
     */
    public function generate(string $locale): array
    {
        $this->assertSupportedLocale($locale);

        $xmlPath = $this->getFeedFilePath($locale, 'xml');
        $tsvPath = $this->getFeedFilePath($locale, 'tsv');
        $directory = dirname($xmlPath);

        File::ensureDirectoryExists($directory);

        $xmlTmpPath = $xmlPath.'.tmp.'.uniqid('', true);
        $tsvTmpPath = $tsvPath.'.tmp.'.uniqid('', true);

        $shippingConfig = $this->resolveShippingConfig();
        $categoriesById = Category::query()->get()->keyBy('id');
        $chunkSize = max(1, (int) config('feeds.google_merchant.chunk_size', 200));

        $total = 0;
        $written = 0;
        $skipped = 0;
        $skipReasons = [];

        $writer = new XMLWriter;
        if (! $writer->openUri($xmlTmpPath)) {
            throw new RuntimeException("Unable to open temporary XML feed file for writing: {$xmlTmpPath}");
        }

        $tsvHandle = fopen($tsvTmpPath, 'wb');
        if ($tsvHandle === false) {
            @unlink($xmlTmpPath);
            throw new RuntimeException("Unable to open temporary TSV feed file for writing: {$tsvTmpPath}");
        }

        try {
            $this->startXmlDocument($writer, $locale);
            $this->writeTsvHeader($tsvHandle);

            Product::query()
                ->with(['brand', 'categories', 'media', 'activeIngredients', 'skinConcerns', 'skinTypes'])
                ->lazyById($chunkSize)
                ->each(function (Product $product) use (
                    $locale,
                    $shippingConfig,
                    $categoriesById,
                    $writer,
                    $tsvHandle,
                    &$total,
                    &$written,
                    &$skipped,
                    &$skipReasons
                ): void {
                    $total++;

                    try {
                        $mapped = $this->mapProduct($product, $locale, $shippingConfig, $categoriesById);

                        if ($mapped['skip_reason'] !== null) {
                            $reason = $mapped['skip_reason'];
                            $skipped++;
                            $skipReasons[$reason] = ($skipReasons[$reason] ?? 0) + 1;

                            Log::warning('Skipped product in Google Merchant feed', [
                                'product_id' => $product->id,
                                'locale' => $locale,
                                'reason' => $reason,
                            ]);

                            return;
                        }

                        $this->writeXmlItem($writer, $mapped['item']);
                        $this->writeTsvRow($tsvHandle, $mapped['item']);
                        $written++;
                    } catch (Throwable $e) {
                        $skipped++;
                        $skipReasons['unexpected_error'] = ($skipReasons['unexpected_error'] ?? 0) + 1;

                        Log::error('Failed to process product for Google Merchant feed', [
                            'product_id' => $product->id,
                            'locale' => $locale,
                            'error' => $e->getMessage(),
                        ]);
                    }
                });

            $this->endXmlDocument($writer);
            fclose($tsvHandle);
            $tsvHandle = null;

            if (! @rename($xmlTmpPath, $xmlPath)) {
                throw new RuntimeException("Unable to move temporary XML feed to {$xmlPath}");
            }

            if (! @rename($tsvTmpPath, $tsvPath)) {
                throw new RuntimeException("Unable to move temporary TSV feed to {$tsvPath}");
            }
        } catch (Throwable $e) {
            if (is_resource($tsvHandle)) {
                fclose($tsvHandle);
            }
            @unlink($xmlTmpPath);
            @unlink($tsvTmpPath);

            throw $e;
        }

        $stats = [
            'locale' => $locale,
            'total' => $total,
            'written' => $written,
            'skipped' => $skipped,
            'skip_reasons' => $skipReasons,
            'xml_path' => $xmlPath,
            'tsv_path' => $tsvPath,
        ];

        Log::info('Generated Google Merchant feed', $stats);

        return $stats;
    }

    /**
     * Resolve stock availability for a product: products switched off in the admin are reported
     * as out of stock, the rest use the configured default.
     */
    public function resolveAvailability(Product $product): string
    {
        if (! $product->is_available) {
            return 'out_of_stock';
        }

        return (string) config('feeds.google_merchant.availability', 'in_stock');
    }

    /**
     * Map a product into Google Merchant feed attributes or return a skip reason.
     *
     * @param  array<string, mixed>  $shippingConfig
     * @param  Collection<int, Category>  $categoriesById
     * @return array{skip_reason: ?string, item: ?array<string, mixed>}
     */
    private function mapProduct(
        Product $product,
        string $locale,
        array $shippingConfig,
        Collection $categoriesById
    ): array {
        $rawTitle = $locale === 'ar'
            ? ProductSeoTitle::merchantTitle($product) ?? $product->name_ar
            : $product->name_en;
        $title = $this->cleanTitle($rawTitle);
        if ($title === '') {
            return ['skip_reason' => 'missing_title', 'item' => null];
        }

        $rawSlug = $locale === 'ar' ? $product->slug_ar : $product->slug_en;
        $slug = trim((string) $rawSlug, " \t\n\r\0\x0B/");
        if ($slug === '') {
            return ['skip_reason' => 'missing_slug', 'item' => null];
        }

        $imageLink = $this->resolveImageUrl($product);
        if ($imageLink === null) {
            return ['skip_reason' => 'missing_image', 'item' => null];
        }

        $additionalImageLinks = $this->resolveAdditionalImageUrls($product, $imageLink);
        $videoLink = trim((string) $product->video_url);
        $videoLink = $videoLink !== '' ? $videoLink : null;

        if ($product->price === null || ! is_numeric($product->price) || round((float) $product->price, 2) <= 0.0) {
            return ['skip_reason' => 'invalid_price', 'item' => null];
        }

        $frontendUrl = rtrim((string) config('feeds.google_merchant.frontend_url', 'https://safsafah.com'), '/');
        $currency = (string) config('feeds.google_merchant.currency', 'EGP');
        $timezone = (string) config('feeds.google_merchant.timezone', 'Africa/Cairo');

        $regularPrice = round((float) $product->price, 2);
        $finalPrice = round((float) $product->final_price, 2);
        $hasActiveSale = $finalPrice > 0.0
            && $finalPrice < $regularPrice
            && $product->discount_starts_at !== null
            && $product->discount_ends_at !== null;

        $salePrice = $hasActiveSale ? $this->formatPrice($finalPrice, $currency) : null;
        $saleEffectiveDate = $hasActiveSale
            ? $product->discount_starts_at->copy()->timezone($timezone)->toIso8601String()
                .'/'
                .$product->discount_ends_at->copy()->timezone($timezone)->toIso8601String()
            : null;

        $effectivePrice = $hasActiveSale ? $finalPrice : $regularPrice;
        $shippingFee = $effectivePrice >= $shippingConfig['free_threshold'] ? 0.0 : $shippingConfig['fee'];

        $sku = trim((string) $product->sku);
        $id = $sku !== '' ? $sku : 'P'.$product->id;

        $ingredients = $this->resolveLocalizedAttributeNames($product->activeIngredients, $locale);
        $concerns = $this->resolveLocalizedAttributeNames($product->skinConcerns, $locale);
        $skinTypes = $this->resolveLocalizedAttributeNames($product->skinTypes, $locale);

        $rawDescription = $locale === 'ar' ? $product->description_ar : $product->description_en;
        $description = $this->buildFeedDescription($rawDescription, $title, $locale, $ingredients, $concerns, $skinTypes);
        $productDetails = $this->buildProductDetails($locale, $ingredients, $concerns, $skinTypes);
        $productHighlights = $this->buildProductHighlights($locale, $ingredients, $concerns, $skinTypes);

        $rawBrand = $locale === 'ar' ? $product->brand?->name_ar : $product->brand?->name_en;
        $brandName = $this->stripAndNormalizeText($rawBrand);
        $brandName = $brandName !== '' ? $brandName : null;

        $rawGtin = trim((string) $product->gtin);
        $gtin = ($rawGtin !== '' && ValidGtin::isValid($rawGtin)) ? $rawGtin : null;

        $categoryChains = $this->resolveCategoryChains($product, $categoriesById);
        $productTypes = $this->formatProductTypes($categoryChains, $locale);
        $googleProductCategory = $this->resolveGoogleProductCategory($categoryChains);

        return [
            'skip_reason' => null,
            'item' => [
                'id' => $id,
                'title' => $title,
                'description' => $description,
                'link' => "{$frontendUrl}/{$locale}/product/{$slug}",
                'image_link' => $imageLink,
                'additional_image_links' => $additionalImageLinks,
                'video_link' => $videoLink,
                'availability' => $this->resolveAvailability($product),
                'price' => $this->formatPrice($regularPrice, $currency),
                'sale_price' => $salePrice,
                'sale_price_effective_date' => $saleEffectiveDate,
                'brand' => $brandName,
                'gtin' => $gtin,
                'condition' => 'new',
                'identifier_exists' => $gtin !== null ? 'yes' : 'no',
                'google_product_category' => $googleProductCategory,
                'product_types' => $productTypes,
                'product_details' => $productDetails,
                'product_highlights' => $productHighlights,
                'shipping' => [
                    'country' => $shippingConfig['country'],
                    'service' => $shippingConfig['service'],
                    'price' => $this->formatPrice($shippingFee, $currency),
                    'min_handling_time' => $shippingConfig['min_handling_time'],
                    'max_handling_time' => $shippingConfig['max_handling_time'],
                    'min_transit_time' => $shippingConfig['min_transit_time'],
                    'max_transit_time' => $shippingConfig['max_transit_time'],
                ],
                'ships_from_country' => $shippingConfig['country'],
            ],
        ];
    }

    /**
     * Resolve Egypt-only shipping configuration from settings (if columns exist) or config/feeds.php.
     *
     * @return array<string, mixed>
     */
    private function resolveShippingConfig(): array
    {
        $defaults = config('feeds.google_merchant.shipping');
        $settingAttributes = $this->loadSettingAttributes();

        return [
            'country' => (string) ($defaults['country'] ?? 'EG'),
            'service' => (string) ($defaults['service'] ?? 'Standard'),
            'fee' => (float) ($settingAttributes['shipping_fee']
                ?? $settingAttributes['shipping_cost']
                ?? $defaults['fee']
                ?? 50.0),
            'free_threshold' => (float) ($settingAttributes['free_shipping_threshold']
                ?? $defaults['free_threshold']
                ?? 2000.0),
            'min_handling_time' => (int) ($settingAttributes['min_handling_time']
                ?? $defaults['min_handling_time']
                ?? 0),
            'max_handling_time' => (int) ($settingAttributes['max_handling_time']
                ?? $defaults['max_handling_time']
                ?? 1),
            'min_transit_time' => (int) ($settingAttributes['min_transit_time']
                ?? $defaults['min_transit_time']
                ?? 1),
            'max_transit_time' => (int) ($settingAttributes['max_transit_time']
                ?? $defaults['max_transit_time']
                ?? 5),
        ];
    }

    /**
     * Safely load raw setting attributes without triggering missing-attribute errors.
     *
     * @return array<string, mixed>
     */
    private function loadSettingAttributes(): array
    {
        try {
            $setting = Setting::query()->first();

            return $setting ? $setting->getAttributes() : [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Resolve an absolute HTTPS image URL for a product.
     */
    private function resolveImageUrl(Product $product): ?string
    {
        return $this->resolveAbsoluteHttpsImageUrl($product->image);
    }

    /**
     * Resolve up to 10 non-primary absolute HTTPS image URLs for additional_image_link.
     *
     * @return array<int, string>
     */
    private function resolveAdditionalImageUrls(Product $product, string $primaryImageUrl): array
    {
        $mediaItems = $product->relationLoaded('media')
            ? $product->media
            : $product->media()->get();

        $images = $mediaItems
            ->where('type', ProductMedia::TYPE_IMAGE)
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->values();

        if ($images->isEmpty()) {
            return [];
        }

        $primaryMedia = $images->firstWhere('is_primary', true);
        $urls = [];

        foreach ($images as $media) {
            if ($primaryMedia && $media->id === $primaryMedia->id) {
                continue;
            }

            $url = $this->resolveAbsoluteHttpsImageUrl($media->path);
            if ($url === null || $url === $primaryImageUrl || in_array($url, $urls, true)) {
                continue;
            }

            $urls[] = $url;
            if (count($urls) >= 10) {
                break;
            }
        }

        return $urls;
    }

    private function resolveAbsoluteHttpsImageUrl(?string $rawPath): ?string
    {
        $rawImage = trim((string) $rawPath);

        if ($rawImage === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $rawImage) === 1) {
            $url = preg_replace('#^http://#i', 'https://', $rawImage) ?? $rawImage;
        } else {
            $assetUrl = rtrim((string) config('feeds.google_merchant.asset_url', 'https://api.safsafah.com'), '/');
            $url = $assetUrl.'/storage/'.ltrim($rawImage, '/');
        }

        $url = str_replace(' ', '%20', $url);

        if (! str_starts_with($url, 'https://')) {
            return null;
        }

        return $url;
    }

    /**
     * Build deduplicated ancestor chains (root to leaf) for a product's attached categories.
     *
     * @param  Collection<int, Category>  $categoriesById
     * @return array<int, array<int, Category>>
     */
    private function resolveCategoryChains(Product $product, Collection $categoriesById): array
    {
        $chains = [];

        foreach ($product->categories as $category) {
            $chain = [];
            $visited = [];
            $current = $categoriesById->get($category->id) ?? $category;

            while ($current !== null && ! isset($visited[$current->id])) {
                $visited[$current->id] = true;
                array_unshift($chain, $current);
                $current = $current->parent_id ? $categoriesById->get((int) $current->parent_id) : null;
            }

            if ($chain !== []) {
                $chains[] = $chain;
            }
        }

        if (count($chains) <= 1) {
            return $chains;
        }

        // Remove chains that are strict prefixes of a deeper attached category chain.
        $filtered = [];
        foreach ($chains as $index => $chain) {
            $ids = array_map(static fn (Category $c): int => $c->id, $chain);
            $isPrefix = false;

            foreach ($chains as $otherIndex => $otherChain) {
                if ($index === $otherIndex || count($otherChain) <= count($chain)) {
                    continue;
                }

                $otherIds = array_slice(
                    array_map(static fn (Category $c): int => $c->id, $otherChain),
                    0,
                    count($ids)
                );

                if ($ids === $otherIds) {
                    $isPrefix = true;
                    break;
                }
            }

            if (! $isPrefix) {
                $filtered[] = $chain;
            }
        }

        usort($filtered, static fn (array $a, array $b): int => count($b) <=> count($a));

        return $filtered;
    }

    /**
     * Format product category paths joined with " > " in the feed language.
     *
     * @param  array<int, array<int, Category>>  $chains
     * @return array<int, string>
     */
    private function formatProductTypes(array $chains, string $locale): array
    {
        $types = [];

        foreach ($chains as $chain) {
            $names = [];
            foreach ($chain as $category) {
                $rawName = $locale === 'ar'
                    ? ($category->name_ar ?: $category->name_en)
                    : ($category->name_en ?: $category->name_ar);
                $name = $this->stripAndNormalizeText($rawName);
                if ($name !== '') {
                    $names[] = $name;
                }
            }

            if ($names !== []) {
                $formatted = implode(' > ', $names);
                if (! in_array($formatted, $types, true)) {
                    $types[] = $formatted;
                }
            }
        }

        return $types;
    }

    /**
     * Resolve the Google Product Taxonomy string from the product's category hierarchy
     * (walking from deepest admin category up to root).
     *
     * @param  array<int, array<int, Category>>  $chains
     */
    private function resolveGoogleProductCategory(array $chains): string
    {
        $default = (string) config(
            'feeds.google_merchant.google_product_category.default',
            'Health & Beauty > Personal Care > Cosmetics > Skin Care'
        );
        $rawMap = config('feeds.google_merchant.google_product_category.map', []);
        $map = [];
        foreach ($rawMap as $key => $value) {
            $normalizedKey = $this->normalizeTaxonomyKey((string) $key);
            if ($normalizedKey !== '') {
                $map[$normalizedKey] = (string) $value;
            }
        }
        $keywords = config('feeds.google_merchant.google_product_category.keywords', []);

        foreach ($chains as $chain) {
            $slugParts = [];
            $enParts = [];
            $arParts = [];
            $prefixPaths = [];

            foreach ($chain as $category) {
                $slugKey = $this->normalizeTaxonomyKey((string) $category->slug);
                $enKey = $this->normalizeTaxonomyKey((string) $category->name_en);
                $arKey = $this->normalizeTaxonomyKey((string) $category->name_ar);

                if ($slugKey !== '') {
                    $slugParts[] = $slugKey;
                }
                if ($enKey !== '') {
                    $enParts[] = $enKey;
                }
                if ($arKey !== '') {
                    $arParts[] = $arKey;
                }

                $prefixPaths[] = [
                    'category' => $category,
                    'paths' => array_filter([
                        $slugParts !== [] ? implode(' > ', $slugParts) : '',
                        $enParts !== [] ? implode(' > ', $enParts) : '',
                        $arParts !== [] ? implode(' > ', $arParts) : '',
                    ]),
                    'keys' => array_filter([$slugKey, $enKey, $arKey]),
                ];
            }

            foreach (array_reverse($prefixPaths) as $node) {
                foreach ($node['paths'] as $pathKey) {
                    if (isset($map[$pathKey])) {
                        return $map[$pathKey];
                    }
                }

                foreach ($node['keys'] as $key) {
                    if (isset($map[$key])) {
                        return $map[$key];
                    }
                }

                foreach ($keywords as $keyword => $taxonomy) {
                    $needle = $this->normalizeTaxonomyKey((string) $keyword);
                    if ($needle === '') {
                        continue;
                    }

                    foreach ($node['keys'] as $haystack) {
                        $normalizedHaystack = str_replace('-', ' ', $haystack);
                        if (str_contains($haystack, $needle) || str_contains($normalizedHaystack, $needle)) {
                            return (string) $taxonomy;
                        }
                    }
                }
            }
        }

        return $default;
    }

    private function normalizeTaxonomyKey(string $value): string
    {
        $normalized = preg_replace('/\s*>\s*/u', ' > ', trim($value)) ?? trim($value);
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;

        return mb_strtolower($normalized, 'UTF-8');
    }

    private function cleanTitle(?string $value): string
    {
        $text = $this->stripAndNormalizeText($value);

        if ($text === '') {
            return '';
        }

        // Normalize all-caps Latin titles without altering mixed-case or Arabic titles with acronyms like SPF50.
        if (
            preg_match('/\p{Lu}/u', $text) === 1
            && preg_match('/\p{Ll}/u', $text) === 0
            && preg_match('/\p{Arabic}/u', $text) === 0
        ) {
            $text = mb_convert_case($text, MB_CASE_TITLE, 'UTF-8');
        }

        return trim(mb_substr($text, 0, 150, 'UTF-8'));
    }

    private function cleanDescription(?string $value, string $fallbackTitle): string
    {
        $text = $this->stripAndNormalizeText($value);

        if ($text === '') {
            return trim(mb_substr($fallbackTitle, 0, 5000, 'UTF-8'));
        }

        return trim(mb_substr($text, 0, 5000, 'UTF-8'));
    }

    /**
     * Extract, clean, and deduplicate localized attribute names from a related collection.
     *
     * @param  Collection<int, mixed>  $items
     * @return array<int, string>
     */
    private function resolveLocalizedAttributeNames(Collection $items, string $locale): array
    {
        $names = [];

        foreach ($items as $item) {
            $rawName = $locale === 'ar' ? ($item->name_ar ?? null) : ($item->name_en ?? null);
            $cleaned = $this->stripAndNormalizeText($rawName);

            if ($cleaned !== '' && ! in_array($cleaned, $names, true)) {
                $names[] = $cleaned;
            }
        }

        return $names;
    }

    /**
     * Build a plain-text feed description with explicit skin concerns, skin types, and key ingredients.
     *
     * @param  array<int, string>  $ingredients
     * @param  array<int, string>  $concerns
     * @param  array<int, string>  $skinTypes
     */
    private function buildFeedDescription(
        ?string $rawDescription,
        string $fallbackTitle,
        string $locale,
        array $ingredients,
        array $concerns,
        array $skinTypes
    ): string {
        $base = $this->cleanDescription($rawDescription, $fallbackTitle);
        $separator = $locale === 'ar' ? '، ' : ', ';
        $parts = [];

        if ($concerns !== []) {
            $label = $locale === 'ar' ? 'مشاكل البشرة المستهدفة: ' : 'Skin Concerns: ';
            $parts[] = $label.implode($separator, $concerns).'.';
        }

        if ($skinTypes !== []) {
            $label = $locale === 'ar' ? 'مناسب لأنواع البشرة: ' : 'Suitable for Skin Types: ';
            $parts[] = $label.implode($separator, $skinTypes).'.';
        }

        if ($ingredients !== []) {
            $label = $locale === 'ar' ? 'المكونات الرئيسية: ' : 'Key Ingredients: ';
            $parts[] = $label.implode($separator, $ingredients).'.';
        }

        if ($parts === []) {
            return $base;
        }

        if (preg_match('/[.!?؟]$/u', $base) !== 1) {
            $base .= '.';
        }

        $combined = $base.' '.implode(' ', $parts);

        return trim(mb_substr($combined, 0, 5000, 'UTF-8'));
    }

    /**
     * Build structured product_detail entries for Google Merchant Center.
     *
     * @param  array<int, string>  $ingredients
     * @param  array<int, string>  $concerns
     * @param  array<int, string>  $skinTypes
     * @return array<int, array{section_name: string, attribute_name: string, attribute_value: string}>
     */
    private function buildProductDetails(
        string $locale,
        array $ingredients,
        array $concerns,
        array $skinTypes
    ): array {
        $sectionName = $locale === 'ar' ? 'العناية بالبشرة' : 'Skincare';
        $separator = $locale === 'ar' ? '، ' : ', ';
        $details = [];

        if ($ingredients !== []) {
            $details[] = [
                'section_name' => $sectionName,
                'attribute_name' => $locale === 'ar' ? 'المكونات الرئيسية' : 'Key Ingredients',
                'attribute_value' => trim(mb_substr(implode($separator, $ingredients), 0, 1000, 'UTF-8')),
            ];
        }

        if ($concerns !== []) {
            $details[] = [
                'section_name' => $sectionName,
                'attribute_name' => $locale === 'ar' ? 'مشكلة الجلد' : 'Skin Concerns',
                'attribute_value' => trim(mb_substr(implode($separator, $concerns), 0, 1000, 'UTF-8')),
            ];
        }

        if ($skinTypes !== []) {
            $details[] = [
                'section_name' => $sectionName,
                'attribute_name' => $locale === 'ar' ? 'نوع البشرة' : 'Skin Type',
                'attribute_value' => trim(mb_substr(implode($separator, $skinTypes), 0, 1000, 'UTF-8')),
            ];
        }

        return $details;
    }

    /**
     * Build scannable product_highlight phrases (up to 150 characters each).
     *
     * @param  array<int, string>  $ingredients
     * @param  array<int, string>  $concerns
     * @param  array<int, string>  $skinTypes
     * @return array<int, string>
     */
    private function buildProductHighlights(
        string $locale,
        array $ingredients,
        array $concerns,
        array $skinTypes
    ): array {
        $separator = $locale === 'ar' ? '، ' : ', ';
        $highlights = [];

        if ($ingredients !== []) {
            $prefix = $locale === 'ar' ? 'يحتوي على ' : 'Contains ';
            $highlights[] = trim(mb_substr($prefix.implode($separator, $ingredients), 0, 150, 'UTF-8'));
        }

        if ($concerns !== []) {
            $prefix = $locale === 'ar' ? 'يعالج ' : 'Targets ';
            $highlights[] = trim(mb_substr($prefix.implode($separator, $concerns), 0, 150, 'UTF-8'));
        }

        if ($skinTypes !== []) {
            $prefix = $locale === 'ar' ? 'مناسب لـ ' : 'Suitable for ';
            $highlights[] = trim(mb_substr($prefix.implode($separator, $skinTypes), 0, 150, 'UTF-8'));
        }

        return $highlights;
    }

    private function stripAndNormalizeText(?string $value): string
    {
        if ($value === null || trim($value) === '') {
            return '';
        }

        // Add space around block/break HTML tags so adjacent paragraphs do not run together.
        $text = preg_replace(
            '/<\s*\/?\s*(?:p|br|div|li|ul|ol|h[1-6]|tr|td|th|blockquote|section|article)\b[^>]*>/iu',
            ' ',
            $value
        ) ?? $value;

        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? $text;

        // Remove emojis, pictographs, dingbats, arrows, geometric shapes, bullets, and joiner/variation selectors.
        $text = preg_replace(
            '/[\x{1F000}-\x{1FFFF}\x{2190}-\x{21FF}\x{2300}-\x{27BF}\x{25A0}-\x{25FF}\x{2B00}-\x{2BFF}\x{200D}\x{FE0E}\x{FE0F}\x{20E3}\x{E0020}-\x{E007F}\x{2022}\x{2023}\x{25E6}\x{2043}]/u',
            ' ',
            $text
        ) ?? $text;

        // Strip markdown emphasis markers (**bold**, __underline__, ~~strike~~) while keeping inner text.
        $text = preg_replace('/(?<!\w)(?:\*{1,3}|_{2,3}|~~)(.+?)(?:\*{1,3}|_{2,3}|~~)(?!\w)/u', '$1', $text) ?? $text;

        // Remove repeated decorative dividers (e.g. ---, ===, ***, ___, ~~~) and collapse repeated punctuation.
        $text = preg_replace('/[-=*_~]{2,}/u', ' ', $text) ?? $text;
        $text = preg_replace('/([!?.؟،؛:])\1{1,}/u', '$1', $text) ?? $text;

        $text = preg_replace('/[\p{Z}\s]+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    private function formatPrice(float $amount, string $currency): string
    {
        return number_format($amount, 2, '.', '').' '.$currency;
    }

    private function startXmlDocument(XMLWriter $writer, string $locale): void
    {
        $frontendUrl = rtrim((string) config('feeds.google_merchant.frontend_url', 'https://safsafah.com'), '/');
        $channelTitle = (string) config("feeds.google_merchant.channel.{$locale}.title", 'Safsafah Egypt Product Feed');
        $channelDescription = (string) config("feeds.google_merchant.channel.{$locale}.description", 'Safsafah Egypt product feed.');

        $writer->startDocument('1.0', 'UTF-8');
        $writer->setIndent(true);
        $writer->setIndentString('  ');

        $writer->startElement('rss');
        $writer->writeAttribute('version', '2.0');
        $writer->writeAttribute('xmlns:g', self::GOOGLE_NS);

        $writer->startElement('channel');
        $writer->writeElement('title', $channelTitle);
        $writer->writeElement('link', "{$frontendUrl}/{$locale}");
        $writer->writeElement('description', $channelDescription);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function writeXmlItem(XMLWriter $writer, array $item): void
    {
        $writer->startElement('item');

        $writer->writeElement('g:id', $item['id']);
        $writer->writeElement('g:title', $item['title']);
        $writer->writeElement('g:description', $item['description']);
        $writer->writeElement('g:link', $item['link']);
        $writer->writeElement('g:image_link', $item['image_link']);
        foreach ($item['additional_image_links'] as $additionalImageLink) {
            $writer->writeElement('g:additional_image_link', $additionalImageLink);
        }
        if ($item['video_link'] !== null) {
            $writer->writeElement('g:video_link', $item['video_link']);
        }
        $writer->writeElement('g:availability', $item['availability']);
        $writer->writeElement('g:price', $item['price']);

        if ($item['sale_price'] !== null) {
            $writer->writeElement('g:sale_price', $item['sale_price']);
            if ($item['sale_price_effective_date'] !== null) {
                $writer->writeElement('g:sale_price_effective_date', $item['sale_price_effective_date']);
            }
        }

        if ($item['brand'] !== null) {
            $writer->writeElement('g:brand', $item['brand']);
        }

        if ($item['gtin'] !== null) {
            $writer->writeElement('g:gtin', $item['gtin']);
        }

        $writer->writeElement('g:condition', $item['condition']);
        $writer->writeElement('g:identifier_exists', $item['identifier_exists']);
        $writer->writeElement('g:google_product_category', $item['google_product_category']);

        foreach ($item['product_types'] as $productType) {
            $writer->writeElement('g:product_type', $productType);
        }

        foreach ($item['product_details'] as $detail) {
            $writer->startElement('g:product_detail');
            $writer->writeElement('g:section_name', $detail['section_name']);
            $writer->writeElement('g:attribute_name', $detail['attribute_name']);
            $writer->writeElement('g:attribute_value', $detail['attribute_value']);
            $writer->endElement();
        }

        foreach ($item['product_highlights'] as $highlight) {
            $writer->writeElement('g:product_highlight', $highlight);
        }

        $shipping = $item['shipping'];
        $writer->startElement('g:shipping');
        $writer->writeElement('g:country', $shipping['country']);
        $writer->writeElement('g:service', $shipping['service']);
        $writer->writeElement('g:price', $shipping['price']);
        $writer->writeElement('g:min_handling_time', (string) $shipping['min_handling_time']);
        $writer->writeElement('g:max_handling_time', (string) $shipping['max_handling_time']);
        $writer->writeElement('g:min_transit_time', (string) $shipping['min_transit_time']);
        $writer->writeElement('g:max_transit_time', (string) $shipping['max_transit_time']);
        $writer->endElement();

        $writer->writeElement('g:ships_from_country', $item['ships_from_country']);

        $writer->endElement();
    }

    private function endXmlDocument(XMLWriter $writer): void
    {
        $writer->endElement(); // </channel>
        $writer->endElement(); // </rss>
        $writer->endDocument();
        $writer->flush();
    }

    /**
     * @param  resource  $handle
     */
    private function writeTsvHeader($handle): void
    {
        $columns = [
            'id',
            'title',
            'description',
            'link',
            'image_link',
            'additional_image_link',
            'availability',
            'price',
            'sale_price',
            'sale_price_effective_date',
            'brand',
            'gtin',
            'condition',
            'identifier_exists',
            'google_product_category',
            'product_type',
            'product_detail',
            'product_highlight',
            'shipping(country:service:price:min_handling_time:max_handling_time:min_transit_time:max_transit_time)',
            'ships_from_country',
        ];

        fwrite($handle, implode("\t", $columns)."\n");
    }

    /**
     * @param  resource  $handle
     * @param  array<string, mixed>  $item
     */
    private function writeTsvRow($handle, array $item): void
    {
        $shipping = $item['shipping'];
        $shippingValue = implode(':', [
            $shipping['country'],
            $shipping['service'],
            $shipping['price'],
            $shipping['min_handling_time'],
            $shipping['max_handling_time'],
            $shipping['min_transit_time'],
            $shipping['max_transit_time'],
        ]);

        $additionalImageLinksCell = implode(
            ',',
            array_map(
                static fn (string $url): string => str_replace(',', '%2C', $url),
                $item['additional_image_links']
            )
        );

        $productDetailsCell = implode(
            ',',
            array_map(function (array $detail): string {
                $formatted = implode(':', [
                    str_replace(':', ' ', $detail['section_name']),
                    str_replace(':', ' ', $detail['attribute_name']),
                    str_replace(':', ' ', $detail['attribute_value']),
                ]);

                return $this->quoteTsvListValue($formatted);
            }, $item['product_details'])
        );

        $productHighlightsCell = implode(
            ',',
            array_map(
                fn (string $highlight): string => $this->quoteTsvListValue($highlight),
                $item['product_highlights']
            )
        );

        $cells = [
            $item['id'],
            $item['title'],
            $item['description'],
            $item['link'],
            $item['image_link'],
            $additionalImageLinksCell,
            $item['availability'],
            $item['price'],
            $item['sale_price'] ?? '',
            $item['sale_price_effective_date'] ?? '',
            $item['brand'] ?? '',
            $item['gtin'] ?? '',
            $item['condition'],
            $item['identifier_exists'],
            $item['google_product_category'],
            $item['product_types'][0] ?? '',
            $productDetailsCell,
            $productHighlightsCell,
            $shippingValue,
            $item['ships_from_country'],
        ];

        $escaped = array_map(
            static fn (string $cell): string => trim((string) preg_replace('/[\t\r\n]+/u', ' ', $cell)),
            $cells
        );

        fwrite($handle, implode("\t", $escaped)."\n");
    }

    private function quoteTsvListValue(string $value): string
    {
        if (! str_contains($value, ',') && ! str_contains($value, '"')) {
            return $value;
        }

        return '"'.str_replace('"', '""', $value).'"';
    }

    private function assertSupportedLocale(string $locale): void
    {
        if (! in_array($locale, $this->supportedLocales(), true)) {
            throw new InvalidArgumentException("Unsupported feed locale: {$locale}");
        }
    }

    private function assertSupportedFormat(string $format): void
    {
        if (! in_array($format, ['xml', 'tsv'], true)) {
            throw new InvalidArgumentException("Unsupported feed format: {$format}");
        }
    }
}
