@extends('crm.layout')

@use('App\Crm\Reporting\BiFormat')

@section('title', 'خرید و سودآوری')

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <a href="{{ route('crm.bi.overview') }}">تحلیل BI</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <span aria-current="page">خرید و سودآوری</span>
@endsection

@section('subtitle', 'روند قیمت خرید، مقایسهٔ خرید و فروش و سودآوری کالاها')

@section('content')
    <x-bi-filter />

    @php($metrics = ['net_purchase', 'invoice_count', 'avg_unit_price', 'quantity'])
    <div class="crm-stats">
        @foreach ($metrics as $metric)
            @continue(! isset($summary['current'][$metric]))
            <div class="crm-stat">
                <div class="crm-stat-top">
                    <span class="crm-stat-label">{{ BiFormat::metric($metric) }}</span>
                    <span class="crm-stat-icon"><svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#package"></use></svg></span>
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
        <div class="crm-card-head"><h2 class="crm-card-title">روند میانگین قیمت خرید (ماهانه)</h2></div>
        <div class="crm-card-body">
            <div class="crm-table-wrap">
                <table class="crm-table">
                    <thead><tr><th>ماه</th><th>میانگین قیمت واحد</th><th>خرید خالص</th><th>مقدار</th></tr></thead>
                    <tbody>
                        @forelse ($trend as $row)
                            <tr>
                                <td>{{ $row['label'] }}</td>
                                <td><x-money :value="$row['avg_unit_price']" /> تومان</td>
                                <td><x-money :value="$row['net_purchase']" /> تومان</td>
                                <td>{{ BiFormat::number($row['quantity'], 1) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><div class="crm-empty">داده‌ای نیست</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="crm-grid-2">
        <div class="crm-card">
            <div class="crm-card-head"><h2 class="crm-card-title">مقایسهٔ خرید و فروش کالاها</h2></div>
            <div class="crm-table-wrap">
                <table class="crm-table">
                    <thead><tr><th>کالا</th><th>خرید خالص</th><th>فروش خالص</th><th>اختلاف</th></tr></thead>
                    <tbody>
                        @forelse ($versus as $row)
                            <tr>
                                <td>{{ $row['label'] }}</td>
                                <td><x-money :value="$row['net_purchase']" /></td>
                                <td><x-money :value="$row['net_sales']" /></td>
                                <td><span class="crm-badge {{ $row['sales_minus_purchase'] >= 0 ? 'crm-badge-success' : 'crm-badge-danger' }}"><x-money :value="$row['sales_minus_purchase']" /> تومان</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><div class="crm-empty">داده‌ای نیست</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="crm-card">
            <div class="crm-card-head"><h2 class="crm-card-title">سودآوری کالاها</h2></div>
            @if ($profit === null)
                <div class="crm-card-body"><div class="crm-empty">دسترسی نمایش سود برای نقش شما فعال نیست</div></div>
            @else
                <div class="crm-table-wrap">
                    <table class="crm-table">
                        <thead><tr><th>کالا</th><th>سود ناخالص</th><th>حاشیهٔ سود</th></tr></thead>
                        <tbody>
                            @forelse ($profit as $row)
                                <tr>
                                    <td>{{ $row['label'] }}</td>
                                    <td><x-money :value="$row['gross_profit'] ?? 0" /> تومان</td>
                                    <td>{{ BiFormat::percent($row['margin_percent'] ?? null) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3"><div class="crm-empty">داده‌ای نیست</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
