<?php

namespace App\Services\Admin;

use App\Models\Product;
use App\Models\ProductSupplierPrice;
use Illuminate\Support\Collection;

class ProductSupplierPriceService
{
    /**
     * Every supplier price recorded for a product, in stock first and then cheapest first.
     *
     * @return Collection<int, ProductSupplierPrice>
     */
    public function getPricesForProduct($productId): Collection
    {
        $product = Product::findOrFail($productId);

        return $product->supplierPrices()
            ->with('supplier')
            ->orderByDesc('is_available')
            ->orderBy('price')
            ->get();
    }

    public function createPrice($productId, array $data): ProductSupplierPrice
    {
        $product = Product::findOrFail($productId);

        $price = $product->supplierPrices()->create([
            ...$data,
            'last_checked_at' => $data['last_checked_at'] ?? now(),
        ]);

        return $price->load('supplier');
    }

    /**
     * Saving a price means it was just looked at, so the check time moves unless one is given.
     */
    public function updatePrice($id, array $data): ProductSupplierPrice
    {
        $price = ProductSupplierPrice::findOrFail($id);
        $price->update([
            ...$data,
            'last_checked_at' => $data['last_checked_at'] ?? now(),
        ]);

        return $price->load('supplier');
    }

    /**
     * Confirm a price and its availability are still correct without changing them.
     */
    public function markChecked($id): ProductSupplierPrice
    {
        $price = ProductSupplierPrice::findOrFail($id);
        $price->update(['last_checked_at' => now()]);

        return $price->load('supplier');
    }

    public function deletePrice($id)
    {
        return ProductSupplierPrice::findOrFail($id)->delete();
    }
}
