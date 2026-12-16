@extends('crm.layout')

@section('title', 'داشبورد')

@section('content')
    <div class="page-heading">
        <div>
            <h1>داشبورد</h1>
            <p class="muted">نمای کلی فعالیت‌های مشتریان</p>
        </div>
    </div>

    @if ($biSummary !== null)
        @php
            $organization = app(\App\Crm\Administration\OrganizationSettings::class);
            $formatMoney = fn ($amount) => $organization->formatMoney($amount);
            $changePercent = $biSummary['changes']['net_sales']['percent'];
        @endphp
        <section aria-labelledby="dashboard-bi-title">
            <h2 id="dashboard-bi-title">فروش و مشتریان</h2>
            <dl class="summary-grid">
                <div class="summary-card">
                    <dt>فروش خالص سال جاری</dt>
                    <dd><bdi>{{ $formatMoney($biSummary['totals']['net_sales']) }}</bdi> <span class="metric-unit">{{ $organization->currencyLabel() }}</span></dd>
                    @if ($changePercent !== null)
                        <span class="muted">({{ $changePercent > 0 ? '+' : '' }}{{ $changePercent }}٪ نسبت به دورهٔ قبل)</span>
                    @endif
                </div>
                <div class="summary-card">
                    <dt>شمار فاکتور</dt>
                    <dd>{{ $biSummary['totals']['invoice_count'] }}</dd>
                </div>
                @if (isset($biSummary['totals']['gross_profit']))
                    <div class="summary-card">
                        <dt>سود ناخالص</dt>
                        <dd><bdi>{{ $formatMoney($biSummary['totals']['gross_profit']) }}</bdi> <span class="metric-unit">{{ $organization->currencyLabel() }}</span></dd>
                    </div>
                @endif
                <div class="summary-card">
                    <dt>مشتریان فعال (۹۰ روز)</dt>
                    <dd>{{ $biSummary['customers']['active_last_90_days'] }}</dd>
                </div>
                <div class="summary-card">
                    <dt>مشتریان غیرفعال</dt>
                    <dd>{{ $biSummary['customers']['inactive'] }}</dd>
                </div>
                @if ($biSummary['alerts']['open'] > 0)
                    <div class="summary-card">
                        <dt>هشدارهای باز</dt>
                        <dd>{{ $biSummary['alerts']['open'] }} <span class="muted">({{ $biSummary['alerts']['critical'] }} فوری)</span></dd>
                    </div>
                @endif
            </dl>
        </section>
    @endif

    @if ($canViewActivity)
        <section aria-labelledby="dashboard-activity-title">
            <h2 id="dashboard-activity-title">فعالیت‌های پیگیری</h2>
            <dl class="summary-grid">
                <div class="summary-card">
                    <dt>پیگیری‌های امروز</dt>
                    <dd><a href="{{ route('crm.follow-ups.index', ['status' => 'today']) }}">{{ $metrics['today'] ?? 0 }}</a></dd>
                </div>
                <div class="summary-card">
                    <dt>پیگیری‌های معوق</dt>
                    <dd><a href="{{ route('crm.follow-ups.index', ['status' => 'overdue']) }}">{{ $metrics['overdue'] ?? 0 }}</a></dd>
                </div>
                <div class="summary-card">
                    <dt>اقدام‌های برنامه‌ریزی‌شده</dt>
                    <dd><a href="{{ route('crm.follow-ups.index', ['status' => 'scheduled', 'kind' => 'action']) }}">{{ $metrics['plannedActions'] }}</a></dd>
                </div>
                <div class="summary-card">
                    <dt>اقدام‌های انجام‌شده</dt>
                    <dd><a href="{{ route('crm.follow-ups.index', ['status' => 'completed', 'kind' => 'action']) }}">{{ $metrics['completedActions'] }}</a></dd>
                </div>
                <div class="summary-card">
                    <dt>تماس‌های انجام‌شده</dt>
                    <dd><a href="{{ route('crm.interactions.index', ['type' => 'phone']) }}">{{ $metrics['completedCalls'] }}</a></dd>
                </div>
                <div class="summary-card">
                    <dt>تماس‌های برنامه‌ریزی‌شده</dt>
                    <dd><a href="{{ route('crm.follow-ups.index', ['status' => 'scheduled', 'kind' => 'phone']) }}">{{ $metrics['plannedCalls'] }}</a></dd>
                </div>
            </dl>
        </section>

        <div class="activity-grid">
            @foreach (['today' => 'پیگیری‌های امروز', 'overdue' => 'پیگیری‌های معوق'] as $previewKey => $title)
                <section class="panel" aria-labelledby="follow-up-preview-{{ $previewKey }}">
                    <h2 id="follow-up-preview-{{ $previewKey }}">{{ $title }}</h2>
                    @forelse ($followUpPreviews[$previewKey] as $followUp)
                        <article class="record">
                            <h3><a href="{{ route('crm.customers.show', $followUp->customer) }}">{{ $followUp->customer->display_name }}</a> — {{ $followUp->title }}</h3>
                            <div class="record__meta">
                                <span>{{ \App\Crm\Activity\ActivityTime::format($followUp->due_at) }}</span>
                                @if ($followUp->assignedUser)<span>مسئول: {{ $followUp->assignedUser->name }}</span>@endif
                            </div>
                        </article>
                    @empty
                        <p class="muted">پیگیری‌ای برای نمایش وجود ندارد.</p>
                    @endforelse
                    <a href="{{ route('crm.follow-ups.index', ['status' => $previewKey]) }}">نمایش همه</a>
                </section>
            @endforeach
        </div>
    @else
        <section class="panel" aria-labelledby="dashboard-customers-title">
            <h2 id="dashboard-customers-title">مشتریان</h2>
            <p>برای دیدن مشتریان در دسترس خود به فهرست مشتریان بروید.</p>
            <a href="{{ route('crm.customers.index') }}">نمایش مشتریان</a>
        </section>
    @endif
@endsection
