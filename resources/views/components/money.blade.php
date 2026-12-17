@props([
    'value' => 0,
    'digits' => 'fa',
])

@php
    $formatted = number_format((float) $value, 0, '.', ',');
    if ($digits !== 'en') {
        $formatted = \App\Crm\Activity\ActivityTime::toPersianDigits($formatted);
    }
@endphp

<span {{ $attributes->merge(['class' => 'crm-money', 'dir' => 'ltr']) }}>{{ $formatted }}</span>
