<?php

return [
    'gateway' => env('PAYMENT_GATEWAY', 'sandbox'),
    'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET'),
    'sandbox_settlement_enabled' => (bool) env('PAYMENT_SANDBOX_SETTLEMENT_ENABLED', false),
];
