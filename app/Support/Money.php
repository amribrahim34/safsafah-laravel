<?php

namespace App\Support;

/**
 * The ledger stores money as integer piastres so sums never drift. The API and the rest of the
 * app speak pounds (EGP) as decimals; this is the only place that converts between the two.
 */
final class Money
{
    public static function toPiastres(int|float|string|null $pounds): int
    {
        if ($pounds === null || $pounds === '') {
            return 0;
        }

        return (int) round(round((float) $pounds, 2) * 100);
    }

    public static function toPounds(int $piastres): float
    {
        return round($piastres / 100, 2);
    }
}
