<?php

namespace App\Rules;

use App\Support\GiftPages;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Storage;

/** A path the gift picture upload returned: nothing outside its folder is accepted. */
class GiftPicture implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $inFolder = is_string($value)
            && preg_match('#^'.GiftPages::FOLDER.'/[A-Za-z0-9_\-/]+\.(webp|png|jpe?g)$#', $value) === 1;

        if (! $inFolder || ! Storage::disk('public')->exists($value)) {
            $fail('ارفع الصورة من جديد.');
        }
    }
}
