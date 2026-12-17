@extends('crm.layout')

@use('App\Crm\Reporting\BiFormat')

@section('title', 'RFM و تحلیل فصلی')

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <a href="{{ route('crm.bi.overview') }}">تحلیل BI</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <span aria-current="page">RFM و تحلیل فصلی</span>
@endsection

@section('subtitle', 'بخش‌بندی رفتاری مشتریان و الگوی فصلی خرید')

@section('content')
    <x-bi-filter />

    <div class="crm-stats">
        @foreach ($segments as $segmentKey => $segment)
            <div class="crm-stat">
                <div class="crm-stat-top">
                    <span class="crm-stat-label">{{ $segment['label'] }}</span>
                    <span class="crm-stat-icon"><svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#target"></use></svg></span>
                </div>
                <div class="crm-stat-value">{{ BiFormat::number($counts[$segmentKey] ?? 0) }}</div>
                <div class="crm-stat-meta">{{ $segment['action'] }}</div>
            </div>
        @endforeach
    </div>

    <div class="crm-card">
        <div class="crm-card-head"><h2 class="crm-card-title">مشتریان بخش‌بندی‌شده</h2></div>
        <div class="crm-table-wrap">
            <table class="crm-table">
                <thead><tr><th>مشتری</th><th>RFM</th><th>بخش</th><th>مبلغ کل</th><th>تعداد خرید</th><th>روز از آخرین خرید</th><th>اقدام پیشنهادی</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td><a href="{{ route('crm.customers.show', $row['key']) }}">{{ $row['label'] }}</a></td>
                            <td dir="ltr">{{ \App\Crm\Activity\ActivityTime::toPersianDigits($row['rfm']) }}</td>
                            <td><span class="crm-badge">{{ $row['segment_label'] }}</span></td>
                            <td><x-money :value="$row['monetary']" /> تومان</td>
                            <td>{{ BiFormat::number($row['frequency']) }}</td>
                            <td>{{ $row['recency_days'] !== null ? BiFormat::number($row['recency_days']) : '—' }}</td>
                            <td>{{ $row['suggested_action'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="crm-empty">داده‌ای نیست</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="crm-card">
        <div class="crm-card-head"><h2 class="crm-card-title">الگوی فصلی مشتریان</h2></div>
        <div class="crm-table-wrap">
            <table class="crm-table">
                <thead><tr><th>مشتری</th><th>فروش کل</th><th>میانگین فاصلهٔ خرید</th><th>ماه اوج</th><th>سهم اوج</th><th>فصلی؟</th></tr></thead>
                <tbody>
                    @forelse ($seasonalRows as $row)
                        <tr>
                            <td><a href="{{ route('crm.customers.show', $row['key']) }}">{{ $row['label'] }}</a></td>
                            <td><x-money :value="$row['net_sales']" /> تومان</td>
                            <td>{{ $row['interval_days'] !== null ? BiFormat::number($row['interval_days'], 1) : '—' }}</td>
                            <td>{{ $row['peak_month_label'] }}</td>
                            <td>{{ BiFormat::percent($row['peak_share'] * 100) }}</td>
                            <td>@if ($row['is_seasonal'])<span class="crm-badge crm-badge-warning">فصلی</span>@else<span class="crm-badge">عادی</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="crm-empty">داده‌ای نیست</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="crm-card">
        <div class="crm-card-head"><h2 class="crm-card-title">مناسبت‌های فصلی تعریف‌شده</h2></div>
        <div class="crm-card-body">
            <div class="crm-info-grid">
                @foreach ($occasions as $occasion)
                    <div class="crm-info-item">
                        <span class="crm-info-label">{{ $occasion['name'] }}</span>
                        <span class="crm-info-value">{{ implode('، ', array_map(fn (int $m): string => \App\Crm\Activity\ActivityTime::toPersianDigits((string) $m), $occasion['months'])) }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endsection
