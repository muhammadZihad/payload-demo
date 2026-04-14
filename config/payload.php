<?php

$payloadEnvironment = env('PAYLOAD_ENV', 'production');
$isSandboxPayload = in_array($payloadEnvironment, ['sandbox', 'test'], true);

return [
    'mode' => env('PAYLOAD_MODE', 'demo'),
    'environment' => $payloadEnvironment,
    'client_key' => $isSandboxPayload
        ? env('PAYLOAD_TEST_CLIENT_KEY', env('PAYLOAD_CLIENT_KEY'))
        : env('PAYLOAD_LIVE_CLIENT_KEY', env('PAYLOAD_CLIENT_KEY')),
    'secret_key' => $isSandboxPayload
        ? env('PAYLOAD_TEST_SECRET_KEY', env('PAYLOAD_SECRET_KEY'))
        : env('PAYLOAD_LIVE_SECRET_KEY', env('PAYLOAD_SECRET_KEY')),
    'base_url' => env('PAYLOAD_BASE_URL', 'https://api.payload.com'),
    'webhook_url' => env('PAYLOAD_WEBHOOK_URL'),
    'master_processing_account_id' => env('PAYLOAD_MASTER_PROCESSING_ACCOUNT_ID'),
    'webhook_triggers' => [
        'processing_status',
        'payment',
        'processed',
        'authorized',
        'decline',
        'reject',
        'void',
        'refund',
        'reversal',
    ],
    'platform_fee' => (float) env('PAYLOAD_PLATFORM_FEE', 1),
    'processing_fee_rate' => (float) env('PAYLOAD_PROCESSING_FEE_RATE', 0.029),
    'processing_fee_fixed' => (float) env('PAYLOAD_PROCESSING_FEE_FIXED', 0.30),
];
