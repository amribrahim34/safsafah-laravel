<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidProductVideoUrl implements ValidationRule
{
    /**
     * Validate that the given value is a supported YouTube URL or direct .mp4/.webm video URL.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! $this->isSupportedVideoUrl($value)) {
            $fail('The :attribute must be a valid YouTube URL (youtube.com/watch?v=, youtu.be/, youtube.com/shorts/) or a direct .mp4/.webm video URL.');
        }
    }

    private function isSupportedVideoUrl(string $value): bool
    {
        $parts = parse_url(trim($value));
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        if ($this->isYoutubeUrl($host, $path, (string) ($parts['query'] ?? ''))) {
            return true;
        }

        return (bool) preg_match('/\.(mp4|webm)$/i', $path);
    }

    private function isYoutubeUrl(string $host, string $path, string $query): bool
    {
        if ($host === 'youtu.be') {
            return trim($path, '/') !== '';
        }

        if (! in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            return false;
        }

        if ($path === '/watch') {
            parse_str($query, $queryParams);

            return is_string($queryParams['v'] ?? null) && trim($queryParams['v']) !== '';
        }

        return (bool) preg_match('#^/shorts/[^/]+/?$#', $path);
    }
}
