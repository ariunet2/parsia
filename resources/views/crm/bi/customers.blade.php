@extends('crm.layout')

@use('App\Crm\Reporting\BiFormat')

@section('title', 'تحلیل مشتریان')

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <a href="{{ route('crm.bi.overview') }}">تحلیل BI</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <span aria-current="page">تحلیل مشتریان</span>
@endsection

@section('subtitle', 'مشتریان برتر، روند تغییر خرید و مشتریان بدون خرید در بازهٔ انتخابی')

@section('content')
    <x-bi-filter />

    <div class="crm-card">
        <div class="crm-card-head"><h2 class="crm-card-title">مشتریان برتر بر اساس فروش</h2></div>
        <div class="crm-table-wrap">
            <table class="crm-table">
                <thead><tr><th>مشتری</th><th>فروش خالص</th><th>تعداد فاکتور</th><th>میانگین فاکتور</th><th>آخرین خرید</th></tr></thead>
                <tbody>
                    @forelse ($top as $row)
                        <tr>
                            <td><a href="{{ route('crm.customers.show', $row['key']) }}">{{ $row['label'] }}</a></td>
                            <td><x-money :value="$row['net_sales']" /> تومان</td>
                            <td>{{ BiFormat::number($row['invoice_count']) }}</td>
                            <td>{{ isset($row['average_order_value']) ? \App\Crm\Activity\ActivityTime::toPersianDigits(number_format($row['average_order_value'])) : '—' }}</td>
                            <td><x-jalali-date :value="$row['last_purchase_at']" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="crm-empty">داده‌ای نیست</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="crm-grid-2">
        <div class="crm-card">
            <div class="crm-card-head"><h2 class="crm-card-title">رشد خرید (در حال افزایش)</h2></div>
            <div class="crm-table-wrap">
                <table class="crm-table">
                    <thead><tr><th>مشتری</th><th>فروش خالص</th><th>تغییر</th></tr></thead>
                    <tbody>
                        @forelse ($increasing as $row)
                            <tr>
                                <td><a href="{{ route('crm.customers.show', $row['key']) }}">{{ $row['label'] }}</a></td>
                                <td><x-money :value="$row['net_sales']" /> تومان</td>
                                <td><span class="crm-badge crm-badge-success">{{ BiFormat::delta($row['change']) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="3"><div class="crm-empty">داده‌ای نیست</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="crm-card">
            <div class="crm-card-head"><h2 class="crm-card-title">افت خرید (در حال کاهش)</h2></div>
            <div class="crm-table-wrap">
                <table class="crm-table">
                    <thead><tr><th>مشتری</th><th>فروش خالص</th><th>تغییر</th></tr></thead>
                    <tbody>
                        @forelse ($decreasing as $row)
                            <tr>
                                <td><a href="{{ route('crm.customers.show', $row['key']) }}">{{ $row['label'] }}</a></td>
                                <td><x-money :value="$row['net_sales']" /> تومان</td>
                                <td><span class="crm-badge crm-badge-danger">{{ BiFormat::delta($row['change']) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="3"><div class="crm-empty">داده‌ای نیست</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="crm-card">
        <div class="crm-card-head"><h2 class="crm-card-title">مشتریان بدون خرید در این بازه</h2></div>
        <div class="crm-table-wrap">
            <table class="crm-table">
                <thead><tr><th>مشتری</th><th>روزهای بی‌خرید</th><th>فروش دورهٔ قبل</th></tr></thead>
                <tbody>
                    @forelse ($noPurchase as $row)
                        <tr>
                            <td><a href="{{ route('crm.customers.show', $row['key']) }}">{{ $row['label'] }}</a></td>
                            <td>{{ isset($row['days_since_last_purchase']) ? BiFormat::number($row['days_since_last_purchase']) : '—' }}</td>
                            <td><x-money :value="$row['previous_net_sales']" /> تومان</td>
                        </tr>
                    @empty
                        <tr><td colspan="3"><div class="crm-empty">داده‌ای نیست</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="crm-card">
        <div class="crm-card-head"><h2 class="crm-card-title">تحلیل پارتو مشتریان</h2></div>
        <div class="crm-table-wrap">
            <table class="crm-table">
                <thead><tr><th>رتبه</th><th>مشتری</th><th>فروش خالص</th><th>سهم تجمعی</th><th>هستهٔ ۸۰٪</th></tr></thead>
                <tbody>
                    @forelse ($pareto as $row)
                        <tr>
                            <td>{{ BiFormat::number($row['rank']) }}</td>
                            <td><a href="{{ route('crm.customers.show', $row['key']) }}">{{ $row['label'] }}</a></td>
                            <td><x-money :value="$row['net_sales']" /> تومان</td>
                            <td>{{ BiFormat::percent($row['cumulative_share_percent'] ?? null) }}</td>
                            <td>@if ($row['in_first_80_percent'])<span class="crm-badge crm-badge-success">بله</span>@else<span class="crm-badge">خیر</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="crm-empty">داده‌ای نیست</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
