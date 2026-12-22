<?php

namespace App\Support;

/** Rewrites what a shopper types into the spelling the product names use, before it reaches Algolia. */
class SearchQuery
{
    private const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function normalize(string $query): string
    {
        $query = strtr($query, self::DIGITS);

        // Names write millilitre as "مل". The short "ملي" only counts as a unit after a number.
        return preg_replace(
            '/(?<!\p{Arabic})(?:مللي ?لتر|ملليلتر|مليلتر|مللي)(?!\p{Arabic})|(\d ?)(?:ملي|ملى)(?!\p{Arabic})/u',
            '$1مل',
            $query
        ) ?? $query;
    }
}
