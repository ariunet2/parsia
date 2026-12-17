@extends('crm.layout')

@use('App\Crm\Reporting\BiFormat')

@section('title', 'نمای کلی تحلیل')

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <a href="{{ route('crm.bi.overview') }}">تحلیل BI</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <span aria-current="page">نمای کلی</span>
@endsection

@section('subtitle', 'تصویر یکپارچهٔ فروش، مشتریان و هشدارها در بازهٔ انتخابی')

@section('content')
    <x-bi-filter />

    @php($totals = $dashboard['totals'])
    @php($changes = $dashboard['changes'])
    <div class="crm-stats">
        @foreach (['net_sales', 'invoice_amount', 'invoice_count', 'gross_profit'] as $metric)
            @continue(! isset($totals[$metric]))
            <div class="crm-stat">
                <div class="crm-stat-top">
                    <span class="crm-stat-label">{{ BiFormat::metric($metric) }}</span>
                    <span class="crm-stat-icon"><svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#{{ str_starts_with((string) ($changes[$metric]['amount'] ?? 0), '-') ? 'trending-down' : 'trending-up' }}"></use></svg></span>
                </div>
                <div class="crm-stat-value">{{ BiFormat::metricValue($metric, $totals[$metric]) }}</div>
                @if (isset($changes[$metric]))
                    <div class="crm-stat-meta">
                        <span class="crm-badge {{ ($changes[$metric]['percent'] ?? ($changes[$metric]['amount'] ?? 0)) >= 0 ? 'crm-badge-success' : 'crm-badge-danger' }}">{{ BiFormat::delta($changes[$metric]) }}</span>
                        نسبت به دورهٔ قبل
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <div class="crm-card">
        <div class="crm-card-head">
            <h2 class="crm-card-title">روند ماهانهٔ فروش</h2>
            <span class="crm-page-sub">سال {{ \App\Crm\Activity\ActivityTime::toPersianDigits($dashboard['monthly_trend']['current_year']) }} در برابر {{ \App\Crm\Activity\ActivityTime::toPersianDigits($dashboard['monthly_trend']['previous_year']) }}</span>
        </div>
        <div class="crm-card-body">
            <div class="crm-chart-bars">
                @php($maxTrend = max(array_merge([1], array_column($dashboard['monthly_trend']['months'], 'current_net_sales'), array_column($dashboard['monthly_trend']['months'], 'previous_net_sales'))))
                @foreach ($dashboard['monthly_trend']['months'] as $month)
                    <div class="crm-bar-col">
                        <div class="crm-bar-track">
                            <div class="crm-bar-fill" style="height: {{ max(3, round($month['current_net_sales'] / $maxTrend * 100)) }}%"></div>
                        </div>
                        <div class="crm-bar-track" style="opacity:.35">
                            <div class="crm-bar-fill" style="height: {{ max(3, round($month['previous_net_sales'] / $maxTrend * 100)) }}%"></div>
                        </div>
                        <span class="crm-bar-label">{{ $month['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="crm-stats">
        @foreach ($dashboard['customers'] as $label => $value)
            <div class="crm-stat">
                <span class="crm-stat-label">{{ [
                    'visible' => 'مشتریان قابل‌مشاهده', 'active_last_90_days' => 'فعال در ۹۰ روز اخیر',
                    'inactive' => 'غیرفعال', 'returning' => 'بازگشتی',
                ][$label] ?? $label }}</span>
                <div class="crm-stat-value">{{ BiFormat::number($value) }}</div>
            </div>
        @endforeach
    </div>

    <div class="crm-grid-2">
        <div class="crm-card">
            <div class="crm-card-head"><h2 class="crm-card-title">سهم گروه‌های کالایی</h2></div>
            <div class="crm-table-wrap">
                <table class="crm-table">
                    <thead><tr><th>گروه</th><th>فروش خالص</th><th>سهم</th><th>دورهٔ قبل</th></tr></thead>
                    <tbody>
                        @forelse ($dashboard['product_groups'] as $row)
                            <tr>
                                <td>{{ $row['label'] }}</td>
                                <td><x-money :value="$row['net_sales']" /> تومان</td>
                                <td>{{ BiFormat::percent($row['share_percent'] ?? null) }}</td>
                                <td><x-money :value="$row['previous_net_sales'] ?? 0" /> تومان</td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><div class="crm-empty">داده‌ای برای نمایش نیست</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="crm-card">
            <div class="crm-card-head"><h2 class="crm-card-title">فروش به تفکیک منطقه</h2></div>
            <div class="crm-table-wrap">
                <table class="crm-table">
                    <thead><tr><th>منطقه</th><th>فروش خالص</th><th>سهم</th></tr></thead>
                    <tbody>
                        @forelse ($dashboard['regions'] as $row)
                            <tr>
                                <td>{{ $row['label'] }}</td>
                                <td><x-money :value="$row['net_sales']" /> تومان</td>
                                <td>{{ BiFormat::percent($row['share_percent'] ?? null) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3"><div class="crm-empty">داده‌ای برای نمایش نیست</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="crm-card">
        <div class="crm-card-head">
            <h2 class="crm-card-title">هشدارهای فروش</h2>
            <a class="crm-btn crm-btn-sm" href="{{ route('crm.bi.alerts') }}">
                مشاهدهٔ فهرست
                <svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg>
            </a>
        </div>
        <div class="crm-card-body">
            <div class="crm-info-grid">
                @foreach (['critical' => ['بحرانی', 'crm-badge-danger'], 'important' => ['مهم', 'crm-badge-warning'], 'info' => ['اطلاع‌رسانی', 'crm-badge-info'], 'open' => ['باز', 'crm-badge-success']] as $key => [$label, $badgeClass])
                    <div class="crm-info-item">
                        <span class="crm-info-label">{{ $label }}</span>
                        <span class="crm-badge {{ $badgeClass }}">{{ BiFormat::number($dashboard['alerts'][$key] ?? 0) }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endsection
