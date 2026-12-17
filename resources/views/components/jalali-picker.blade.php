@props([
    'name',
    'value' => null,
    'mode' => 'date',
    'label' => null,
    'placeholder' => null,
    'required' => false,
    'disabled' => false,
    'defaultToday' => false,
    'hint' => null,
])

@php
    $withTime = $mode === 'datetime';
    $displayValue = old($name);

    if ($displayValue === null) {
        if ($value instanceof \DateTimeInterface) {
            $displayValue = \App\Crm\Activity\ActivityTime::toJalaliInput($value, $withTime);
        } elseif (is_string($value) && trim($value) !== '') {
            if (preg_match('/^[1-9][0-9]{3}[\/-][0-9]{2}[\/-][0-9]{2}/', \App\Crm\Activity\ActivityTime::toAsciiDigits(trim($value)))) {
                $displayValue = str_replace('-', '/', \App\Crm\Activity\ActivityTime::toAsciiDigits(trim($value)));
            } else {
                $displayValue = \App\Crm\Activity\ActivityTime::toJalaliInput($value, $withTime);
            }
        } elseif ($defaultToday) {
            $displayValue = \App\Crm\Activity\ActivityTime::toJalaliInput(now(\App\Crm\Activity\ActivityTime::TIMEZONE), $withTime);
        } else {
            $displayValue = '';
        }
    }

    $resolvedPlaceholder = $placeholder ?? ($withTime ? '۱۴۰۳/۰۹/۲۵ ۱۴:۳۰' : '۱۴۰۳/۰۹/۲۵');
    $inputId = $attributes->get('id') ?? 'jalali-'.\Illuminate\Support\Str::slug($name).'-'.\Illuminate\Support\Str::random(4);
@endphp

<div class="crm-field {{ $attributes->get('class') }}" data-jalali-picker data-mode="{{ $mode }}">
    @if($label)
        <label class="crm-label" for="{{ $inputId }}">
            {{ $label }}
            @if($required)<span class="crm-req" aria-hidden="true">*</span>@endif
        </label>
    @endif

    <div class="crm-jalali-control">
        <input
            id="{{ $inputId }}"
            type="text"
            name="{{ $name }}"
            value="{{ $displayValue }}"
            placeholder="{{ $resolvedPlaceholder }}"
            class="crm-input crm-jalali-input"
            dir="ltr"
            autocomplete="off"
            data-jalali-display
            @required($required)
            @disabled($disabled)
            @if($label) aria-label="{{ $label }}" @endif
        >
        <button type="button" class="crm-jalali-toggle" data-jalali-toggle aria-label="باز کردن تقویم شمسی" @disabled($disabled)>
            <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#calendar"/></svg>
        </button>
        <div class="crm-jalali-popover" data-jalali-popover hidden></div>
    </div>

    @if($hint)
        <p class="crm-field-hint">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="crm-field-error" role="alert">{{ $message }}</p>
    @enderror
</div>
