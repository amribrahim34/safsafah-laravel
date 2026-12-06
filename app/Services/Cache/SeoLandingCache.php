<?php

namespace App\Services\Cache;

use Illuminate\Support\Facades\Cache;

class SeoLandingCache
{
    private const VERSION_KEY = 'seo_landing:version';

    /**
     * Get the current cache version for SEO landing pages.
     */
    public static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    /**
     * Increment the cache version to invalidate all cached SEO landing responses.
     */
    public static function bump(): void
    {
        Cache::forever(self::VERSION_KEY, self::version() + 1);
    }
}
