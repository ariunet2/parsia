@props([
    'value' => null,
    'mode' => 'date',
    'digits' => 'fa',
    'fallback' => '—',
])

@php
    $persianDigits = $digits !== 'en';
    $formatted = match ($mode) {
        'datetime' => \App\Crm\Activity\ActivityTime::formatDateTime($value, $persianDigits),
        'time' => \App\Crm\Activity\ActivityTime::formatTime($value, $persianDigits),
        default => \App\Crm\Activity\ActivityTime::formatDate($value, $persianDigits),
    };
    if ($formatted === '—' && $fallback !== null) {
        $formatted = $fallback;
    }
@endphp

<span {{ $attributes->merge(['class' => 'crm-jalali-date', 'dir' => 'ltr']) }}>{{ $formatted }}</span>
