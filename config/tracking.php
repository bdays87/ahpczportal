<?php

return [
    // Minutes without any keyboard, mouse or touch activity before a user is signed out. 0 switches it off.
    'idle_minutes' => (int) env('SESSION_IDLE_MINUTES', 15),

    // Seconds of warning shown before the automatic sign-out
    'idle_warning_seconds' => (int) env('SESSION_IDLE_WARNING_SECONDS', 60),

    // Addresses of a proxy in front of the site (comma separated, or *). Leave empty when there is none.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // Ask the user's browser for its position (the browser asks the user for permission; needs https)
    'browser_location' => env('TRACK_BROWSER_LOCATION', true),

    // Town and country from the IP address. Empty = off. When set, each user's public IP address is sent
    // to that service. {ip} is replaced, e.g. https://ipwho.is/{ip}
    'geoip_url' => env('GEOIP_URL'),

    // Times on the audit and login screens are shown in this zone (they are stored in UTC)
    'timezone' => env('AUDIT_TIMEZONE', 'Africa/Harare'),

    // Finance changes made outside these hours, or at weekends, are listed as exceptions
    'office_hours' => ['from' => (int) env('OFFICE_HOURS_FROM', 7), 'to' => (int) env('OFFICE_HOURS_TO', 18)],

    // Tables shown on the Finance Audit page, by group
    'finance_tables' => [
        'Invoices' => ['invoices'],
        'Receipts' => ['receipts'],
        'Payments' => ['suspenses', 'banktransactions', 'manualpayments', 'paynowtransactions', 'proofofpayments'],
        'Fees and rates' => ['registrationfees', 'renewalfees', 'restorationfees', 'applicationfees', 'studentregistrationfees',
            'penalties', 'penalty_periods', 'discounts', 'settlementsplits', 'exchangerates', 'currencies', 'banks', 'bankaccounts',
            'paymentchannels', 'paymentchannelparameters'],
        'Accounting' => ['accounts_payable_invoices', 'accounts_payable_payments', 'accounts_receivable_invoices',
            'accounts_receivable_receipts', 'ap_invoice_payments', 'ar_invoice_receipts', 'journals', 'journal_entries',
            'journal_entry_lines', 'budgets', 'budget_lines'],
    ],
];
