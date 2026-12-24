<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\EgyptianMobile;
use App\Support\EmailAddress;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StockAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** The signed-in customer, if any. An admin token counts as a guest. */
    public function customer(): ?User
    {
        $user = $this->user('sanctum');

        return $user instanceof User ? $user : null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }

        // An unreadable number is left as typed so the rule below rejects it.
        $mobile = $this->input('mobile');
        if (is_string($mobile) && ($normal = EgyptianMobile::normalize($mobile))) {
            $this->merge(['mobile' => $normal]);
        }
    }

    public function rules(): array
    {
        // An address we will never write to would leave the shopper waiting for nothing.
        $deliverable = function (string $attribute, mixed $value, Closure $fail): void {
            if (! EmailAddress::isDeliverable($value)) {
                $fail('messages.stock_alert_email')->translate();
            }
        };

        return [
            'email' => $this->customer()
                ? ['exclude']
                : ['bail', 'required', 'string', 'email:filter', 'max:255', $deliverable],
            'mobile' => ['nullable', 'string', 'regex:/^01[0125]\d{8}$/'],
            'deviceToken' => ['nullable', 'string', 'max:4096'],
        ];
    }
}
