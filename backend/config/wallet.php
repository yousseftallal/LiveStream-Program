<?php

return [
    'platform_treasury_account_code' => env('PLATFORM_TREASURY_ACCOUNT_CODE', 'platform:coins'),
    'agency_commission_bps' => (int) env('AGENCY_COMMISSION_BPS', 0),
    'withdrawal_fiat_per_coin' => env('WITHDRAWAL_FIAT_PER_COIN'),
    'withdrawal_currency_code' => env('WITHDRAWAL_CURRENCY_CODE', 'USD'),
];
