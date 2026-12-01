<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidGtin implements ValidationRule
{
    private const VALID_LENGTHS = [8, 12, 13, 14];

    /**
     * Validate that the given value is a valid GTIN-8, GTIN-12, GTIN-13, or GTIN-14 with a valid GS1 mod-10 check digit.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::hasValidFormat($value)) {
            $fail('The :attribute must contain only digits and be 8, 12, 13, or 14 digits long.');

            return;
        }

        if (! self::hasValidCheckDigit($value)) {
            $fail('The :attribute has an invalid GS1 check digit.');
        }
    }

    /**
     * Check whether a string is a valid GTIN (digits only, 8/12/13/14 digits, valid GS1 mod-10 check digit).
     */
    public static function isValid(string $value): bool
    {
        return self::hasValidFormat($value) && self::hasValidCheckDigit($value);
    }

    private static function hasValidFormat(string $value): bool
    {
        return preg_match('/^\d+$/', $value) === 1
            && in_array(strlen($value), self::VALID_LENGTHS, true);
    }

    /**
     * Verify GS1 mod-10 check digit by left-padding to 14 digits and weighting positions 0..12 by 3,1,3,1...
     */
    private static function hasValidCheckDigit(string $value): bool
    {
        $padded = str_pad($value, 14, '0', STR_PAD_LEFT);
        $sum = 0;

        for ($i = 0; $i < 13; $i++) {
            $weight = $i % 2 === 0 ? 3 : 1;
            $sum += ((int) $padded[$i]) * $weight;
        }

        $expectedCheckDigit = (10 - ($sum % 10)) % 10;

        return $expectedCheckDigit === (int) $padded[13];
    }
}
