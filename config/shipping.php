<?php

use App\Services\Shipping\Aramex\AramexAdapter;

return [

    /*
    | Every carrier the admin can price and book with. To add one (e.g. Bosta), write a class
    | that implements App\Services\Shipping\Contracts\ShippingProvider and list it here.
    */
    'providers' => [
        'aramex' => AramexAdapter::class,
    ],

    // Defaults the admin can change per order before asking for a price.
    'defaults' => [
        'weight_per_item_kg' => (float) env('SHIPPING_WEIGHT_PER_ITEM_KG', 0.3),
        'min_weight_kg' => (float) env('SHIPPING_MIN_WEIGHT_KG', 0.5),
        'description' => env('SHIPPING_GOODS_DESCRIPTION', 'Cosmetics'),
    ],

    'country_code' => 'EG',
    'currency' => 'EGP',

    // Where the courier collects the parcels from.
    'shipper' => [
        'name' => env('SHIPPER_NAME'),
        'company' => env('SHIPPER_COMPANY', 'Safsafah'),
        'phone' => env('SHIPPER_PHONE'),
        'email' => env('SHIPPER_EMAIL'),
        'address' => env('SHIPPER_ADDRESS'),
        'city' => env('SHIPPER_CITY'),
    ],

    // How long a tracking answer is reused before the carrier is asked again.
    'tracking_cache_minutes' => (int) env('SHIPPING_TRACKING_CACHE_MINUTES', 10),

    'aramex' => [
        // The default is Aramex's TEST server, so a developer machine can never book a real
        // courier by accident. Production must set https://ws.aramex.net/ShippingAPI.V2
        'base_url' => env('ARAMEX_BASE_URL', 'https://ws.dev.aramex.net/ShippingAPI.V2'),
        'username' => env('ARAMEX_USERNAME'),
        'password' => env('ARAMEX_PASSWORD'),
        'account_number' => env('ARAMEX_ACCOUNT_NUMBER'),
        'account_pin' => env('ARAMEX_ACCOUNT_PIN'),
        'account_entity' => env('ARAMEX_ACCOUNT_ENTITY', 'CAI'),
        'account_country_code' => env('ARAMEX_ACCOUNT_COUNTRY_CODE', 'EG'),
        // Domestic overnight parcel, prepaid by the shipper. Your Aramex contract decides these.
        'product_group' => env('ARAMEX_PRODUCT_GROUP', 'DOM'),
        'product_type' => env('ARAMEX_PRODUCT_TYPE', 'ONP'),
        'payment_type' => env('ARAMEX_PAYMENT_TYPE', 'P'),
        'tracking_url' => 'https://www.aramex.com/track/results?ShipmentNumber=%s',
    ],
];
