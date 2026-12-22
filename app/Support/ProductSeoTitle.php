<?php

namespace App\Support;

use App\Models\Product;

/**
 * The Arabic page title and Merchant title built from a product's short names. The website, the
 * feed and the admin API all read them from here so they never disagree.
 */
class ProductSeoTitle
{
    private const SUFFIX = ' | صفصافة';

    private const SUFFIX_LIMIT = 60;

    private const MERCHANT_LIMIT = 150;

    /** A trailing size such as "454 مل", "60 باد" or "(2 × 30 مل)". */
    private const SIZE = '/(?<![\p{L}\p{N}])\(?((?:\d+\s*[×x]\s*)?\d+(?:[.,]\d+)?\s*(?:ملل|مل|جرام|جم|غ|ml|g|قطعة|قطع|باد|قرص|أقراص|كبسولة|شرائط))\)?\s*$/iu';

    /** Where the benefit phrase starts when the short name is not the start of the full one. */
    private const BENEFIT = '/\s(?=(?:لل|لت|لإ|لمكافحة|لشد|لدعم|بحمض|بخلاصة|بال|بزيت|بفيتامين))/u';

    /** Null while either short name is missing, so the current title stays. */
    public static function title(Product $product): ?string
    {
        if (! self::isReady($product)) {
            return null;
        }

        $title = self::join($product->seo_name_ar, $product->seo_name_en, self::size((string) $product->name_ar));
        $withSuffix = $title.self::SUFFIX;

        return mb_strlen($withSuffix) <= self::SUFFIX_LIMIT ? $withSuffix : $title;
    }

    /** What the Arabic product page actually puts in <title>. */
    public static function finalTitle(Product $product): string
    {
        return self::title($product) ?? trim((string) $product->name_ar).self::SUFFIX;
    }

    /** Null while either short name is missing, so the feed keeps its current title. */
    public static function merchantTitle(Product $product): ?string
    {
        if (! self::isReady($product)) {
            return null;
        }

        $size = self::size((string) $product->name_ar);
        $words = preg_split('/\s+/u', self::benefit($product), -1, PREG_SPLIT_NO_EMPTY);

        do {
            $title = self::join($product->seo_name_ar, $product->seo_name_en, implode(' ', $words), $size);
        } while (mb_strlen($title) > self::MERCHANT_LIMIT && array_pop($words) !== null);

        return mb_substr($title, 0, self::MERCHANT_LIMIT);
    }

    public static function size(string $name): string
    {
        return preg_match(self::SIZE, trim($name), $match) === 1 ? trim($match[1]) : '';
    }

    private static function benefit(Product $product): string
    {
        $base = trim((string) preg_replace(self::SIZE, '', trim((string) $product->name_ar)));
        $short = trim((string) $product->seo_name_ar);

        if (str_starts_with($base.' ', $short.' ')) {
            return trim(substr($base, strlen($short)));
        }

        return trim(preg_split(self::BENEFIT, $base, 2)[1] ?? '');
    }

    private static function isReady(Product $product): bool
    {
        return trim((string) $product->seo_name_ar) !== '' && trim((string) $product->seo_name_en) !== '';
    }

    private static function join(?string ...$parts): string
    {
        return implode(' ', array_filter(array_map(fn ($part) => trim((string) $part), $parts), fn ($part) => $part !== ''));
    }
}
