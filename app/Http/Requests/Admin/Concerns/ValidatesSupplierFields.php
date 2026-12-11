<?php

namespace App\Http\Requests\Admin\Concerns;

trait ValidatesSupplierFields
{
    /**
     * Rules shared by creating and updating a supplier (everything except the unique name).
     *
     * @return array<string, array<int, string>>
     */
    protected function supplierFieldRules(): array
    {
        $url = ['nullable', 'string', 'max:500', 'url:http,https'];

        return [
            'website_url' => $url,
            'facebook_url' => $url,
            'instagram_url' => $url,
            'tiktok_url' => $url,
            'telegram_url' => $url,
            'sales_phone' => ['nullable', 'string', 'max:50'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'min_order_quantity' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
