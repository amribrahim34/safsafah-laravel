<?php

namespace App\Enums;

enum ShipmentStatusEnum: string
{
    /** Reserved while the carrier is being asked to create it. */
    case BOOKING = 'BOOKING';
    /** The carrier never answered clearly: it may or may not exist on their side. */
    case UNKNOWN = 'UNKNOWN';
    case CREATED = 'CREATED';
    case IN_TRANSIT = 'IN_TRANSIT';
    case OUT_FOR_DELIVERY = 'OUT_FOR_DELIVERY';
    case DELIVERED = 'DELIVERED';
    case RETURNED = 'RETURNED';

    /** A shipment the carrier has confirmed, with a tracking number. */
    public function isBooked(): bool
    {
        return ! in_array($this, [self::BOOKING, self::UNKNOWN], true);
    }
}
