@extends('crm.layout')

@section('title', 'فهرست فرصت‌های فروش')
@section('main-class', 'sales-main')

@section('content')
    @php($organization = app(\App\Crm\Administration\OrganizationSettings::class))
    @php($icons = asset('crm-icons.svg'))
    @php($statusLabels = ['open' => 'باز', 'won' => 'موفق', 'lost' => 'ناموفق'])
    @php($tabs = ['open' => 'باز', 'won' => 'موفق', 'lost' => 'ناموفق', 'all' => 'همه'])
    @php($currentStatus = $status ?? 'open')
    @php($tabQuery = array_filter(['q' => $query ?? '', 'customer_id' => request('customer_id')], fn ($v) => filled($v)))

    <div class="pl">
        <div class="pl-head">
            <div>
                <p class="eyebrow">فروش</p>
                <h1>فهرست فرصت‌ها</h1>
                <p class="muted">فرصت‌ها را بر اساس وضعیت بررسی و پیگیری کنید.</p>
            </div>
            <div class="pl-head__actions">
                <a class="pl-btn" href="{{ route('crm.pipeline.index') }}"><svg class="crm-icon" aria-hidden="true"><use href="{{ $icons }}#pipeline"></use></svg>برد فروش</a>
                <a class="pl-btn pl-btn--primary" href="{{ route('crm.pipeline.index', ['new' => 1]) }}#new-opportunity"><svg class="crm-icon" aria-hidden="true"><use href="{{ $icons }}#plus"></use></svg>ثبت فرصت</a>
            </div>
        </div>

        <div class="pl-toolbar">
            <nav class="pl-tabs" aria-label="فیلتر وضعیت">
                @foreach ($tabs as $key => $label)
                    <a href="{{ route('crm.opportunities.index', $tabQuery + ['status' => $key]) }}" class="pl-tab{{ $currentStatus === $key ? ' is-active' : '' }}" @if ($currentStatus === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <form class="pl-search" method="GET" action="{{ route('crm.opportunities.index') }}" role="search">
                @if (request()->filled('customer_id'))<input type="hidden" name="customer_id" value="{{ request('customer_id') }}">@endif
                <input type="hidden" name="status" value="{{ $currentStatus }}">
                <svg class="crm-icon" aria-hidden="true"><use href="{{ $icons }}#search"></use></svg>
                <input id="opportunity-query" name="q" type="search" value="{{ $query ?? '' }}" placeholder="جست‌وجوی نام مشتری یا یادداشت…" aria-label="جست‌وجو">
                <button type="submit">جست‌وجو</button>
            </form>
        </div>

        <section class="pl-card" aria-labelledby="opportunity-list-title">
            <h2 id="opportunity-list-title" class="sr-only">فرصت‌ها</h2>
            @if ($opportunities->isEmpty())
                <div class="pl-empty">
                    <svg class="crm-icon" aria-hidden="true"><use href="{{ $icons }}#opportunities"></use></svg>
                    <p>فرصتی با این فیلترها پیدا نشد.</p>
                    <a class="pl-btn" href="{{ route('crm.opportunities.index') }}">پاک‌کردن فیلترها</a>
                </div>
            @else
                <div class="pl-scroll" tabindex="0" aria-label="فهرست قابل پیمایش فرصت‌های فروش">
                    <table class="pl-table">
                        <thead><tr><th scope="col">مشتری</th><th scope="col">مرحله</th><th scope="col">وضعیت</th><th scope="col" class="is-num">ارزش</th><th scope="col">کارشناس</th><th scope="col">موعد پیگیری</th><th scope="col"><span class="sr-only">مشاهده</span></th></tr></thead>
                        <tbody>
                        @foreach ($opportunities as $opportunity)
                            @php($overdue = $opportunity->status === 'open' && $opportunity->follow_up_at && \Illuminate\Support\Carbon::parse($opportunity->follow_up_at)->isPast())
                            <tr>
                                <th scope="row">
                                    <a class="pl-customer" href="{{ route('crm.opportunities.show', $opportunity) }}">
                                        <span class="pl-avatar" aria-hidden="true">{{ mb_substr($opportunity->customer->display_name, 0, 1) }}</span>
                                        <span>{{ $opportunity->customer->display_name }}</span>
                                    </a>
                                </th>
                                <td><span class="pl-stage">{{ $opportunity->stage->name }}</span></td>
                                <td><span class="pl-status pl-status--{{ $opportunity->status }}">{{ $statusLabels[$opportunity->status] ?? $opportunity->status }}</span></td>
                                <td class="is-num"><strong><bdi>{{ $organization->formatMoney($opportunity->value) }}</bdi></strong> <small>{{ $organization->currencyLabel() }}</small></td>
                                <td>@if ($opportunity->assignee)<span class="pl-owner">{{ $opportunity->assignee->name }}</span>@else<span class="pl-none">بدون مسئول</span>@endif</td>
                                <td>@if ($opportunity->follow_up_at)<span class="pl-due{{ $overdue ? ' is-overdue' : '' }}"><svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ $icons }}#{{ $overdue ? 'alert-triangle' : 'calendar' }}"></use></svg>{{ \App\Crm\Activity\ActivityTime::format($opportunity->follow_up_at) }}@if ($overdue)<span class="sr-only"> (عقب‌افتاده)</span>@endif</span>@else<span class="pl-none">بدون موعد</span>@endif</td>
                                <td class="pl-go"><a href="{{ route('crm.opportunities.show', $opportunity) }}" aria-label="جزئیات فرصت {{ $opportunity->customer->display_name }}">جزئیات<svg class="crm-icon crm-icon-sm" aria-hidden="true" style="transform:scaleX(-1)"><use href="{{ $icons }}#chevron-left"></use></svg></a></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($opportunities->hasPages())
                    <nav class="pl-pager" aria-label="صفحه‌های فرصت‌ها">
                        @if ($opportunities->onFirstPage())<span aria-disabled="true">صفحهٔ قبل</span>@else<a href="{{ $opportunities->previousPageUrl() }}">صفحهٔ قبل</a>@endif
                        <span aria-current="page">صفحهٔ {{ number_format($opportunities->currentPage()) }}</span>
                        @if ($opportunities->hasMorePages())<a href="{{ $opportunities->nextPageUrl() }}">صفحهٔ بعد</a>@else<span aria-disabled="true">صفحهٔ بعد</span>@endif
                    </nav>
                @endif
            @endif
        </section>
    </div>
@endsection
