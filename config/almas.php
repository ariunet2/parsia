<?php

return [
    // Only this server-side trusted endpoint may be contacted by the sync service.
    'trusted_base_url' => rtrim((string) env('ALMAS_TRUSTED_BASE_URL', 'http://localhost:8089'), '/'),
    'warehouse_code' => '003',
    'response_limit_bytes' => 8 * 1024 * 1024,
    'request_timeout_seconds' => 15,
    'connect_timeout_seconds' => 5,
    'retry_attempts' => 3,

    // Commerce datasets from the Almas API gateway. Each view is the gateway path
    // segment after /Api/GateWay/. A section is fetched only when its view is set.
    // Names and column maps must be confirmed against the Almas API documentation
    // before enabling the real connection; until then the commerce sync stays
    // disabled and report development uses the file-based demo feed.
    'commerce' => [
        'views' => [
            'products' => env('ALMAS_VIEW_PRODUCTS'),
            'suppliers' => env('ALMAS_VIEW_SUPPLIERS'),
            'sales' => env('ALMAS_VIEW_SALES'),
            'purchases' => env('ALMAS_VIEW_PURCHASES'),
            'balances' => env('ALMAS_VIEW_BALANCES'),
        ],
        'maps' => [
            'products' => [],
            'suppliers' => [],
            'sales' => [],
            'purchases' => [],
            'balances' => [],
            // Shared column map applied to each invoice line row of sales and purchases.
            'lines' => [],
        ],
    ],
];
