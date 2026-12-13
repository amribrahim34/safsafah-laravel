<?php

namespace App\Services\Shipping\Contracts;

use App\Services\Shipping\Data\BookedShipment;
use App\Services\Shipping\Data\RateQuote;
use App\Services\Shipping\Data\ShipmentData;
use App\Services\Shipping\Data\TrackingResult;

/**
 * What the shop needs from any carrier. Each carrier gets one adapter that translates
 * these calls into its own API, so the rest of the code never knows which one it talks to.
 */
interface ShippingProvider
{
    /** Short id stored on shipments, e.g. "aramex". */
    public function key(): string;

    public function name(): string;

    /** Whether the account details it needs are set. */
    public function isConfigured(): bool;

    /**
     * City names the carrier delivers to.
     *
     * @return array<int, string>
     */
    public function cities(string $search = ''): array;

    /** @throws \App\Exceptions\ShippingException */
    public function rate(ShipmentData $data): RateQuote;

    /**
     * @throws \App\Exceptions\ShippingException when the carrier refused: nothing was created.
     * @throws \App\Exceptions\ShippingOutcomeUnknownException when it may have been created.
     */
    public function createShipment(ShipmentData $data): BookedShipment;

    /** @throws \App\Exceptions\ShippingException */
    public function track(string $trackingNumber): TrackingResult;

    /** The carrier's own public tracking page for a parcel. */
    public function trackingUrl(string $trackingNumber): ?string;
}
