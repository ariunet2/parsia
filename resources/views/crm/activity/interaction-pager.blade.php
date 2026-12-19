@php
    $fa = fn ($n) => \App\Crm\Activity\ActivityTime::toPersianDigits((string) $n);
    $current = $interactions->currentPage();
    $last = $interactions->lastPage();
    $pages = collect([1, $last])->merge(range(max(1, $current - 2), min($last, $current + 2)))->unique()->sort()->values();
@endphp
@if ($interactions->total() > 0)
    <nav class="crm-pagination" aria-label="صفحه‌بندی تماس‌ها">
        <span>نمایش {{ $fa($interactions->firstItem()) }} تا {{ $fa($interactions->lastItem()) }} از {{ $fa($interactions->total()) }} تماس</span>
        @if ($last > 1)
            <div class="crm-pagination-links">
                @if ($interactions->onFirstPage())
                    <span class="crm-page-link is-disabled" aria-disabled="true">قبلی</span>
                @else
                    <a class="crm-page-link" href="{{ $interactions->previousPageUrl() }}" rel="prev">قبلی</a>
                @endif
                @php($prev = 0)
                @foreach ($pages as $page)
                    @if ($page - $prev > 1)<span class="ix-gap" aria-hidden="true">…</span>@endif
                    @if ($page === $current)
                        <span class="crm-page-link is-active" aria-current="page">{{ $fa($page) }}</span>
                    @else
                        <a class="crm-page-link" href="{{ $interactions->url($page) }}" aria-label="صفحه {{ $fa($page) }}">{{ $fa($page) }}</a>
                    @endif
                    @php($prev = $page)
                @endforeach
                @if ($interactions->hasMorePages())
                    <a class="crm-page-link" href="{{ $interactions->nextPageUrl() }}" rel="next">بعدی</a>
                @else
                    <span class="crm-page-link is-disabled" aria-disabled="true">بعدی</span>
                @endif
            </div>
        @endif
    </nav>
@endif
