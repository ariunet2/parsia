@props(['currentRoute' => null])

@php
    $fromValue = request('from') ?? '';
    $toValue = request('to') ?? '';
@endphp

<form method="GET" action="{{ request()->url() }}" class="crm-filter-bar" aria-label="فیلتر بازهٔ زمانی گزارش">
    <x-jalali-picker name="from" value="{{ $fromValue }}" label="از تاریخ" />
    <x-jalali-picker name="to" value="{{ $toValue }}" label="تا تاریخ" />
    <button type="submit" class="crm-btn crm-btn-primary">
        <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#filter"></use></svg>
        اعمال فیلتر
    </button>
    @if ($fromValue !== '' || $toValue !== '')
        <a href="{{ request()->url() }}" class="crm-btn crm-btn-ghost">
            <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#refresh"></use></svg>
            حذف فیلتر
        </a>
    @endif
</form>
