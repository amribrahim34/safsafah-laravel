<?php

$appUrl = (string) env('APP_URL', 'http://localhost');
$defaultAssetUrl = str_starts_with($appUrl, 'https://') ? $appUrl : 'https://api.safsafah.com';

return [
    /*
    |--------------------------------------------------------------------------
    | Google Merchant Center Primary Product Feed Configuration
    |--------------------------------------------------------------------------
    */
    'google_merchant' => [
        'storage_directory' => storage_path('app/public/feeds'),

        'locales' => ['en', 'ar'],

        'chunk_size' => 200,

        'frontend_url' => rtrim((string) env('FEEDS_FRONTEND_URL', 'https://safsafah.com'), '/'),

        'asset_url' => rtrim((string) env('FEEDS_ASSET_URL', $defaultAssetUrl), '/'),

        'country' => 'EG',

        'currency' => 'EGP',

        'timezone' => 'Africa/Cairo',

        /*
         | Single place to configure default stock availability until a stock
         | column is added to the products table.
         */
        'availability' => env('FEEDS_DEFAULT_AVAILABILITY', 'in_stock'),

        'shipping' => [
            'country' => 'EG',
            'service' => 'Standard',
            'fee' => (float) env('FEEDS_SHIPPING_FEE', 50.00),
            'free_threshold' => (float) env('FEEDS_FREE_SHIPPING_THRESHOLD', 2000.00),
            'min_handling_time' => (int) env('FEEDS_MIN_HANDLING_TIME', 0),
            'max_handling_time' => (int) env('FEEDS_MAX_HANDLING_TIME', 1),
            'min_transit_time' => (int) env('FEEDS_MIN_TRANSIT_TIME', 1),
            'max_transit_time' => (int) env('FEEDS_MAX_TRANSIT_TIME', 5),
        ],

        'channel' => [
            'en' => [
                'title' => 'Safsafah Egypt Product Feed',
                'description' => 'Safsafah Egypt skincare, haircare, bodycare, and beauty products.',
            ],
            'ar' => [
                'title' => 'صفصافة مصر - كتالوج المنتجات',
                'description' => 'منتجات العناية بالبشرة والشعر والجسم والجمال من صفصافة مصر.',
            ],
        ],

        'google_product_category' => [
            'default' => 'Health & Beauty > Personal Care > Cosmetics > Skin Care',
            'map' => [
                'haircare' => 'Health & Beauty > Personal Care > Hair Care',
                'shampoo' => 'Health & Beauty > Personal Care > Hair Care',
                'conditioner' => 'Health & Beauty > Personal Care > Hair Care',
                'treatments' => 'Health & Beauty > Personal Care > Hair Care',
                'styling' => 'Health & Beauty > Personal Care > Hair Care',
                'makeup' => 'Health & Beauty > Personal Care > Cosmetics > Makeup',
                'body-wash' => 'Health & Beauty > Personal Care > Cosmetics > Bath & Body',
                'body wash' => 'Health & Beauty > Personal Care > Cosmetics > Bath & Body',
            ],
        ],
    ],
];
