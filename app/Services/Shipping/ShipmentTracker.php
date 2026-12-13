<?php

namespace App\Services\Shipping;

use App\Exceptions\ShippingException;
use App\Models\Shipment;

/** Keeps a shipment's stored tracking current; used by both the admin panel and the storefront. */
class ShipmentTracker
{
    public function __construct(private readonly ShippingManager $shipping) {}

    /**
     * Asks the carrier for news unless it was asked recently.
     *
     * @throws ShippingException when the carrier cannot be asked.
     */
    public function refresh(Shipment $shipment, bool $force = false): Shipment
    {
        if (! $shipment->status->isBooked()) {
            return $shipment;
        }

        $fresh = $shipment->tracked_at?->gt(now()->subMinutes(config('shipping.tracking_cache_minutes')));

        if ($fresh && ! $force) {
            return $shipment;
        }

        $result = $this->shipping->provider($shipment->provider)->track($shipment->tracking_number);

        $shipment->update([
            // No news keeps what is already known.
            'status' => $result->status ?? $shipment->status,
            'events' => $result->events ?: $shipment->events,
            'tracked_at' => now(),
        ]);

        return $shipment;
    }

    public function trackingUrl(Shipment $shipment): ?string
    {
        if (! $shipment->tracking_number || ! in_array($shipment->provider, $this->shipping->keys(), true)) {
            return null;
        }

        return $this->shipping->provider($shipment->provider)->trackingUrl($shipment->tracking_number);
    }
}
