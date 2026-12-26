<?php

namespace App\Support;

use App\Models\GiftPage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Shared facts about the gift-choosing pages. */
final class GiftPages
{
    public const GROUPS = ['budget', 'oily', 'dry', 'combination', 'normal'];

    public const RECIPIENTS = ['mom', 'wife', 'fiancee', 'girlfriend', 'friend'];

    /** Where uploaded cut-outs and photos live on the public disk. */
    public const FOLDER = 'gift-pages';

    private static ?bool $ready = null;

    /** True once the gift pages migration has run: orders and the cart work the same before it. */
    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('gift_pages');
    }

    public static function forgetReady(): void
    {
        self::$ready = null;
    }

    /** The slug if it names a gift page, otherwise null. It comes from a link, so it never fails a request. */
    public static function knownSlug(mixed $slug): ?string
    {
        if (! is_string($slug) || $slug === '' || mb_strlen($slug) > 191 || ! self::ready()) {
            return null;
        }

        return GiftPage::query()->where('slug', $slug)->value('slug');
    }

    /** A token that opens one page's preview for an hour, so an admin can see it before it is switched on. */
    public static function previewToken(string $slug): string
    {
        $expires = now()->addHour()->getTimestamp();

        return $expires.'.'.self::sign($slug, $expires);
    }

    public static function previewAllows(string $slug, mixed $token): bool
    {
        if (! is_string($token) || ! str_contains($token, '.')) {
            return false;
        }

        [$expires, $signature] = explode('.', $token, 2);

        return (int) $expires >= now()->getTimestamp() && hash_equals(self::sign($slug, (int) $expires), $signature);
    }

    private static function sign(string $slug, int $expires): string
    {
        return hash_hmac('sha256', "gift-page-preview|$slug|$expires", (string) config('app.key'));
    }

    /**
     * A stored picture with its address.
     *
     * @return array{image: string, url: string, width: int, height: int}|null
     */
    public static function picture(?array $stored): ?array
    {
        if (empty($stored['image'])) {
            return null;
        }

        return [
            'image' => $stored['image'],
            'url' => asset('storage/'.$stored['image']),
            'width' => (int) ($stored['width'] ?? 0),
            'height' => (int) ($stored['height'] ?? 0),
        ];
    }

    /**
     * What gets stored for a picture shown at a chosen height: the width follows the file's own shape, so
     * the page can reserve the right space before the file arrives.
     *
     * @return array{image: string, width: int, height: int}
     */
    public static function sized(string $path, ?int $height = null): array
    {
        [$width, $natural] = @getimagesize(Storage::disk('public')->path($path)) ?: [1, 1];
        $height ??= $natural;

        return ['image' => $path, 'width' => (int) round($width * $height / max($natural, 1)), 'height' => $height];
    }
}
