<?php

namespace App\Http\Requests\Admin\GiftWheel;

use App\Models\GiftWheelPrize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGiftWheelPrizeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Fields are required on create; the update request makes them optional. */
    protected function presence(): string
    {
        return 'required';
    }

    /** The prize type after this request: the one sent, else the stored one on update. */
    protected function resolvedType(): ?string
    {
        return $this->input('type', $this->route('gift_wheel_prize')?->type);
    }

    public function rules(): array
    {
        $type = $this->resolvedType();
        $valueRequired = $this->presence() === 'required' || $this->has('type');

        return [
            'label_ar' => [$this->presence(), 'string', 'max:100'],
            'label_en' => [$this->presence(), 'string', 'max:100'],
            'type' => [$this->presence(), Rule::in(GiftWheelPrize::TYPES)],
            'value' => $type === GiftWheelPrize::TYPE_NONE
                ? ['nullable']
                : [$valueRequired ? 'required' : 'sometimes', 'numeric', 'min:0.01', $type === GiftWheelPrize::TYPE_PERCENT ? 'max:100' : 'max:100000'],
            'weight' => [$this->presence(), 'integer', 'min:0', 'max:100000'],
            'color' => ['nullable', 'string', 'regex:/^#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})$/'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.in' => 'Type must be percent, fixed or none (free shipping cannot be expressed as a promo code).',
        ];
    }

    /** A "none" prize carries no value. */
    public function prizeData(): array
    {
        $data = $this->validated();
        if ($this->resolvedType() === GiftWheelPrize::TYPE_NONE) {
            $data['value'] = null;
        }

        return $data;
    }
}
