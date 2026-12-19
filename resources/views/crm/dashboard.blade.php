@extends('crm.layout')

@section('title', 'داشبورد')

@section('subtitle')
    @php
        $dateFormatter = new \IntlDateFormatter('fa_IR@calendar=persian', \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, 'Asia/Tehran');
        $today = $dateFormatter->format(\Carbon\Carbon::now('Asia/Tehran'));
    @endphp
    {{ $today }} · خوش آمدید، {{ auth()->user()->name }}
@endsection

@section('actions')
    @if (auth()->user()->hasPermission('crm.customers.create'))
        <a class="crm-btn crm-btn-primary" href="{{ route('crm.customers.create') }}">
            <svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#customers"></use></svg>
            مشتری جدید
        </a>
    @endif
    @if ($canViewActivity)
        <a class="crm-btn crm-btn-soft" href="{{ route('crm.follow-ups.index', ['status' => 'today']) }}">پیگیری‌های امروز</a>
    @endif
@endsection

@section('content')
    @php
        $organization = app(\App\Crm\Administration\OrganizationSettings::class);
        $money = fn ($amount) => $organization->formatMoney($amount);
        $fa = fn ($value) => strtr((string) $value, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
        $labels = \App\Crm\Activity\ActivityLabels::class;
        $icon = fn (string $name, string $size = '') => '<svg class="crm-icon '.$size.'" aria-hidden="true"><use href="'.asset('crm-icons.svg').'#'.$name.'"></use></svg>';
        $trend = $biSummary['monthly_trend'] ?? null;
        $salesChange = $biSummary['changes']['net_sales']['percent'] ?? null;
        $hasSales = $biSummary !== null && ($biSummary['totals']['net_sales'] ?? 0) > 0;
    @endphp

    <style>
        .db { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 16px; margin-top: 20px; }
        .db + .db { margin-top: 16px; }
        .db-card { grid-column: span 12; }
        .db-kpi--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .db-s3, .db-s4, .db-s5, .db-s6, .db-s7, .db-s8 { grid-column: span 12; }
        .db-s3 { grid-column: span 3; } .db-s4 { grid-column: span 4; } .db-s5 { grid-column: span 5; }
        .db-s6 { grid-column: span 6; } .db-s7 { grid-column: span 7; } .db-s8 { grid-column: span 8; }

        .db-card { display: flex; flex-direction: column; min-width: 0; padding: 20px 22px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); box-shadow: var(--shadow-xs); transition: box-shadow .2s var(--ease), border-color .2s var(--ease); }
        .db-card:hover { box-shadow: var(--shadow-sm); border-color: var(--border-strong); }
        .db-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
        .db-head h2 { margin: 0; font-size: 1rem; font-weight: 700; color: var(--ink); display: flex; align-items: center; gap: 8px; }
        .db-head h2 .crm-icon { color: var(--brand); }
        .db-head a, .db-more { display: inline-flex; align-items: center; gap: 4px; min-height: 40px; padding: 0 10px; border-radius: var(--radius-xs); font-size: .85rem; color: var(--brand); text-decoration: none; transition: background .15s var(--ease); }
        .db-head a:hover, .db-more:hover { background: var(--brand-soft); }
        .db-head a:focus-visible, .db-more:focus-visible, .db a:focus-visible { outline: 2px solid var(--brand); outline-offset: 2px; }
        .db-empty { margin: auto 0; padding: 22px 0 8px; color: var(--muted); font-size: .92rem; }

        /* Hero */
        .db-hero { position: relative; overflow: hidden; background: linear-gradient(160deg, var(--brand-dark) 0%, var(--brand) 100%); border: 0; color: #fff; }
        .db-hero:hover { box-shadow: var(--shadow-md); }
        .db-hero::after { content: ""; position: absolute; inset-inline-end: -60px; top: -60px; width: 220px; height: 220px; border-radius: 50%; background: rgba(255, 255, 255, .08); pointer-events: none; }
        .db-hero-label { display: flex; align-items: center; gap: 8px; font-size: .9rem; color: rgba(255, 255, 255, .78); }
        .db-hero-value { margin: 10px 0 2px; font-size: 2.35rem; font-weight: 800; line-height: 1.2; letter-spacing: -.01em; }
        .db-hero-unit { margin-inline-start: 6px; font-size: .95rem; font-weight: 500; color: rgba(255, 255, 255, .75); }
        .db-delta { display: inline-flex; align-items: center; gap: 6px; margin-top: 6px; padding: 4px 10px; border-radius: var(--radius-full); font-size: .82rem; font-weight: 600; background: rgba(255, 255, 255, .14); }
        .db-delta.up svg { color: #a7f3d0; } .db-delta.down svg { color: #fecaca; }
        .db-hero-sub { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: auto; padding-top: 18px; }
        .db-hero-sub div { padding-top: 12px; border-top: 1px solid rgba(255, 255, 255, .18); }
        .db-hero-sub span { display: block; font-size: .8rem; color: rgba(255, 255, 255, .72); }
        .db-hero-sub b { display: block; margin-top: 2px; font-size: 1.02rem; font-weight: 700; }
        .db-hero-light { background: var(--surface); color: var(--ink); border: 1px solid var(--border); }
        .db-hero-light::after { background: var(--brand-soft); }
        .db-hero-light .db-hero-label, .db-hero-light .db-hero-sub span, .db-hero-light .db-hero-unit { color: var(--muted); }
        .db-hero-light .db-hero-value { color: var(--ink); }
        .db-hero-light .db-hero-sub div { border-color: var(--border); }
        .db-hero-light .db-delta { background: var(--danger-bg); color: var(--danger); }
        .db-hero-pair { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 14px; }
        .db-hero-pair a { display: block; padding: 14px 16px; border-radius: var(--radius-md); background: var(--brand-soft); color: var(--ink); text-decoration: none; transition: background .15s var(--ease), transform .15s var(--ease); }
        .db-hero-pair a:hover { background: var(--brand-soft-2); transform: translateY(-1px); }
        .db-hero-pair a.is-urgent { background: var(--danger-bg); }
        .db-hero-pair a.is-urgent:hover { box-shadow: var(--shadow-sm); }
        .db-hero-pair span { display: block; font-size: .82rem; color: var(--muted); }
        .db-hero-pair b { display: block; margin-top: 2px; font-size: 1.7rem; font-weight: 800; line-height: 1.2; }
        .db-hero-pair a.is-urgent b { color: var(--danger); }

        /* Legend + charts */
        .db-legend { display: flex; align-items: center; gap: 16px; font-size: .82rem; color: var(--muted); }
        .db-legend span { display: inline-flex; align-items: center; gap: 6px; }
        .db-swatch { width: 12px; height: 12px; border-radius: 3px; background: var(--brand); }
        .db-swatch--line { width: 18px; height: 3px; border-radius: 2px; background: var(--info); }
        .db-chart { position: relative; flex: 1; min-height: 240px; }
        .db-chart svg { display: block; width: 100%; overflow: visible; }
        .db-chart text { font-family: inherit; font-size: 11px; fill: var(--muted); }
        .db-chart .is-hit { fill: transparent; cursor: pointer; }
        .db-chart .is-hit:focus { outline: none; }
        .db-chart .is-hit:focus-visible + .db-focus { opacity: 1; }
        .db-chart .is-bar { fill: var(--brand); transition: opacity .15s var(--ease); }
        .db-chart .is-bar.is-empty { fill: var(--brand-soft-2); }
        .db-chart .is-zero { fill: var(--brand); }
        .db-chart .is-line { fill: none; stroke: var(--info); stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; }
        .db-chart .is-dot { fill: var(--surface); stroke: var(--info); stroke-width: 2; }
        .db-chart .is-grid { stroke: var(--border); stroke-dasharray: 3 4; }
        .db-chart .is-hint { opacity: 0; fill: var(--surface-hover); transition: opacity .12s var(--ease); }
        .db-chart .is-hit:hover + .is-hint, .db-chart .is-hit:hover ~ .is-bar, .db-chart .is-hit:focus-visible ~ .is-bar { opacity: 1; }
        .db-chart .is-hit:hover ~ .is-bar { fill: var(--brand-hover); }
        .db-tooltip { position: absolute; z-index: 2; min-width: 150px; padding: 10px 12px; border-radius: var(--radius-sm); background: var(--ink); color: #fff; font-size: .82rem; line-height: 1.7; pointer-events: none; opacity: 0; transform: translateY(4px); transition: opacity .12s var(--ease), transform .12s var(--ease); box-shadow: var(--shadow-md); }
        .db-tooltip.is-on { opacity: 1; transform: translateY(0); }
        .db-tooltip b { display: block; margin-bottom: 2px; color: rgba(255, 255, 255, .75); font-weight: 600; }
        .db-tooltip i { display: inline-block; width: 8px; height: 8px; margin-inline-end: 6px; border-radius: 2px; background: var(--brand); }
        .db-tooltip i.is-line { width: 12px; height: 3px; border-radius: 2px; background: var(--info); }

        .db-donut { display: grid; grid-template-columns: 168px 1fr; align-items: center; gap: 18px; flex: 1; }
        .db-donut svg { display: block; }
        .db-donut .track { fill: none; stroke: var(--surface-hover); stroke-width: 22; }
        .db-donut .seg { fill: none; stroke-width: 22; transition: stroke-width .15s var(--ease), opacity .15s var(--ease); cursor: pointer; }
        .db-donut .seg:hover, .db-donut .seg:focus { stroke-width: 27; outline: none; }
        .db-donut.has-focus .seg:not(:hover):not(:focus) { opacity: .35; }
        .db-donut text { font-family: inherit; fill: var(--ink); }
        .db-donut .center-label { font-size: 11px; fill: var(--muted); }
        .db-donut .center-value { font-size: 18px; font-weight: 800; }
        .db-list { margin: 0; padding: 0; list-style: none; }
        .db-list li { display: flex; flex-direction: column; gap: 6px; padding: 8px 10px; border-radius: var(--radius-sm); transition: background .15s var(--ease); }
        .db-list li:hover { background: var(--surface-hover); }
        .db-list .row { display: flex; align-items: center; justify-content: space-between; gap: 12px; font-size: .9rem; }
        .db-list .row span { display: inline-flex; align-items: center; gap: 8px; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .db-list .row b { font-weight: 700; color: var(--ink); white-space: nowrap; }
        .db-list a { color: var(--ink); text-decoration: none; }
        .db-list a:hover { color: var(--brand); text-decoration: underline; }
        .db-bar { height: 6px; border-radius: var(--radius-full); background: var(--surface-hover); overflow: hidden; }
        .db-bar i { display: block; height: 100%; border-radius: inherit; background: var(--brand); transition: width .6s var(--ease); }
        .db-list li:nth-child(2) .db-bar i { background: var(--info); }
        .db-list li:nth-child(3) .db-bar i { background: var(--warning); }
        .db-list li:nth-child(n+4) .db-bar i { background: var(--muted-2); }
        .db-pill { display: inline-flex; align-items: center; gap: 4px; padding: 1px 8px; border-radius: var(--radius-full); font-size: .74rem; font-weight: 600; background: var(--brand-soft); color: var(--brand); }
        .db-pill--info { background: var(--info-bg); color: var(--info); }
        .db-pill--warning { background: var(--warning-bg); color: var(--warning); }
        .db-pill--danger { background: var(--danger-bg); color: var(--danger); }

        /* KPI strip */
        .db-kpi { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 0; padding: 0; overflow: hidden; }
        .db-kpi > div { display: flex; align-items: center; gap: 12px; padding: 18px 20px; border-inline-start: 1px solid var(--border); }
        .db-kpi > div:first-child { border-inline-start: 0; }
        .db-kpi a { display: flex; align-items: center; gap: 12px; width: 100%; height: 100%; color: inherit; text-decoration: none; transition: background .15s var(--ease); }
        .db-kpi a:hover { background: var(--surface-hover); }
        .db-kpi-icon { display: grid; place-items: center; flex: none; width: 40px; height: 40px; border-radius: var(--radius-sm); background: var(--brand-soft); color: var(--brand); }
        .db-kpi-icon--danger { background: var(--danger-bg); color: var(--danger); }
        .db-kpi-icon--warning { background: var(--warning-bg); color: var(--warning); }
        .db-kpi-icon--info { background: var(--info-bg); color: var(--info); }
        .db-kpi span { display: block; font-size: .8rem; color: var(--muted); }
        .db-kpi b { display: block; font-size: 1.25rem; font-weight: 800; line-height: 1.3; color: var(--ink); }
        .db-kpi .db-kpi-col { min-width: 0; }

        /* Records */
        .db-records { display: flex; flex-direction: column; }
        .db-record { display: flex; align-items: flex-start; gap: 12px; padding: 11px 10px; border-radius: var(--radius-sm); text-decoration: none; color: inherit; transition: background .15s var(--ease); }
        .db-record:hover { background: var(--surface-hover); }
        .db-record + .db-record { margin-top: 2px; }
        .db-record-icon { display: grid; place-items: center; flex: none; width: 36px; height: 36px; border-radius: var(--radius-full); background: var(--brand-soft); color: var(--brand); }
        .db-record-icon--danger { background: var(--danger-bg); color: var(--danger); }
        .db-record-icon--warning { background: var(--warning-bg); color: var(--warning); }
        .db-record-icon--info { background: var(--info-bg); color: var(--info); }
        .db-record-body { flex: 1; min-width: 0; }
        .db-record-body b { display: block; font-size: .93rem; font-weight: 700; color: var(--ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .db-record-body span { display: block; margin-top: 2px; font-size: .8rem; color: var(--muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .db-record-meta { display: flex; align-items: center; gap: 6px; flex: none; margin-top: 4px; font-size: .78rem; color: var(--muted); white-space: nowrap; }
    </style>

    {{-- Sales band: manager sees sales hero and trend, others see today's work --}}
    @if ($biSummary !== null)
        <div class="db">
            <section class="db-card db-hero db-s4" aria-labelledby="db-sales-title">
                <div class="db-hero-label" id="db-sales-title">{!! $icon('trending-up') !!} فروش خالص سال جاری</div>
                <div class="db-hero-value"><bdi>{{ $money($biSummary['totals']['net_sales']) }}</bdi><span class="db-hero-unit">{{ $organization->currencyLabel() }}</span></div>
                @if ($salesChange !== null)
                    <span class="db-delta {{ $salesChange >= 0 ? 'up' : 'down' }}">
                        {!! $icon($salesChange >= 0 ? 'trending-up' : 'alert-triangle', 'crm-icon-sm') !!}
                        {{ $fa(abs($salesChange)) }}٪ نسبت به دورهٔ قبل
                    </span>
                @endif
                <div class="db-hero-sub">
                    <div><span>شمار فاکتور</span><b>{{ $fa($biSummary['totals']['invoice_count']) }}</b></div>
                    <div><span>سود ناخالص</span><b><bdi>{{ $money($biSummary['totals']['gross_profit'] ?? 0) }}</bdi></b></div>
                </div>
            </section>

            <section class="db-card db-s8" aria-labelledby="db-trend-title">
                <div class="db-head">
                    <h2 id="db-trend-title">{!! $icon('performance') !!} روند ماهانهٔ فروش</h2>
                    <a href="{{ route('crm.bi.dashboard') }}">گزارش فروش</a>
                </div>
                @if ($trend !== null && $hasSales)
                    <div class="db-legend">
                        <span><i class="db-swatch"></i>{{ $fa($trend['current_year']) }}</span>
                        <span><i class="db-swatch db-swatch--line"></i>{{ $fa($trend['previous_year']) }}</span>
                    </div>
                    <div class="db-chart" id="db-trend" tabindex="-1"></div>
                @else
                    <p class="db-empty">در این دوره فروش ثبت‌شده‌ای برای نمایش وجود ندارد.</p>
                @endif
            </section>
        </div>
    @elseif ($canViewActivity)
        <div class="db">
            <section class="db-card db-hero db-hero-light db-s4" aria-labelledby="db-day-title">
                <div class="db-hero-label" id="db-day-title">{!! $icon('tasks') !!} کارهای امروز شما</div>
                <div class="db-hero-value">{{ $fa($metrics['today']) }}<span class="db-hero-unit">پیگیری</span></div>
                <div class="db-hero-pair">
                    <a href="{{ route('crm.follow-ups.index', ['status' => 'today']) }}"><span>برنامه‌ریزی‌شده</span><b>{{ $fa($metrics['today']) }}</b></a>
                    <a class="@if ($metrics['overdue'] > 0) is-urgent @endif" href="{{ route('crm.follow-ups.index', ['status' => 'overdue']) }}"><span>معوق</span><b>{{ $fa($metrics['overdue']) }}</b></a>
                </div>
            </section>
            <section class="db-card db-s8" aria-labelledby="db-lead-title">
                <div class="db-head">
                    <h2 id="db-lead-title">{!! $icon('tasks') !!} پیگیری‌های امروز</h2>
                    <a href="{{ route('crm.follow-ups.index', ['status' => 'today']) }}">نمایش همه</a>
                </div>
                @include('crm.dashboard-records', ['items' => $followUpPreviews['today'], 'empty' => 'امروز پیگیری‌ای ندارید.'])
            </section>
        </div>
    @endif

    @if ($canViewActivity)
        <section class="db-card db-kpi db" aria-label="خلاصهٔ فعالیت‌ها">
            <div><a href="{{ route('crm.follow-ups.index', ['status' => 'overdue']) }}"><span class="db-kpi-icon db-kpi-icon--danger">{!! $icon('alert-triangle') !!}</span><span class="db-kpi-col"><span>پیگیری معوق</span><b>{{ $fa($metrics['overdue']) }}</b></span></a></div>
            <div><a href="{{ route('crm.follow-ups.index', ['status' => 'scheduled']) }}"><span class="db-kpi-icon">{!! $icon('tasks') !!}</span><span class="db-kpi-col"><span>پیگیری برنامه‌ریزی‌شده</span><b>{{ $fa($metrics['plannedActions'] + $metrics['plannedCalls']) }}</b></span></a></div>
            <div><a href="{{ route('crm.follow-ups.index', ['status' => 'completed']) }}"><span class="db-kpi-icon">{!! $icon('check-circle') !!}</span><span class="db-kpi-col"><span>اقدام انجام‌شده</span><b>{{ $fa($metrics['completedActions']) }}</b></span></a></div>
            <div><a href="{{ route('crm.follow-ups.index', ['status' => 'scheduled', 'kind' => 'phone']) }}"><span class="db-kpi-icon">{!! $icon('phone') !!}</span><span class="db-kpi-col"><span>تماس برنامه‌ریزی‌شده</span><b>{{ $fa($metrics['plannedCalls']) }}</b></span></a></div>
            <div><a href="{{ route('crm.interactions.index', ['type' => 'phone']) }}"><span class="db-kpi-icon">{!! $icon('phone') !!}</span><span class="db-kpi-col"><span>تماس انجام‌شده</span><b>{{ $fa($metrics['completedCalls']) }}</b></span></a></div>
            <div><a href="{{ route('crm.interactions.index') }}"><span class="db-kpi-icon db-kpi-icon--info">{!! $icon('file-text') !!}</span><span class="db-kpi-col"><span>آخرین تعامل‌ها</span><b>{{ $fa($metrics['totalInteractions']) }}</b></span></a></div>
        </section>
    @endif

    @if ($biSummary !== null)
        <section class="db-card db-kpi db-kpi--3" aria-label="وضعیت مشتریان">
            <div><a href="{{ route('crm.customers.index') }}"><span class="db-kpi-icon">{!! $icon('customers') !!}</span><span class="db-kpi-col"><span>مشتریان فعال (۹۰ روز)</span><b>{{ $fa($biSummary['customers']['active_last_90_days']) }}</b></span></a></div>
            <div><a href="{{ route('crm.bi.reports.rfm') }}"><span class="db-kpi-icon db-kpi-icon--warning">{!! $icon('customers') !!}</span><span class="db-kpi-col"><span>مشتریان غیرفعال</span><b>{{ $fa($biSummary['customers']['inactive']) }}</b></span></a></div>
            <div><a href="{{ route('crm.bi.reports.customers') }}"><span class="db-kpi-icon db-kpi-icon--info">{!! $icon('trending-up') !!}</span><span class="db-kpi-col"><span>مشتریان در دسترس</span><b>{{ $fa($biSummary['customers']['visible']) }}</b></span></a></div>
        </section>
    @endif

    @if ($biSummary !== null && $hasSales)
        <div class="db">
            <section class="db-card db-s4" aria-labelledby="db-groups-title">
                <div class="db-head">
                    <h2 id="db-groups-title">{!! $icon('pie-chart') !!} سهم گروه‌های کالا</h2>
                    <a href="{{ route('crm.bi.reports.sales') }}">گزارش</a>
                </div>
                <div class="db-donut" id="db-groups"></div>
            </section>

            <section class="db-card db-s4" aria-labelledby="db-regions-title">
                <div class="db-head">
                    <h2 id="db-regions-title">{!! $icon('pie-chart') !!} فروش به تفکیک منطقه</h2>
                </div>
                <ul class="db-list">
                    @forelse (array_slice($biSummary['regions'], 0, 5) as $region)
                        <li>
                            <div class="row"><span>{{ $region['label'] }}</span><b>{{ $fa(number_format((float) $region['share_percent'], 1)) }}٪</b></div>
                            <div class="db-bar"><i style="width: {{ min(100, (float) $region['share_percent']) }}%"></i></div>
                        </li>
                    @empty
                        <li class="db-empty">داده‌ای برای نمایش وجود ندارد.</li>
                    @endforelse
                </ul>
            </section>

            <section class="db-card db-s4" aria-labelledby="db-top-title">
                <div class="db-head">
                    <h2 id="db-top-title">{!! $icon('customers') !!} برترین مشتریان</h2>
                    <a href="{{ route('crm.bi.reports.customers') }}">گزارش مشتریان</a>
                </div>
                @php $topMax = (float) ($topCustomers[0]['net_sales'] ?? 1) ?: 1; @endphp
                <ul class="db-list">
                    @forelse ($topCustomers as $customer)
                        <li>
                            <div class="row">
                                <span><a href="{{ route('crm.customers.show', $customer['id']) }}">{{ $customer['display_name'] }}</a>
                                    @if ($customer['is_returning'])<span class="db-pill">بازگشتی</span>@endif</span>
                                <b><bdi>{{ $money($customer['net_sales']) }}</bdi></b>
                            </div>
                            <div class="db-bar"><i style="width: {{ round($customer['net_sales'] / $topMax * 100) }}%"></i></div>
                        </li>
                    @empty
                        <li class="db-empty">در این دوره فروشی ثبت نشده است.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    @endif

    @if ($canViewActivity)
        <div class="db">
            <section class="db-card {{ $biSummary === null ? 'db-s6' : 'db-s4' }}" aria-labelledby="db-overdue-title">
                <div class="db-head">
                    <h2 id="db-overdue-title">{!! $icon('alert-triangle') !!} پیگیری‌های معوق</h2>
                    <a href="{{ route('crm.follow-ups.index', ['status' => 'overdue']) }}">نمایش همه</a>
                </div>
                @include('crm.dashboard-records', ['items' => $followUpPreviews['overdue'], 'empty' => 'پیگیری معوقی ندارید.'])
            </section>

            @if ($biSummary !== null)
            <section class="db-card db-s4" aria-labelledby="db-today-title">
                <div class="db-head">
                    <h2 id="db-today-title">{!! $icon('check-circle') !!} پیگیری‌های امروز</h2>
                    <a href="{{ route('crm.follow-ups.index', ['status' => 'today']) }}">نمایش همه</a>
                </div>
                @include('crm.dashboard-records', ['items' => $followUpPreviews['today'], 'empty' => 'امروز پیگیری‌ای ندارید.'])
            </section>
            @endif

            <section class="db-card {{ $biSummary === null ? 'db-s6' : 'db-s4' }}" aria-labelledby="db-recent-title">
                <div class="db-head">
                    <h2 id="db-recent-title">{!! $icon('phone') !!} آخرین تعامل‌ها</h2>
                    <a href="{{ route('crm.interactions.index') }}">نمایش همه</a>
                </div>
                <div class="db-records">
                    @forelse ($recentInteractions as $interaction)
                        <a class="db-record" href="{{ route('crm.customers.show', $interaction->customer) }}">
                            <span class="db-record-icon">{!! $icon($interaction->type === 'in_person' ? 'customers' : ($interaction->type === 'phone' ? 'phone' : 'megaphone')) !!}</span>
                            <span class="db-record-body">
                                <b>{{ $interaction->subject }}</b>
                                <span>{{ $interaction->customer->display_name }} · {{ $labels::TYPES[$interaction->type] ?? $interaction->type }}</span>
                            </span>
                            <span class="db-record-meta">{!! $icon('calendar', 'crm-icon-sm') !!}{{ \App\Crm\Activity\ActivityTime::format($interaction->occurred_at) }}</span>
                        </a>
                    @empty
                        <p class="db-empty">تعامل ثبت‌شده‌ای وجود ندارد.</p>
                    @endforelse
                </div>
            </section>
        </div>
    @endif

    @if ($openAlerts->isNotEmpty())
        <section class="db-card db" aria-labelledby="db-alerts-title">
            <div class="db-head">
                <h2 id="db-alerts-title">{!! $icon('alert-triangle') !!} هشدارهای باز</h2>
                <a href="{{ route('crm.bi.alerts.index') }}">نمایش همه ({{ $fa($biSummary['alerts']['open']) }})</a>
            </div>
            <div class="db-records">
                @foreach ($openAlerts as $alert)
                    @php $severity = ['critical' => 'danger', 'important' => 'warning', 'info' => 'info'][$alert->severity] ?? 'info'; @endphp
                    <a class="db-record" href="{{ route('crm.customers.show', $alert->customer) }}">
                        <span class="db-record-icon db-record-icon--{{ $severity }}">{!! $icon($severity === 'info' ? 'notifications' : 'alert-triangle') !!}</span>
                        <span class="db-record-body">
                            <b>{{ $alert->title }}</b>
                            <span>{{ $alert->customer->display_name }}</span>
                        </span>
                        <span class="db-record-meta"><span class="db-pill db-pill--{{ $severity }}">{!! $icon($severity === 'info' ? 'notifications' : 'alert-triangle', 'crm-icon-sm') !!}{{ \App\Crm\Reporting\DashboardData::severityLabel($alert->severity) }}</span>{{ \App\Crm\Activity\ActivityTime::formatDate($alert->generated_at) }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @elseif (! $canViewActivity && $biSummary === null)
        <section class="db-card db" aria-labelledby="db-customers-title">
            <h2 id="db-customers-title">مشتریان</h2>
            <p class="db-empty">برای دیدن مشتریان در دسترس خود به فهرست مشتریان بروید.</p>
            <a class="crm-btn crm-btn-soft" href="{{ route('crm.customers.index') }}">نمایش مشتریان</a>
        </section>
    @endif

    @if ($biSummary !== null)
        <script>
            (function () {
                const groups = JSON.parse({{ \Illuminate\Support\Js::from(array_map(fn ($g) => ['label' => $g['label'], 'share' => (float) $g['share_percent']], array_slice($biSummary['product_groups'], 0, 6))) }});
                const trend = @if ($trend !== null && $hasSales) JSON.parse({{ \Illuminate\Support\Js::from(array_map(fn ($m) => ['label' => $m['label'], 'current' => (float) $m['current_net_sales'], 'previous' => (float) $m['previous_net_sales']], $trend['months'])) }}) @else null @endif;
                const ns = 'http://www.w3.org/2000/svg';
                const money = new Intl.NumberFormat('fa-IR', { notation: 'compact', maximumFractionDigits: 1 });
                const pct = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 1 });
                const root = getComputedStyle(document.documentElement);
                const palette = ['--brand', '--info', '--warning', '--brand-dark', '--muted-2', '--success'].map((v) => root.getPropertyValue(v).trim());
                const make = (tag, attrs, text) => {
                    const node = document.createElementNS(ns, tag);
                    for (const key in attrs) { node.setAttribute(key, attrs[key]); }
                    if (text !== undefined) { node.textContent = text; }
                    return node;
                };
                const css = (name) => root.getPropertyValue(name).trim();

                function buildTrend() {
                    const box = document.getElementById('db-trend');
                    if (!box || !trend) { return; }
                    const W = Math.max(box.clientWidth, 420), H = 240;
                    const pad = { top: 14, end: 12, bottom: 30, start: 56 };
                    const plotW = W - pad.start - pad.end, plotH = H - pad.top - pad.bottom;
                    const nice = (v) => { if (v <= 0) { return 1; } const p = Math.pow(10, Math.floor(Math.log10(v))); const n = v / p; return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 2.5 ? 2.5 : n <= 5 ? 5 : 10) * p; };
                    const max = nice(Math.max(...trend.map((m) => Math.max(m.current, m.previous))));
                    const y = (v) => pad.top + plotH - (v / max) * plotH;
                    const svg = make('svg', { viewBox: `0 0 ${W} ${H}`, width: W, height: H, role: 'img', 'aria-label': 'روند ماهانهٔ فروش سال جاری در مقایسه با سال قبل' });
                    const rtl = getComputedStyle(box).direction === 'rtl';
                    const x = (i) => rtl ? W - pad.end - (i + 0.5) * (plotW / 12) : pad.start + (i + 0.5) * (plotW / 12);

                    for (let t = 0; t <= 4; t++) {
                        const value = (max / 4) * t;
                        svg.append(make('line', { x1: pad.start, x2: W - pad.end, y1: y(value), y2: y(value), class: 'is-grid' }));
                        svg.append(make('text', { x: W - pad.end, y: y(value) - 5, 'text-anchor': 'end' }, money.format(value)));
                    }

                    const group = plotW / 12, barW = Math.min(group * 0.46, 34);
                    const tip = document.createElement('div');
                    tip.className = 'db-tooltip';
                    const show = (m, left) => {
                        tip.replaceChildren(Object.assign(document.createElement('b'), {textContent: m.label}), document.createElement('i'), document.createTextNode(money.format(m.current)), document.createElement('br'), Object.assign(document.createElement('i'), {className: 'is-line'}), document.createTextNode(money.format(m.previous)));
                        tip.classList.add('is-on');
                        tip.style.insetInlineStart = `${Math.max(0, Math.min(W - 160, left - 75))}px`;
                        tip.style.top = `${Math.min(y(Math.max(m.current, m.previous)), plotH - 60) + pad.top}px`;
                    };
                    const hide = () => tip.classList.remove('is-on');

                    const line = trend.map((m, i) => `${x(i)},${y(m.previous)}`).join(' ');
                    trend.forEach((m, i) => {
                        const cx = x(i);
                        const hit = make('rect', { x: cx - group / 2, y: pad.top, width: group, height: plotH, class: 'is-hit', tabindex: 0, 'aria-label': `${m.label}: ${money.format(m.current)} در سال جاری و ${money.format(m.previous)} در سال قبل` });
                        hit.addEventListener('pointerenter', () => show(m, cx));
                        hit.addEventListener('pointerleave', hide);
                        hit.addEventListener('focus', () => show(m, cx));
                        hit.addEventListener('blur', hide);
                        svg.append(hit, make('rect', { x: cx - group / 2 + 2, y: pad.top, width: group - 4, height: plotH, rx: 6, class: 'is-hint' }));
                    });
                    svg.append(make('line', { x1: pad.start, x2: W - pad.end, y1: pad.top + plotH, y2: pad.top + plotH, stroke: css('--border-strong') }));
                    svg.append(make('polyline', { points: line, class: 'is-line' }));
                    trend.forEach((m, i) => {
                        const cx = x(i);
                        const h = pad.top + plotH - y(m.current);
                        svg.append(make('rect', { x: cx - barW / 2, y: y(m.current), width: barW, height: Math.max(h, 0), rx: 5, class: m.current > 0 ? 'is-bar' : 'is-bar is-empty' }));
                        if (m.previous > 0) { svg.append(make('circle', { cx, cy: y(m.previous), r: 3.5, class: 'is-dot' })); }
                        svg.append(make('text', { x: cx, y: H - 8, 'text-anchor': 'middle' }, m.label));
                    });
                    box.replaceChildren(tip, svg);
                }

                function buildDonut() {
                    const box = document.getElementById('db-groups');
                    if (!box) { return; }
                    const total = groups.reduce((sum, g) => sum + g.share, 0) || 1;
                    const size = 168, r = 66, c = 2 * Math.PI * r;
                    const svg = make('svg', { viewBox: `0 0 ${size} ${size}`, width: size, height: size, role: 'img', 'aria-label': 'سهم گروه‌های کالا از فروش: ' + groups.map((g) => `${g.label} ${pct.format(g.share)} درصد`).join('، ') });
                    svg.append(make('circle', { cx: size / 2, cy: size / 2, r, class: 'track' }));
                    const centerLabel = make('text', { x: size / 2, y: size / 2 - 8, 'text-anchor': 'middle', class: 'center-label' });
                    const centerValue = make('text', { x: size / 2, y: size / 2 + 16, 'text-anchor': 'middle', class: 'center-value' });
                    const list = document.createElement('ul');
                    list.className = 'db-list';
                    let offset = 0;
                    groups.forEach((g, i) => {
                        const length = (g.share / total) * c;
                        const seg = make('circle', { cx: size / 2, cy: size / 2, r, class: 'seg', stroke: palette[i % palette.length], 'stroke-dasharray': `${Math.max(length - 3, 0)} ${c}`, 'stroke-dashoffset': -offset, transform: `rotate(-90 ${size / 2} ${size / 2})`, tabindex: 0, role: 'img', 'aria-label': `${g.label}: ${pct.format(g.share)} درصد` });
                        const activate = () => { box.classList.add('has-focus'); centerLabel.textContent = g.label; centerValue.textContent = `${pct.format(g.share)}٪`; };
                        const rest = () => { box.classList.remove('has-focus'); centerLabel.textContent = groups[0].label; centerValue.textContent = `${pct.format(groups[0].share)}٪`; };
                        seg.addEventListener('pointerenter', activate); seg.addEventListener('pointerleave', rest);
                        seg.addEventListener('focus', activate); seg.addEventListener('blur', rest);
                        svg.append(seg);
                        offset += length;
                        const li = document.createElement('li');
                        const swatch = document.createElement('i'); swatch.className = 'db-swatch'; swatch.style.background = palette[i % palette.length];
                        const name = document.createElement('span'); name.append(swatch, document.createTextNode(g.label));
                        const value = document.createElement('b'); value.textContent = pct.format(g.share) + '\u066a';
                        const row = document.createElement('div'); row.className = 'row'; row.append(name, value);
                        li.append(row);
                        list.append(li);
                    });
                    svg.append(centerLabel, centerValue);
                    if (groups.length) { centerLabel.textContent = groups[0].label; centerValue.textContent = `${pct.format(groups[0].share)}٪`; }
                    box.replaceChildren(svg, list);
                }

                buildTrend();
                buildDonut();
                let frame = null;
                window.addEventListener('resize', () => { cancelAnimationFrame(frame); frame = requestAnimationFrame(buildTrend); });
            })();
        </script>
    @endif
@endsection
