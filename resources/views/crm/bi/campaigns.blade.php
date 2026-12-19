@extends('crm.layout')

@use('App\Crm\Activity\ActivityTime')
@use('App\Crm\Reporting\BiFormat')

@section('title', 'کمپین فعال‌سازی مشتریان غیرفعال')

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <a href="{{ route('crm.bi.overview') }}">تحلیل BI</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <span aria-current="page">کمپین فعال‌سازی</span>
@endsection

@section('subtitle', 'ساخت کمپین گروهی تماس با مشتریان غیرفعال و اندازه‌گیری بازگشت به خرید')

@section('content')
    @php $d = fn ($n) => ActivityTime::toPersianDigits($n); @endphp

    <div class="crm-stats crm-perf-stats">
        <div class="crm-stat"><div class="crm-stat-top"><span class="crm-stat-label">کمپین‌ها</span></div><div class="crm-stat-value">{{ BiFormat::number($stats['total']) }}</div></div>
        <div class="crm-stat"><div class="crm-stat-top"><span class="crm-stat-label">در انتظار تماس (پیش‌رو)</span></div><div class="crm-stat-value">{{ BiFormat::number($stats['upcoming']) }}</div></div>
        <div class="crm-stat"><div class="crm-stat-top"><span class="crm-stat-label">مجموع مشتریان هدف</span></div><div class="crm-stat-value">{{ BiFormat::number($stats['targets']) }}</div></div>
    </div>

    <div class="crm-perf-layout {{ $canAssign ? 'crm-camp-layout' : 'crm-sr-single' }}">
        <div class="crm-card">
            <div class="crm-card-head">
                <h2 class="crm-card-title">کمپین‌ها</h2>
                <form method="GET" action="{{ request()->url() }}" class="crm-perf-filter" aria-label="فیلتر کمپین‌ها">
                    <input class="crm-input" type="search" name="q" value="{{ $search }}" placeholder="جستجوی عنوان" aria-label="جستجوی عنوان">
                    <select class="crm-select" name="when" aria-label="وضعیت تاریخ">
                        @foreach (['all' => 'همه', 'upcoming' => 'پیش‌رو', 'past' => 'گذشته'] as $k => $label)
                            <option value="{{ $k }}" @selected($when === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <select class="crm-select" name="per_page" aria-label="تعداد در صفحه">
                        @foreach ([10, 25, 50] as $n)
                            <option value="{{ $n }}" @selected($perPage === $n)>{{ $n }} در صفحه</option>
                        @endforeach
                    </select>
                    <button type="submit" class="crm-btn crm-btn-primary crm-btn-sm">اعمال</button>
                    @if ($search !== '' || $when !== 'all')
                        <a class="crm-btn crm-btn-ghost crm-btn-sm" href="{{ request()->url() }}">حذف</a>
                    @endif
                </form>
            </div>
            @if ($campaigns->isEmpty())
                <div class="crm-empty">
                    <span class="crm-empty-icon"><svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#megaphone"></use></svg></span>
                    <strong>{{ $search !== '' || $when !== 'all' ? 'کمپینی با این فیلتر پیدا نشد' : 'هنوز کمپینی ساخته نشده است' }}</strong>
                </div>
            @else
                <div class="crm-table-wrap">
                    <table class="crm-table crm-perf-table">
                        <thead>
                            <tr><th>عنوان</th><th>مشتریان هدف</th><th>تاریخ تماس</th><th>وضعیت</th><th>سنجش (روز)</th><th>سازنده</th><th class="crm-alert-col-actions"></th></tr>
                        </thead>
                        <tbody>
                            @foreach ($campaigns as $campaign)
                                @php $upcoming = $campaign->due_on?->toDateString() >= $today; @endphp
                                <tr>
                                    <td><a class="crm-alert-customer" style="white-space: normal" href="{{ route('crm.bi.campaigns.view', $campaign) }}">{{ $campaign->title }}</a></td>
                                    <td><span class="crm-badge crm-badge-info">{{ BiFormat::number($campaign->targets_count) }}</span></td>
                                    <td class="crm-nowrap"><x-jalali-date :value="$campaign->due_on" /></td>
                                    <td><span class="crm-badge {{ $upcoming ? 'crm-badge-warning' : 'crm-badge-success' }}">{{ $upcoming ? 'پیش‌رو' : 'سررسید گذشته' }}</span></td>
                                    <td class="crm-muted-cell">{{ BiFormat::number($campaign->measure_days) }}</td>
                                    <td class="crm-muted-cell">{{ $campaign->creator?->name ?? '—' }}</td>
                                    <td class="crm-alert-col-actions"><a class="crm-btn crm-btn-sm crm-btn-soft" href="{{ route('crm.bi.campaigns.view', $campaign) }}">گزارش کمپین</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($campaigns->hasPages())
                    @php
                        $last = $campaigns->lastPage();
                        $cur = $campaigns->currentPage();
                        $pages = collect([1, $last])->merge(range(max(1, $cur - 2), min($last, $cur + 2)))->unique()->sort()->values();
                    @endphp
                    <nav class="crm-pagination" aria-label="صفحه‌های کمپین‌ها">
                        <span>صفحهٔ {{ $d($cur) }} از {{ $d($last) }}</span>
                        <div class="crm-pagination-links">
                            @if ($campaigns->previousPageUrl())<a class="crm-page-link" href="{{ $campaigns->previousPageUrl() }}">قبلی</a>@else<span class="crm-page-link is-disabled">قبلی</span>@endif
                            @foreach ($pages as $i => $n)
                                @if ($i > 0 && $n - $pages[$i - 1] > 1)<span class="crm-page-gap">…</span>@endif
                                <a class="crm-page-link {{ $n === $cur ? 'is-active' : '' }}" href="{{ $campaigns->url($n) }}" @if ($n === $cur) aria-current="page" @endif>{{ $d($n) }}</a>
                            @endforeach
                            @if ($campaigns->nextPageUrl())<a class="crm-page-link" href="{{ $campaigns->nextPageUrl() }}">بعدی</a>@else<span class="crm-page-link is-disabled">بعدی</span>@endif
                        </div>
                    </nav>
                @endif
            @endif
        </div>

        @if ($canAssign)
            <aside class="crm-perf-side">
                <div class="crm-card">
                    <div class="crm-card-head"><h2 class="crm-card-title">ساخت کمپین جدید</h2></div>
                    <form method="POST" action="{{ route('crm.bi.campaigns.store') }}" class="crm-card-body crm-form-stack" id="campaign-form">
                        @csrf
                        @if ($errors->any())
                            <div class="crm-badge crm-badge-danger" style="white-space: normal; border-radius: var(--radius-sm); padding: 8px 10px">{{ $errors->first() }}</div>
                        @endif
                        <div class="crm-field">
                            <label class="crm-label" for="title">عنوان کمپین <span class="crm-req" aria-hidden="true">*</span></label>
                            <input class="crm-input" id="title" type="text" name="title" value="{{ old('title') }}" required maxlength="255">
                        </div>
                        <x-jalali-picker name="due_on" :value="old('due_on')" label="تاریخ تماس" required />
                        <div class="crm-field">
                            <label class="crm-label" for="measure_days">پنجرهٔ سنجش بازگشت (روز)</label>
                            <input class="crm-input" id="measure_days" type="number" name="measure_days" value="{{ old('measure_days', 30) }}" min="7" max="365">
                        </div>
                        <div class="crm-field">
                            <label class="crm-label" for="customer-filter">مشتریان <span class="crm-req" aria-hidden="true">*</span>
                                <span class="crm-camp-count">(<span id="camp-selected">{{ $d(count((array) old('customer_ids', []))) }}</span> انتخاب‌شده)</span>
                            </label>
                            <input class="crm-input" id="customer-filter" type="search" placeholder="جستجوی مشتری…" autocomplete="off">
                            <div class="crm-camp-tools">
                                <button type="button" class="crm-btn crm-btn-sm crm-btn-ghost" id="camp-all">انتخاب نمایان‌ها</button>
                                <button type="button" class="crm-btn crm-btn-sm crm-btn-ghost" id="camp-none">پاک کردن</button>
                            </div>
                            <div class="crm-camp-list" id="camp-list">
                                @foreach ($customers as $customer)
                                    <label class="crm-sr-check" data-name="{{ mb_strtolower($customer->display_name) }}">
                                        <input type="checkbox" name="customer_ids[]" value="{{ $customer->id }}" @checked(in_array($customer->id, (array) old('customer_ids', [])))>
                                        <span>{{ $customer->display_name }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @if ($customers->count() >= 500)
                                <p class="crm-field-hint">فقط ۵۰۰ مشتری اول (به ترتیب نام) نمایش داده می‌شود.</p>
                            @endif
                        </div>
                        <div class="crm-field">
                            <label class="crm-label" for="notes">یادداشت</label>
                            <textarea class="crm-textarea" id="notes" name="notes" placeholder="موضوع تماس با مشتریان">{{ old('notes') }}</textarea>
                        </div>
                        <button type="submit" class="crm-btn crm-btn-primary">
                            <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#megaphone"></use></svg>
                            ساخت کمپین و تخصیص تماس‌ها
                        </button>
                    </form>
                </div>
            </aside>
        @endif
    </div>

    @if ($canAssign)
        <script>
            (function () {
                var list = document.getElementById('camp-list');
                var filter = document.getElementById('customer-filter');
                var counter = document.getElementById('camp-selected');
                var fa = '۰۱۲۳۴۵۶۷۸۹';
                function count() {
                    var n = list.querySelectorAll('input:checked').length;
                    counter.textContent = String(n).replace(/\d/g, function (x) { return fa[x]; });
                }
                function visible() {
                    return Array.prototype.filter.call(list.children, function (el) { return el.style.display !== 'none'; });
                }
                filter.addEventListener('input', function () {
                    var q = filter.value.trim().toLowerCase();
                    Array.prototype.forEach.call(list.children, function (el) {
                        el.style.display = (q === '' || el.dataset.name.indexOf(q) !== -1) ? '' : 'none';
                    });
                });
                document.getElementById('camp-all').addEventListener('click', function () {
                    visible().forEach(function (el) { el.querySelector('input').checked = true; });
                    count();
                });
                document.getElementById('camp-none').addEventListener('click', function () {
                    list.querySelectorAll('input').forEach(function (i) { i.checked = false; });
                    count();
                });
                list.addEventListener('change', count);
            })();
        </script>
    @endif
@endsection
