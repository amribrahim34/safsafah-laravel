<?php

namespace App\Services\Admin\Sourcing;

use App\Models\ProductSupplierPrice;

/**
 * One product a supplier carries, with the quantity we need of it.
 */
final class SupplierPlanLine
{
    public function __construct(
        public readonly ProductSupplierPrice $price,
        public readonly int $quantity,
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->price->is_available;
    }

    public function total(): float
    {
        return round($this->price->price * $this->quantity, 2);
    }
}
