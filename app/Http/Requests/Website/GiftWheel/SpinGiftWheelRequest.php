<?php

namespace App\Http\Requests\Website\GiftWheel;

use App\Models\User;
use App\Rules\RealEmail;
use Illuminate\Foundation\Http\FormRequest;

class SpinGiftWheelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** The signed-in customer, if a valid customer token was sent (the route itself is public). */
    public function customer(): ?User
    {
        $user = $this->user('sanctum');

        return $user instanceof User ? $user : null;
    }

    /** True when the account already has a real email, so the body's email is not needed. */
    public function accountEmailIsUsable(): bool
    {
        $customer = $this->customer();

        return $customer !== null && $customer->email && ! RealEmail::isPlaceholder($customer->email);
    }

    public function rules(): array
    {
        return [
            'email' => [
                $this->accountEmailIsUsable() ? 'nullable' : 'required',
                'string',
                'max:255',
                'email:rfc,strict',
                new RealEmail,
            ],
            'mobile' => ['nullable', 'string', 'regex:/^(\+?20|0)?1[0125]\d{8}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => __('website/gift_wheel.email_required'),
            'email.email' => __('website/gift_wheel.email_invalid'),
            'mobile.regex' => __('website/gift_wheel.mobile_invalid'),
        ];
    }

    /** The address the spin is recorded against: the account's own when usable, else the one typed. */
    public function spinEmail(): string
    {
        return $this->accountEmailIsUsable()
            ? (string) $this->customer()->email
            : (string) $this->validated('email');
    }
}
