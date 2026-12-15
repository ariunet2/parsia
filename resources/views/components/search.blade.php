@props([
    'action',
    'id',
    'label' => 'جست‌وجو',
    'name' => 'q',
    'value' => '',
    'placeholder' => null,
    'clearUrl' => null,
])

<form method="get" action="{{ $action }}" role="search" aria-labelledby="{{ $id }}-label" {{ $attributes->class('search-form') }}>
    {{ $slot }}
    <label class="field" for="{{ $id }}">
        <span id="{{ $id }}-label">{{ $label }}</span>
        <input type="search" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" placeholder="{{ $placeholder }}" dir="auto">
    </label>
    <div class="search-form__actions">
        <button class="button" type="submit">جست‌وجو</button>
        @if ($clearUrl && filled($value))
            <a class="button button--quiet" href="{{ $clearUrl }}">پاک‌کردن جست‌وجو</a>
        @endif
    </div>
</form>
