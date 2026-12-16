@extends('crm.layout')

@section('title', 'فهرست فرصت‌های فروش')
@section('main-class', 'sales-main')

@section('content')
    @php($organization = app(\App\Crm\Administration\OrganizationSettings::class))

    <div class="page-heading sales-heading">
        <div><p class="eyebrow">فروش</p><h1>فهرست فرصت‌ها</h1><p class="muted">فرصت‌ها را بر اساس وضعیت بررسی و پیگیری کنید.</p></div>
        <div class="sales-heading__actions"><a class="button-link button-link--secondary" href="{{ route('crm.pipeline.index') }}">رفتن به برد فروش</a><a class="button-link" href="{{ route('crm.pipeline.index', ['new' => 1]) }}#new-opportunity">ثبت فرصت</a></div>
    </div>
    <form class="panel opportunity-filters" method="GET" action="{{ route('crm.opportunities.index') }}">
        @if (request()->filled('customer_id'))<input type="hidden" name="customer_id" value="{{ request('customer_id') }}">@endif
        <div class="field"><label for="opportunity-query">جست‌وجو</label><input id="opportunity-query" name="q" type="search" value="{{ $query ?? '' }}" placeholder="نام مشتری یا محصول"></div>
        <div class="field"><label for="opportunity-list-status">وضعیت</label><select id="opportunity-list-status" name="status"><option value="open" @selected(($status ?? 'open') === 'open')>باز</option><option value="won" @selected(($status ?? '') === 'won')>موفق</option><option value="lost" @selected(($status ?? '') === 'lost')>ناموفق</option><option value="all" @selected(($status ?? '') === 'all')>همه</option></select></div>
        <button type="submit">جست‌وجو</button>
    </form>
    <section class="panel opportunity-table-panel" aria-labelledby="opportunity-list-title">
        <h2 id="opportunity-list-title">فرصت‌ها</h2>
        @if ($opportunities->isEmpty())
            <div class="empty-state"><p>فرصتی با این فیلترها پیدا نشد.</p><a href="{{ route('crm.opportunities.index') }}">پاک‌کردن فیلترها</a></div>
        @else
            <div class="opportunity-table-scroll" tabindex="0" aria-label="فهرست قابل پیمایش فرصت‌های فروش">
                <table class="opportunity-table"><thead><tr><th scope="col">مشتری</th><th scope="col">مرحله</th><th scope="col">وضعیت</th><th scope="col">ارزش</th><th scope="col">کارشناس</th><th scope="col">موعد پیگیری</th><th scope="col"><span class="sr-only">مشاهده</span></th></tr></thead>
                    <tbody>@foreach ($opportunities as $opportunity)
                        <tr><th scope="row"><a href="{{ route('crm.opportunities.show', $opportunity) }}">{{ $opportunity->customer->display_name }}</a></th><td>{{ $opportunity->stage->name }}</td><td><span class="badge {{ $opportunity->status === 'open' ? '' : 'badge--completed' }}">{{ ['open' => 'باز', 'won' => 'موفق', 'lost' => 'ناموفق'][$opportunity->status] ?? $opportunity->status }}</span></td><td><bdi>{{ $organization->formatMoney($opportunity->value) }}</bdi> {{ $organization->currencyLabel() }}</td><td>{{ $opportunity->assignee?->name ?? 'بدون مسئول' }}</td><td>{{ $opportunity->follow_up_at ? \App\Crm\Activity\ActivityTime::format($opportunity->follow_up_at) : 'بدون موعد' }}</td><td><a href="{{ route('crm.opportunities.show', $opportunity) }}">جزئیات</a></td></tr>
                    @endforeach</tbody>
                </table>
            </div>
            @if ($opportunities->hasPages())<nav class="pagination" aria-label="صفحه‌های فرصت‌ها">@if ($opportunities->onFirstPage())<span aria-disabled="true">صفحهٔ قبل</span>@else<a href="{{ $opportunities->previousPageUrl() }}">صفحهٔ قبل</a>@endif<span aria-current="page">صفحهٔ {{ number_format($opportunities->currentPage()) }} از {{ number_format($opportunities->lastPage()) }}</span>@if ($opportunities->hasMorePages())<a href="{{ $opportunities->nextPageUrl() }}">صفحهٔ بعد</a>@else<span aria-disabled="true">صفحهٔ بعد</span>@endif</nav>@endif
        @endif
    </section>
@endsection
