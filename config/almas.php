<?php

return [
    // Only this server-side trusted endpoint may be contacted by the sync service.
    'trusted_base_url' => rtrim((string) env('ALMAS_TRUSTED_BASE_URL', 'http://localhost:8089'), '/'),
    'warehouse_code' => '003',
    'response_limit_bytes' => 8 * 1024 * 1024,
    'request_timeout_seconds' => 15,
    'connect_timeout_seconds' => 5,
    'retry_attempts' => 3,
];
