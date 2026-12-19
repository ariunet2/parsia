@extends('crm.layout')

@use('App\Crm\Activity\ActivityTime')

@section('title', $report->name)
@section('subtitle', 'تصویر ثابت گزارش در زمان ذخیره‌سازی؛ با گذر زمان تغییر نمی‌کند')

@section('content')
    @php
        $d = fn ($n) => ActivityTime::toPersianDigits($n);
        $rows = $snapshot['experts'] ?? [];
        $totals = $snapshot['totals'] ?? ['experts' => 0, 'call_count' => 0, 'overdue_count' => 0];
        $maxCalls = max(1, (int) collect($rows)->max('call_count'));
    @endphp

    @if (session('status'))
        <p class="notice" role="status">{{ session('status') }}</p>
    @endif

    <div class="crm-card crm-no-print">
        <div class="crm-card-body crm-sr-banner">
            <div class="crm-sr-meta">
                <span class="crm-badge crm-badge-info">تصویر ثابت</span>
                <span>ثبت‌شده در <x-jalali-date :value="$report->snapshot_at" /></span>
                <span aria-hidden="true">•</span>
                <span>توسط {{ $snapshot['generated_by'] ?? $report->user?->name }}</span>
                @if (! empty($snapshot['filter_user']))
                    <span aria-hidden="true">•</span>
                    <span>کارشناس: {{ $snapshot['filter_user'] }}</span>
                @endif
            </div>
            <div class="crm-actions">
                @unless ($viaLink)
                    <a class="crm-btn crm-btn-sm" href="{{ route('crm.saved-reports.export', $report) }}">دانلود CSV</a>
                @endunless
                <button type="button" class="crm-btn crm-btn-sm" onclick="window.print()">چاپ / PDF</button>
                @if ($isOwner)
                    <a class="crm-btn crm-btn-sm crm-btn-soft" href="{{ route('crm.bi.index', array_filter(['filters' => $report->filters ?: null])) }}">مشاهده‌ی زنده</a>
                @endif
                <a class="crm-btn crm-btn-sm crm-btn-ghost" href="{{ route('crm.bi.index') }}">بازگشت</a>
            </div>
        </div>
    </div>

    <h1 class="crm-sr-print-title">{{ $report->name }}</h1>

    <div class="crm-stats crm-perf-stats">
        <div class="crm-stat"><div class="crm-stat-top"><span class="crm-stat-label">کارشناسان</span></div><div class="crm-stat-value">{{ $d($totals['experts']) }}</div></div>
        <div class="crm-stat"><div class="crm-stat-top"><span class="crm-stat-label">مجموع تماس‌ها</span></div><div class="crm-stat-value">{{ $d($totals['call_count']) }}</div></div>
        <div class="crm-stat crm-perf-stat-danger"><div class="crm-stat-top"><span class="crm-stat-label">پیگیری معوق</span></div><div class="crm-stat-value">{{ $d($totals['overdue_count']) }}</div></div>
    </div>

    <div class="crm-perf-layout {{ $isOwner ? '' : 'crm-sr-single' }}">
        <div class="crm-card">
            <div class="crm-card-head"><h2 class="crm-card-title">{{ $report->name }}</h2></div>
            @if (empty($rows))
                <div class="crm-empty"><strong>داده‌ای در این گزارش ثبت نشده است.</strong></div>
            @else
                <div class="crm-table-wrap">
                    <table class="crm-table crm-perf-table">
                        <thead>
                            <tr><th>#</th><th>کارشناس</th><th>تماس ثبت‌شده</th><th>هدف تماس</th><th>پیگیری معوق</th><th>هدف معوق</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $i => $row)
                                @php
                                    $pct = ! empty($row['call_target']) ? min(100, (int) round($row['call_count'] / $row['call_target'] * 100)) : (int) round($row['call_count'] / $maxCalls * 100);
                                    $bad = $row['overdue_target'] !== null ? $row['overdue_count'] > $row['overdue_target'] : $row['overdue_count'] > 0;
                                @endphp
                                <tr>
                                    <td class="crm-muted-cell">{{ $d($i + 1) }}</td>
                                    <td><div class="crm-perf-user"><span class="crm-avatar" aria-hidden="true">{{ mb_substr($row['name'], 0, 1) }}</span><strong>{{ $row['name'] }}</strong></div></td>
                                    <td class="crm-perf-calls"><div class="crm-perf-num">{{ $d($row['call_count']) }}</div><div class="crm-progress"><div class="crm-progress-fill" style="width: {{ $pct }}%"></div></div></td>
                                    <td class="crm-muted-cell">{{ $row['call_target'] !== null ? $d($row['call_target']) : '—' }}</td>
                                    <td><span class="crm-badge {{ $bad ? 'crm-badge-danger' : 'crm-badge-success' }}">{{ $d($row['overdue_count']) }}</span></td>
                                    <td class="crm-muted-cell">{{ $row['overdue_target'] !== null ? $d($row['overdue_target']) : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($isOwner)
            <aside class="crm-perf-side crm-no-print">
                <div class="crm-card">
                    <div class="crm-card-head"><h2 class="crm-card-title">ارسال برای همکاران</h2></div>
                    <form class="crm-card-body crm-perf-save" method="post" action="{{ route('crm.saved-reports.share', $report) }}">
                        @csrf
                        @forelse ($recipients as $person)
                            <label class="crm-sr-check">
                                <input type="checkbox" name="user_ids[]" value="{{ $person->id }}" @checked(in_array($person->id, $sharedIds, true))>
                                <span>{{ $person->name }}</span>
                            </label>
                        @empty
                            <span class="crm-page-sub">همکاری برای اشتراک‌گذاری یافت نشد.</span>
                        @endforelse
                        @if ($recipients->isNotEmpty())
                            <button type="submit" class="crm-btn crm-btn-primary">ذخیره‌ی اشتراک</button>
                        @endif
                    </form>
                </div>

                <div class="crm-card">
                    <div class="crm-card-head"><h2 class="crm-card-title">پیوند اشتراک</h2></div>
                    <div class="crm-card-body crm-perf-save">
                        @if ($report->share_token)
                            <input class="crm-input" type="text" readonly value="{{ route('crm.saved-reports.shared', $report->share_token) }}" onclick="this.select()" dir="ltr">
                            <span class="crm-page-sub">فقط کاربران واردشده‌ی CRM با دسترسی گزارش می‌توانند باز کنند.</span>
                            <form method="post" action="{{ route('crm.saved-reports.link.revoke', $report) }}">
                                @csrf
                                @method('delete')
                                <button type="submit" class="crm-btn crm-btn-sm crm-btn-danger">لغو پیوند</button>
                            </form>
                        @else
                            <form method="post" action="{{ route('crm.saved-reports.link.create', $report) }}">
                                @csrf
                                <button type="submit" class="crm-btn crm-btn-soft">ساخت پیوند</button>
                            </form>
                        @endif
                    </div>
                </div>
            </aside>
        @endif
    </div>
@endsection
