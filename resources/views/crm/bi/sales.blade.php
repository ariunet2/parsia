@extends('crm.layout')

@use('App\Crm\Reporting\BiFormat')

@section('title', 'گزارش فروش')

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <a href="{{ route('crm.bi.overview') }}">تحلیل BI</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <span aria-current="page">گزارش فروش</span>
@endsection

@section('subtitle', 'روند ماهانه و تفکیک فروش بر اساس کالا، کارشناس و منطقه')

@section('content')
    <x-bi-filter />

    @php($metrics = ['net_sales', 'invoice_count', 'discount_amount', 'return_amount', 'weight_kg'])
    <div class="crm-stats">
        @foreach ($metrics as $metric)
            @continue(! isset($summary['current'][$metric]))
            <div class="crm-stat">
                <div class="crm-stat-top">
                    <span class="crm-stat-label">{{ BiFormat::metric($metric) }}</span>
                    <span class="crm-stat-icon"><svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#trending-up"></use></svg></span>
                </div>
                <div class="crm-stat-value">{{ BiFormat::metricValue($metric, $summary['current'][$metric]) }}</div>
                @if (isset($summary['change'][$metric]))
                    <div class="crm-stat-meta">
                        <span class="crm-badge {{ ($summary['change'][$metric]['percent'] ?? ($summary['change'][$metric]['amount'] ?? 0)) >= 0 ? 'crm-badge-success' : 'crm-badge-danger' }}">{{ BiFormat::delta($summary['change'][$metric]) }}</span>
                        دورهٔ قبل: {{ BiFormat::metricValue($metric, $summary['previous'][$metric] ?? 0) }}
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <div class="crm-card">
        <div class="crm-card-head"><h2 class="crm-card-title">روند ماهانه</h2></div>
        <div class="crm-card-body">
            @php($maxSales = max(array_merge([1], array_column($series, 'net_sales'))))
            <div class="crm-chart-bars">
                @forelse ($series as $row)
                    <div class="crm-bar-col">
                        <div class="crm-bar-track">
                            <div class="crm-bar-fill" style="height: {{ max(3, round($row['net_sales'] / $maxSales * 100)) }}%"></div>
                        </div>
                        <span class="crm-bar-label">{{ $row['label'] }}</span>
                    </div>
                @empty
                    <div class="crm-empty">برای بازهٔ انتخابی فروشی ثبت نشده است</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="crm-grid-2">
        <div class="crm-card">
            <div class="crm-card-head"><h2 class="crm-card-title">پرفروش‌ترین کالاها</h2></div>
            <div class="crm-table-wrap">
                <table class="crm-table">
                    <thead><tr><th>کالا</th><th>فروش خالص</th><th>سهم</th></tr></thead>
                    <tbody>
                        @forelse ($products as $row)
                            <tr><td>{{ $row['label'] }}</td><td><x-money :value="$row['net_sales']" /> تومان</td><td>{{ BiFormat::percent($row['share_percent'] ?? null) }}</td></tr>
                        @empty
                            <tr><td colspan="3"><div class="crm-empty">داده‌ای نیست</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="crm-card">
            <div class="crm-card-head"><h2 class="crm-card-title">فروش به تفکیک کارشناس</h2></div>
            <div class="crm-table-wrap">
                <table class="crm-table">
                    <thead><tr><th>کارشناس</th><th>فروش خالص</th><th>سهم</th></tr></thead>
                    <tbody>
                        @forelse ($agents as $row)
                            <tr><td>{{ $row['label'] }}</td><td><x-money :value="$row['net_sales']" /> تومان</td><td>{{ BiFormat::percent($row['share_percent'] ?? null) }}</td></tr>
                        @empty
                            <tr><td colspan="3"><div class="crm-empty">داده‌ای نیست</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="crm-card">
        <div class="crm-card-head"><h2 class="crm-card-title">فروش به تفکیک منطقه</h2></div>
        <div class="crm-table-wrap">
            <table class="crm-table">
                <thead><tr><th>منطقه</th><th>فروش خالص</th><th>سهم</th></tr></thead>
                <tbody>
                    @forelse ($regions as $row)
                        <tr><td>{{ $row['label'] }}</td><td><x-money :value="$row['net_sales']" /> تومان</td><td>{{ BiFormat::percent($row['share_percent'] ?? null) }}</td></tr>
                    @empty
                        <tr><td colspan="3"><div class="crm-empty">داده‌ای نیست</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
