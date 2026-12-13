<?php

namespace App\Services\Shipping\Data;

use App\Enums\ShipmentStatusEnum;

final class TrackingResult
{
    /**
     * @param  array<int, array{code: string, description: string, location: string, at: string|null}>  $events  Newest first.
     */
    public function __construct(
        public readonly ?ShipmentStatusEnum $status,
        public readonly array $events = [],
    ) {}
}
