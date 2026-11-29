<?php

if (! function_exists('arabic_slug')) {
    /**
     * Generate a URL-friendly slug that preserves Arabic characters.
     * Replaces whitespace with hyphens and strips characters that are
     * not Arabic letters, alphanumerics, or hyphens.
     *
     * Example: "كريم تفتيح دير"  →  "كريم-تفتيح-دير"
     */
    function arabic_slug(string $text): string
    {
        // Replace any whitespace sequence with a single hyphen
        $slug = preg_replace('/\s+/u', '-', trim($text));
        // Remove characters that are not Arabic Unicode letters, ASCII alphanumerics, or hyphens
        $slug = preg_replace('/[^\p{Arabic}\p{L}\p{N}\-]/u', '', $slug);
        // Collapse multiple consecutive hyphens
        return preg_replace('/-{2,}/', '-', $slug);
    }
}

if (! function_exists('unique_slug')) {
    /**
     * Generate a unique URL slug from English text using Str::slug with -2, -3 de-duplication.
     */
    function unique_slug(string $table, ?string $text, ?int $ignoreId = null): ?string
    {
        $base = substr(\Illuminate\Support\Str::slug((string) $text), 0, 191);

        if ($base === '') {
            return null;
        }

        $candidate = $base;
        $counter = 2;

        while (
            \Illuminate\Support\Facades\DB::table($table)
                ->where('slug', $candidate)
                ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $suffix = '-' . $counter;
            $candidate = substr($base, 0, 191 - strlen($suffix)) . $suffix;
            $counter++;
        }

        return $candidate;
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
