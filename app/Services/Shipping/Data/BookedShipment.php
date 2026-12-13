<?php

namespace App\Services\Shipping\Data;

final class BookedShipment
{
    public function __construct(
        public readonly string $trackingNumber,
        public readonly ?string $labelUrl = null,
    ) {}
}
