<?php

namespace App\Rules;

use App\Services\Admin\ProductMediaService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class ValidProductMediaFile implements ValidationRule
{
    public function __construct(private bool $allowVideo = true) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            $fail(__('messages.product_media_invalid_file'));

            return;
        }

        try {
            app(ProductMediaService::class)->inspectFile($value, $this->allowVideo);
        } catch (ValidationException $e) {
            $messages = collect($e->errors())->flatten();
            $fail((string) ($messages->first() ?: __('messages.product_media_invalid_file')));
        }
    }
}
