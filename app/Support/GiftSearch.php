<?php

namespace App\Support;

/**
 * "بوكس", "طقم", "kit", "gift" and friends all ask for the same thing: a set. They are matched here
 * and never sent to the search engine as typed, which would read "بوكس" as a misspelt "بوستر".
 */
class GiftSearch
{
    public const CATEGORY_NAME_AR = 'أطقم وبوكسات العناية بالبشرة';

    private const WORDS = [
        'بوكس', 'بوكسات', 'طقم', 'اطقم', 'كيت', 'كيتات', 'مجموعه', 'مجموعات', 'هديه', 'هدايا',
        'box', 'boxes', 'kit', 'kits', 'set', 'sets', 'gift', 'gifts',
    ];

    /** Words that say who it is for, which no product name answers. */
    private const FILLER = [
        'ماما', 'لماما', 'مراتي', 'لمراتي', 'خطيبتي', 'لخطيبتي', 'حبيبتي', 'لحبيبتي', 'صاحبتي', 'لصاحبتي',
        'for', 'her', 'mom', 'mum', 'wife', 'girlfriend', 'friend',
    ];

    /**
     * The rest of the query when it asks for a set ("" when that is all it asks); null when it does not.
     */
    public static function rest(string $query): ?string
    {
        $words = preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $isSet = false;
        $rest = [];

        foreach ($words as $word) {
            $plain = self::plain($word);
            if (in_array($plain, self::WORDS, true)) {
                $isSet = true;
            } elseif (! in_array($plain, self::FILLER, true)) {
                $rest[] = $word;
            }
        }

        return $isSet ? implode(' ', $rest) : null;
    }

    /** Whether a product name calls itself a set. */
    public static function namesASet(string ...$names): bool
    {
        return self::rest(implode(' ', $names)) !== null;
    }

    private static function plain(string $word): string
    {
        // Not trim(): it works on bytes and would cut Arabic letters apart.
        $word = preg_replace('/^[\s.,،!?؟()]+|[\s.,،!?؟()]+$/u', '', $word) ?? $word;
        $word = strtr(mb_strtolower($word), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه']);

        return preg_replace('/^(?:ال|لل)(?=\p{Arabic}{3,})/u', '', $word) ?? $word;
    }
}
