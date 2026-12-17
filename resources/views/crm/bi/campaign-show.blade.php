@extends('crm.layout')

@use('App\Crm\Activity\ActivityTime')
@use('App\Crm\Reporting\BiFormat')

@section('title', 'گزارش کمپین: '.$report['campaign']['title'])

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <a href="{{ route('crm.bi.campaigns') }}">کمپین فعال‌سازی</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <span aria-current="page">{{ $report['campaign']['title'] }}</span>
@endsection

@section('subtitle', 'نتیجهٔ تماس‌ها و میزان بازگشت مشتریان به خرید')

@section('actions')
    <a class="crm-btn" href="{{ route('crm.bi.campaigns') }}">
        <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#arrow-right"></use></svg>
        فهرست کمپین‌ها
    </a>
@endsection

@section('content')
    <div class="crm-stats">
        @foreach ([
            ['target_count', 'مشتری هدف'],
            ['completed_calls', 'تماس انجام‌شده'],
            ['repurchase_customers', 'بازگشت به خرید'],
        ] as [$key, $label])
            <div class="crm-stat">
                <span class="crm-stat-label">{{ $label }}</span>
                <div class="crm-stat-value">{{ BiFormat::number($report['summary'][$key]) }}</div>
            </div>
        @endforeach
        <div class="crm-stat">
            <span class="crm-stat-label">فروش بازگشتی</span>
            <div class="crm-stat-value"><x-money :value="$report['summary']['repurchase_net_sales']" /> تومان</div>
        </div>
    </div>

    <div class="crm-card">
        <div class="crm-card-head">
            <h2 class="crm-card-title">اطلاعات کمپین</h2>
        </div>
        <div class="crm-card-body">
            <div class="crm-info-grid">
                <div class="crm-info-item"><span class="crm-info-label">تاریخ تماس</span><span class="crm-info-value"><x-jalali-date :value="$report['campaign']['due_on']" /></span></div>
                <div class="crm-info-item"><span class="crm-info-label">پنجرهٔ سنجش</span><span class="crm-info-value">{{ BiFormat::number($report['campaign']['measure_days']) }} روز</span></div>
                <div class="crm-info-item"><span class="crm-info-label">ایجادکننده</span><span class="crm-info-value">{{ $report['campaign']['created_by'] ?? '—' }}</span></div>
                <div class="crm-info-item"><span class="crm-info-label">تاریخ ایجاد</span><span class="crm-info-value"><x-jalali-date :value="$report['campaign']['created_at']" /></span></div>
                @if ($report['campaign']['notes'])
                    <div class="crm-info-item" style="grid-column: 1/-1"><span class="crm-info-label">یادداشت</span><span class="crm-info-value">{{ $report['campaign']['notes'] }}</span></div>
                @endif
            </div>
        </div>
    </div>

    <div class="crm-card">
        <div class="crm-card-head"><h2 class="crm-card-title">مشتریان هدف</h2></div>
        <div class="crm-table-wrap">
            <table class="crm-table">
                <thead><tr><th>مشتری</th><th>کارشناس</th><th>وضعیت تماس</th><th>نتیجه</th><th>خرید مجدد</th><th>مبلغ بازگشتی</th></tr></thead>
                <tbody>
                    @forelse ($report['targets'] as $target)
                        <tr>
                            <td><a href="{{ route('crm.customers.show', $target['customer_id']) }}">{{ $target['customer_name'] ?? '—' }}</a></td>
                            <td>{{ $target['assigned_user'] ?? '—' }}</td>
                            <td><span class="crm-badge {{ $target['call_status'] === 'completed' ? 'crm-badge-success' : ($target['call_status'] === 'missing' ? 'crm-badge-danger' : 'crm-badge-info') }}">{{ ['completed' => 'تماس انجام شد', 'open' => 'در انتظار تماس', 'missing' => 'وظیفه یافت نشد'][$target['call_status']] ?? $target['call_status'] }}</span></td>
                            <td>{{ $target['call_result'] ?? '—' }}</td>
                            <td>{{ BiFormat::number($target['repurchase_invoice_count']) }}</td>
                            <td><x-money :value="$target['repurchase_net_sales']" /> تومان</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="crm-empty">داده‌ای نیست</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
