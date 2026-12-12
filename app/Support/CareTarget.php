<?php

namespace App\Support;

/**
 * Who a product, a skin/hair type or a concern is for.
 *
 * Types and concerns are either "skin" or "hair". Products also have "body", which uses the
 * skin attributes (a body lotion still says which skin it suits).
 */
final class CareTarget
{
    public const SKIN = 'skin';
    public const HAIR = 'hair';
    public const BODY = 'body';

    /** Allowed values for skin_types.target and skin_concerns.target. */
    public const ATTRIBUTE_TARGETS = [self::SKIN, self::HAIR];

    /** Allowed values for products.product_type. */
    public const PRODUCT_TYPES = [self::SKIN, self::HAIR, self::BODY];

    private static ?bool $columnsReady = null;

    /**
     * True once the split migration has run. Until then the old behaviour is kept, so a deploy
     * that lands a few minutes before `php artisan migrate` does not break the quiz or filters.
     */
    public static function columnsReady(): bool
    {
        return self::$columnsReady ??= \Illuminate\Support\Facades\Schema::hasColumn('skin_types', 'target');
    }

    /** For tests that build the schema after the first check. */
    public static function forgetColumnsReady(): void
    {
        self::$columnsReady = null;
    }

    /** Which attribute group a product type uses. */
    public static function attributeTargetFor(?string $productType): string
    {
        return $productType === self::HAIR ? self::HAIR : self::SKIN;
    }
}
