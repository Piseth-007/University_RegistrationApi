<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Bakong KHQR Merchant / Account Configuration
    |--------------------------------------------------------------------------
    */
    'account_id' => env('BAKONG_ACCOUNT_ID', 'rupp_admissions@aclb'),
    'merchant_name' => env('BAKONG_MERCHANT_NAME', 'ROYAL UNIVERSITY OF PHNOM PENH'),
    'merchant_city' => env('BAKONG_MERCHANT_CITY', 'Phnom Penh'),
    'store_label' => env('BAKONG_STORE_LABEL', 'RUPP Admissions'),
    'default_fee_usd' => (float) env('BAKONG_DEFAULT_FEE_USD', 15.00),
    'khr_exchange_rate' => (int) env('BAKONG_KHR_RATE', 4000),
    'qr_ttl_minutes' => (int) env('BAKONG_QR_TTL_MINUTES', 30),

    /*
    |--------------------------------------------------------------------------
    | Bakong Open API (Live Transaction Verification)
    |--------------------------------------------------------------------------
    | Obtain a JWT token from https://api-bakong.nbc.gov.kh when ready for live
    | automatic transaction verification. Without a token, the QR is still 100%
    | scannable and students can upload their payment slip as usual.
    */
    'api_base_url' => env('BAKONG_API_BASE_URL', 'https://api-bakong.nbc.gov.kh/v1'),
    'api_token' => env('BAKONG_API_TOKEN', ''),
];
