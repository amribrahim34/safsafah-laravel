<?php

namespace App\Services\Slug;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SlugGenerator
{
    public const MAX_DB_LENGTH = 191;

    /**
     * Short connectors/prefixes that legitimately repeat in distinct phrases (e.g. anti-aging-and-anti-acne).
     *
     * @var array<int, string>
     */
    private const PRESERVED_REPEAT_TOKENS = [
        'and', 'or', 'for', 'the', 'of', 'in', 'to', 'by', 'on', 'at', 'with', 'from',
        'anti', 'non', 'pre', 'pro',
        'من', 'في', 'مع', 'إلى', 'على', 'عن', 'و', 'أو',
    ];

    /**
     * Generate a clean English slug with deduplicated segments.
     */
    public function englishSlug(?string $text): string
    {
        $prepared = $this->prepareText((string) $text);
        $raw = Str::slug($prepared);

        return $this->cleanSlug($raw);
    }

    /**
     * Generate a clean Arabic-preserving slug with deduplicated segments.
     */
    public function arabicSlug(?string $text): string
    {
        $prepared = $this->prepareText((string) $text);
        $slug = preg_replace('/\s+/u', '-', trim($prepared)) ?? '';
        $slug = preg_replace('/[^\p{L}\p{N}\-]/u', '', $slug) ?? '';
        $slug = trim(preg_replace('/-{2,}/', '-', $slug) ?? '', '-');
        $slug = mb_strtolower($slug, 'UTF-8');

        return $this->cleanSlug($slug);
    }

    /**
     * Generate a unique slug for the given table/column with -2, -3 de-duplication.
     */
    public function uniqueSlug(
        string $table,
        ?string $text,
        ?int $ignoreId = null,
        string $column = 'slug'
    ): ?string {
        $base = $this->englishSlug($text);

        if ($base === '') {
            return null;
        }

        return $this->deduplicateCandidate($table, $column, $base, $ignoreId);
    }

    /**
     * Generate a unique Arabic-preserving slug for the given table/column.
     */
    public function uniqueArabicSlug(
        string $table,
        ?string $text,
        ?int $ignoreId = null,
        string $column = 'slug_ar'
    ): ?string {
        $base = $this->arabicSlug($text);

        if ($base === '') {
            return null;
        }

        return $this->deduplicateCandidate($table, $column, $base, $ignoreId);
    }

    /**
     * Generate a unique slug preferring English text and falling back to Arabic-safe text.
     */
    public function uniqueLocalizedSlug(
        string $table,
        ?string $primaryEnText,
        ?string $fallbackText,
        ?int $ignoreId = null,
        string $default = 'post',
        string $column = 'slug'
    ): string {
        $base = '';

        if ($primaryEnText !== null && trim($primaryEnText) !== '') {
            $base = $this->englishSlug($primaryEnText);
        }

        if ($base === '' && $fallbackText !== null && trim($fallbackText) !== '') {
            $base = $this->arabicSlug($fallbackText);
        }

        if ($base === '' && $fallbackText !== null && trim($fallbackText) !== '') {
            $base = $this->englishSlug($fallbackText);
        }

        if ($base === '') {
            $base = $this->cleanSlug($default) ?: $default;
        }

        return $this->deduplicateCandidate($table, $column, $base, $ignoreId);
    }

    /**
     * Clean a hyphenated slug by removing repeated segments and merged compound duplicates.
     */
    public function cleanSlug(string $rawSlug): string
    {
        $rawSlug = trim(preg_replace('/-{2,}/', '-', mb_strtolower($rawSlug, 'UTF-8')) ?? '', '-');
        if ($rawSlug === '') {
            return '';
        }

        $tokens = array_values(array_filter(
            explode('-', $rawSlug),
            static fn (string $token): bool => $token !== ''
        ));

        if ($tokens === []) {
            return '';
        }

        $tokens = $this->removeConsecutiveRepeatedNgrams($tokens);
        $tokens = $this->removeNonConsecutiveRepeatedPhrases($tokens);
        $tokens = $this->removeMergedCompoundDuplicates($tokens);
        $tokens = $this->removeDuplicateSingleTokens($tokens);

        $cleaned = implode('-', $tokens);

        return trim(mb_substr($cleaned, 0, self::MAX_DB_LENGTH, 'UTF-8'), '-');
    }

    /**
     * Normalize punctuation separators and script boundaries before slugification.
     */
    private function prepareText(string $text): string
    {
        // Replace word-joining punctuation with spaces while leaving apostrophes intact (e.g. L'Oréal -> loreal).
        $prepared = str_replace(
            ['/', '\\', '|', '+', '_', '.', ',', '،', ';', '؛', ':', '—', '–', '(', ')', '[', ']', '{', '}', '"', '«', '»'],
            ' ',
            $text
        );

        // Separate Arabic and Latin/digit script transitions (e.g. أمبولskin1004 -> أمبول skin1004).
        $prepared = preg_replace('/(\p{Arabic})([A-Za-z0-9])/u', '$1 $2', $prepared) ?? $prepared;
        $prepared = preg_replace('/([A-Za-z0-9])(\p{Arabic})/u', '$1 $2', $prepared) ?? $prepared;

        // Split lowercase-to-acronym transitions (e.g. ampouleSKIN1004 -> ampoule SKIN1004) without splitting pH or LaRoche.
        $prepared = preg_replace('/([a-z])([A-Z]{2,})/u', '$1 $2', $prepared) ?? $prepared;

        return $prepared;
    }

    /**
     * Collapse consecutive repeated token sequences (e.g. a-a -> a, a-b-a-b -> a-b).
     *
     * @param  array<int, string>  $tokens
     * @return array<int, string>
     */
    private function removeConsecutiveRepeatedNgrams(array $tokens): array
    {
        do {
            $changed = false;
            $count = count($tokens);

            for ($window = intdiv($count, 2); $window >= 1; $window--) {
                $limit = count($tokens) - (2 * $window);
                for ($i = 0; $i <= $limit; $i++) {
                    $first = array_slice($tokens, $i, $window);
                    $second = array_slice($tokens, $i + $window, $window);

                    if ($first === $second) {
                        array_splice($tokens, $i + $window, $window);
                        $changed = true;
                        break 2;
                    }
                }
            }
        } while ($changed);

        return $tokens;
    }

    /**
     * Remove repeated multi-token phrases appearing later in the slug.
     *
     * @param  array<int, string>  $tokens
     * @return array<int, string>
     */
    private function removeNonConsecutiveRepeatedPhrases(array $tokens): array
    {
        $maxWindow = min(5, intdiv(count($tokens), 2));

        for ($window = $maxWindow; $window >= 2; $window--) {
            $seen = [];
            $i = 0;

            while ($i <= count($tokens) - $window) {
                $phrase = implode('-', array_slice($tokens, $i, $window));

                if (isset($seen[$phrase]) && $i >= $seen[$phrase] + $window) {
                    array_splice($tokens, $i, $window);

                    continue;
                }

                if (! isset($seen[$phrase])) {
                    $seen[$phrase] = $i;
                }
                $i++;
            }
        }

        return $tokens;
    }

    /**
     * Drop tokens that are exact concatenations of two existing separate tokens (e.g. ampouleskin1004).
     *
     * @param  array<int, string>  $tokens
     * @return array<int, string>
     */
    private function removeMergedCompoundDuplicates(array $tokens): array
    {
        $tokenSet = array_flip($tokens);
        $result = [];

        foreach ($tokens as $token) {
            if ($this->isMergedDuplicateOfExistingTokens($token, $tokenSet)) {
                continue;
            }

            $result[] = $token;
        }

        return $result !== [] ? $result : $tokens;
    }

    /**
     * @param  array<string, int>  $tokenSet
     */
    private function isMergedDuplicateOfExistingTokens(string $token, array $tokenSet): bool
    {
        $length = mb_strlen($token, 'UTF-8');
        if ($length < 4) {
            return false;
        }

        for ($split = 2; $split <= $length - 2; $split++) {
            $left = mb_substr($token, 0, $split, 'UTF-8');
            $right = mb_substr($token, $split, null, 'UTF-8');

            if (isset($tokenSet[$left], $tokenSet[$right]) && $left !== $token && $right !== $token) {
                return true;
            }
        }

        return false;
    }

    /**
     * Remove repeated non-connector tokens while keeping the first occurrence.
     *
     * @param  array<int, string>  $tokens
     * @return array<int, string>
     */
    private function removeDuplicateSingleTokens(array $tokens): array
    {
        $seen = [];
        $result = [];

        foreach ($tokens as $token) {
            $isPreserved = mb_strlen($token, 'UTF-8') < 3 || in_array($token, self::PRESERVED_REPEAT_TOKENS, true);

            if (! $isPreserved && isset($seen[$token])) {
                continue;
            }

            $seen[$token] = true;
            $result[] = $token;
        }

        return $result;
    }

    private function deduplicateCandidate(
        string $table,
        string $column,
        string $base,
        ?int $ignoreId
    ): string {
        $candidate = $base;
        $counter = 2;

        $history = app(SlugRedirectService::class);

        while (
            DB::table($table)
                ->where($column, $candidate)
                ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
            // A slug another entity retired still redirects to that entity, so don't reuse it.
            || $history->isRetiredForOthers($table, $candidate, $ignoreId)
        ) {
            $suffix = '-'.$counter;
            $prefix = trim(mb_substr($base, 0, self::MAX_DB_LENGTH - strlen($suffix), 'UTF-8'), '-');
            $candidate = ($prefix !== '' ? $prefix : 'item').$suffix;
            $counter++;
        }

        return $candidate;
    }
}
