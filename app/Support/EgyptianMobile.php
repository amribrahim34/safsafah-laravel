<?php

namespace App\Support;

/** Reads a mobile number however it was typed or pasted, into the local 01XXXXXXXXX form. */
final class EgyptianMobile
{
    private const ARABIC_DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    public static function normalize(?string $raw): ?string
    {
        $digits = preg_replace('/\D/', '', strtr((string) $raw, self::ARABIC_DIGITS));
        $digits = preg_replace('/^00/', '', $digits);
        $digits = preg_replace('/^20/', '0', $digits);
        // "+20 010..." keeps the local zero after the country code.
        $digits = preg_replace('/^00/', '0', $digits);

        return preg_match('/^01[0125]\d{8}$/', $digits) ? $digits : null;
    }

    /**
     * The forms one local number may have been saved in.
     *
     * @return array<int, string>
     */
    public static function variants(string $local): array
    {
        $international = '2'.$local;

        return [$local, '+'.$international, $international, '00'.$international];
    }
}
