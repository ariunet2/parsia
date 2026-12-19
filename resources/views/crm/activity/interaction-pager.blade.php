@php
    $pg = $pager ?? $interactions;
    $noun = $noun ?? 'تماس';
    $fa = fn ($n) => \App\Crm\Activity\ActivityTime::toPersianDigits((string) $n);
    $current = $pg->currentPage();
    $last = $pg->lastPage();
    $pages = collect([1, $last])->merge(range(max(1, $current - 2), min($last, $current + 2)))->unique()->sort()->values();
@endphp
@if ($pg->total() > 0)
    <nav class="crm-pagination" aria-label="صفحه‌بندی">
        <span>نمایش {{ $fa($pg->firstItem()) }} تا {{ $fa($pg->lastItem()) }} از {{ $fa($pg->total()) }} {{ $noun }}</span>
        @if ($last > 1)
            <div class="crm-pagination-links">
                @if ($pg->onFirstPage())
                    <span class="crm-page-link is-disabled" aria-disabled="true">قبلی</span>
                @else
                    <a class="crm-page-link" href="{{ $pg->previousPageUrl() }}" rel="prev">قبلی</a>
                @endif
                @php($prev = 0)
                @foreach ($pages as $page)
                    @if ($page - $prev > 1)<span class="ix-gap" aria-hidden="true">…</span>@endif
                    @if ($page === $current)
                        <span class="crm-page-link is-active" aria-current="page">{{ $fa($page) }}</span>
                    @else
                        <a class="crm-page-link" href="{{ $pg->url($page) }}" aria-label="صفحه {{ $fa($page) }}">{{ $fa($page) }}</a>
                    @endif
                    @php($prev = $page)
                @endforeach
                @if ($pg->hasMorePages())
                    <a class="crm-page-link" href="{{ $pg->nextPageUrl() }}" rel="next">بعدی</a>
                @else
                    <span class="crm-page-link is-disabled" aria-disabled="true">بعدی</span>
                @endif
            </div>
        @endif
    </nav>
@endif
