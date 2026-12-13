<?php

return [
    'unknown_provider' => 'This shipping company is not available.',
    'not_configured' => ':provider account details are not set on the server.',
    'shipper_missing' => 'The pickup name, phone, address and city (SHIPPER_*) are not set on the server.',
    'unreachable' => 'Could not reach :provider. Try again in a moment.',
    'unreadable' => ':provider sent an unexpected answer. Check your :provider account before trying again.',
    'no_rate' => ':provider did not return a price for this parcel.',
    'order_not_shippable' => 'An order in this status cannot be shipped.',
    'already_booked' => 'This order already has a shipment.',
    'no_shipment' => 'This order has no shipment.',
    'booking_in_progress' => 'This booking is still in progress. Wait a couple of minutes.',
    'discarded' => 'The shipment record was removed.',
    'attributes' => [
        'recipient_name' => 'recipient name',
        'phone' => 'phone',
        'address' => 'address',
        'city' => 'city',
        'weight' => 'weight',
        'pieces' => 'pieces',
        'cod_amount' => 'cash on delivery amount',
        'provider' => 'shipping company',
    ],
];
