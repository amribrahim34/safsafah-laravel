<?php

namespace App\Http\Requests\Admin\Push;

use Illuminate\Foundation\Http\FormRequest;

class SendPushNotificationRequest extends FormRequest
{
    use PushTargetRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->targetRules() + [
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:1000'],
            // A page on the site (https://…) or an app path like /products/123 or /cart.
            'link' => ['nullable', 'string', 'max:1000', 'regex:#^(https://|/)#'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024'],
            'image_url' => ['nullable', 'string', 'max:1000', 'regex:#^https://#'],
        ];
    }

    public function messages(): array
    {
        return [
            'link.regex' => 'اللينك لازم يبدأ بـ https:// أو / (زي /products/123).',
            'image_url.regex' => 'رابط الصورة لازم يبدأ بـ https://',
            'image.max' => 'الصورة لازم تبقى أقل من 1 ميجا.',
        ];
    }
}
