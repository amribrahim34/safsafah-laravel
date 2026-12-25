<?php

namespace App\Http\Requests\Website\Order;

use App\Http\Requests\Concerns\GiftBoxRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    use GiftBoxRules;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->orderBoxRules(),
            'addressId' => [
                'nullable',
                'integer',
                Rule::exists('addresses', 'id')->where(
                    fn ($query) => $query->where('user_id', $this->user()?->id)
                ),
            ],
            'customerName' => 'required|string|max:255',
            'customerAddress' => 'required_without:addressId|nullable|string',
            'customerMobile' => 'required|string|max:20',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'deliveryNotes' => 'nullable|string',
            'usePoints' => 'sometimes|boolean',
            'pointsToRedeem' => 'nullable|integer|min:1',
            'paymentType' => 'required|string|in:CASH_ON_DELIVERY,ONLINE',
        ];
    }
}
