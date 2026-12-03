<?php

use App\Services\Slug\SlugGenerator;

if (! function_exists('clean_slug')) {
    /**
     * Generate a clean English slug with deduplicated segments.
     */
    function clean_slug(?string $text): string
    {
        return app(SlugGenerator::class)->englishSlug($text);
    }
}

if (! function_exists('arabic_slug')) {
    /**
     * Generate a URL-friendly slug that preserves Arabic characters without repeated segments.
     *
     * Example: "كريم تفتيح دير"  →  "كريم-تفتيح-دير"
     */
    function arabic_slug(string $text): string
    {
        return app(SlugGenerator::class)->arabicSlug($text);
    }
}

if (! function_exists('unique_slug')) {
    /**
     * Generate a unique URL slug from English text with -2, -3 de-duplication.
     */
    function unique_slug(
        string $table,
        ?string $text,
        ?int $ignoreId = null,
        string $column = 'slug'
    ): ?string {
        return app(SlugGenerator::class)->uniqueSlug($table, $text, $ignoreId, $column);
    }
}

if (! function_exists('unique_arabic_slug')) {
    /**
     * Generate a unique Arabic-preserving URL slug with -2, -3 de-duplication.
     */
    function unique_arabic_slug(
        string $table,
        ?string $text,
        ?int $ignoreId = null,
        string $column = 'slug_ar'
    ): ?string {
        return app(SlugGenerator::class)->uniqueArabicSlug($table, $text, $ignoreId, $column);
    }
}

if (! function_exists('unique_localized_slug')) {
    /**
     * Generate a unique URL slug preferring an English title and falling back to an Arabic-safe slug.
     */
    function unique_localized_slug(
        string $table,
        ?string $primaryEnText,
        ?string $fallbackText,
        ?int $ignoreId = null,
        string $default = 'post',
        string $column = 'slug'
    ): string {
        return app(SlugGenerator::class)->uniqueLocalizedSlug(
            $table,
            $primaryEnText,
            $fallbackText,
            $ignoreId,
            $default,
            $column
        );
    }
}

if (! function_exists('sanitize_plain_fields')) {
    /**
     * Strip HTML tags and trim plain-text input fields.
     */
    function sanitize_plain_fields(array $data, array $fields): array
    {
        foreach ($fields as $field) {
            if (isset($data[$field])) {
                $data[$field] = trim(strip_tags($data[$field]));
            }
        }

        return $data;
    }
}
