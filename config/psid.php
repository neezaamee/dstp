<?php

return [
    /*
    |--------------------------------------------------------------------------
    | PSID Check Digit Mode
    |--------------------------------------------------------------------------
    | When true: Generates YY + BBB + 6-digit sequence + 1 Luhn check digit (12 digits).
    | When false: Generates YY + BBB + 7-digit sequence (12 digits pure counter).
    | Default: true (recommended for 1Link / ATM / Mobile banking apps).
    */
    'use_check_digit' => filter_var(getenv('PSID_USE_CHECK_DIGIT') ?: ($_ENV['PSID_USE_CHECK_DIGIT'] ?? true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | 1Link Biller Prefix
    |--------------------------------------------------------------------------
    | When assigned by 1Link / Bank of Punjab in the future (e.g., '10045'),
    | set this value to include or prefix with 1Link 1Bill transactions.
    */
    'biller_prefix' => getenv('PSID_BILLER_PREFIX') ?: ($_ENV['PSID_BILLER_PREFIX'] ?? ''),

    /*
    |--------------------------------------------------------------------------
    | Voucher Due Date Duration
    |--------------------------------------------------------------------------
    | The validity period in days from the date of issue printed on the challan.
    | Default: 4 days (legacy default).
    */
    'due_date_days' => (int) (getenv('VOUCHER_DUE_DAYS') ?: ($_ENV['VOUCHER_DUE_DAYS'] ?? 4)),

    /*
    |--------------------------------------------------------------------------
    | Enforce PSID Expiry Rule
    |--------------------------------------------------------------------------
    | When false: Overdue vouchers can still be queried & paid at banks.
    | When true: Overdue vouchers return an 'EXPIRED' status in 1Link Inquiry.
    | Default: false.
    */
    'enforce_expiry' => filter_var(getenv('PSID_ENFORCE_EXPIRY') ?: ($_ENV['PSID_ENFORCE_EXPIRY'] ?? false), FILTER_VALIDATE_BOOLEAN),
];
