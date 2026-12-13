<?php

namespace App\Services\Shipping\Data;

/** One parcel to price or book, in carrier-neutral terms. */
final class ShipmentData
{
    public function __construct(
        public readonly string $reference,
        public readonly string $recipientName,
        public readonly string $recipientPhone,
        public readonly ?string $recipientEmail,
        public readonly string $address,
        public readonly string $city,
        public readonly float $weight,
        public readonly int $pieces,
        public readonly float $codAmount,
        public readonly ?string $notes = null,
    ) {}
}
