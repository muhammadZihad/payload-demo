<?php

return [
    'mode' => env('PAYLOAD_MODE', 'demo'),
    'client_key' => env('PAYLOAD_CLIENT_KEY'),
    'secret_key' => env('PAYLOAD_SECRET_KEY'),
    'base_url' => env('PAYLOAD_BASE_URL', 'https://api.payload.com'),
    'platform_fee' => (float) env('PAYLOAD_PLATFORM_FEE', 1),
    'processing_fee_rate' => (float) env('PAYLOAD_PROCESSING_FEE_RATE', 0.029),
    'processing_fee_fixed' => (float) env('PAYLOAD_PROCESSING_FEE_FIXED', 0.30),
];
