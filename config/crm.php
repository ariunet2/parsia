<?php

return [
    // Approved targets keyed by CRM user ID. Each target is optional.
    'suggested_targets' => [],

    'bi' => [
        // Seasonal shopping windows as Jalali month numbers (1..12) shared by all years.
        // Ramadan moves ~11 days earlier each year; adjust its window annually in config.
        'occasions' => [
            ['key' => 'yalda', 'name' => 'یلدا', 'months' => [9]],
            ['key' => 'nowruz', 'name' => 'نوروز', 'months' => [12, 1]],
            ['key' => 'ramadan', 'name' => 'رمضان', 'months' => [11, 12]],
        ],
        // A customer is seasonal when the peak Jalali month holds at least this share of purchases.
        'seasonal_peak_share' => 0.5,
    ],
];
