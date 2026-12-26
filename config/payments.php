<?php

return [
    'mode' => env('PAYMENT_MODE', 'live'),
    'provider' => env('PAYMENT_PROVIDER', 'payway'),
    'merchant' => env('PAYWAY_MERCHANT_ID'),
    'key' => env('PAYWAY_API_KEY'),
    'template' => env('PAYWAY_QR_TEMPLATE', 'template3_color'),
    'bakong' => [
        'gateway_url' => rtrim((string) env('BAKONG_GATEWAY_URL', 'https://lorndavid.online'), '/'),
        'account_id' => ltrim(trim((string) env('BAKONG_ACCOUNT_ID', '')), '@'),
        'merchant_name' => trim((string) env('BAKONG_MERCHANT_NAME', 'GameZone KH')),
        'merchant_city' => trim((string) env('BAKONG_MERCHANT_CITY', 'Phnom Penh')),
        'store_label' => trim((string) env('BAKONG_STORE_LABEL', 'GameZone KH')),
    ],
];
