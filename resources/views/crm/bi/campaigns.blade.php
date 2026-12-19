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
                        <fieldset class="crm-camp-box">
                            <legend>هدف‌گذاری مخاطبان</legend>
                            <div class="crm-camp-filters">
                                <div class="crm-field"><label class="crm-label">جستجوی نام</label><input class="crm-input" type="search" data-key="q" autocomplete="off"></div>
                                <div class="crm-field"><label class="crm-label">استان</label>
                                    <select class="crm-select" data-key="province"><option value="">همه</option>@foreach ($provinces as $province)<option value="{{ $province }}">{{ $province }}</option>@endforeach</select></div>
                                <div class="crm-field"><label class="crm-label">کارشناس مسئول</label>
                                    <select class="crm-select" data-key="assigned_user_id"><option value="">همه</option>@foreach ($agents as $agent)<option value="{{ $agent->id }}">{{ $agent->name }}</option>@endforeach</select></div>
                                <div class="crm-field"><label class="crm-label">سابقه‌ی خرید</label>
                                    <select class="crm-select" data-key="purchase"><option value="any">همه</option><option value="has">دارای خرید</option><option value="never">بدون هیچ خرید</option></select></div>
                                <div class="crm-field"><label class="crm-label">بدون خرید بیش از (روز)</label><input class="crm-input" type="number" min="1" max="3650" data-key="inactive_days" placeholder="مثلاً ۹۰"></div>
                                <div class="crm-field"><label class="crm-label">حداقل تعداد فاکتور</label><input class="crm-input" type="number" min="1" data-key="min_invoices"></div>
                                <div class="crm-field"><label class="crm-label">حداقل مجموع خرید</label><input class="crm-input" type="number" min="0" data-key="min_sales"></div>
                                <div class="crm-field"><label class="crm-label">حداکثر مجموع خرید</label><input class="crm-input" type="number" min="0" data-key="max_sales"></div>
                                <div class="crm-field"><label class="crm-label">حذف هدف کمپین‌های (روز اخیر)</label><input class="crm-input" type="number" min="1" max="365" data-key="exclude_campaign_days" placeholder="مثلاً ۳۰"></div>
                            </div>
                            <label class="crm-sr-check"><input type="checkbox" data-key="no_open_followup" value="1"><span>فقط مشتریان بدون پیگیری باز</span></label>
                            <div class="crm-camp-tools">
                                <button type="button" class="crm-btn crm-btn-sm crm-btn-soft" id="camp-search">یافتن مشتریان</button>
                                <button type="button" class="crm-btn crm-btn-sm crm-btn-ghost" id="camp-reset">پاک‌کردن فیلترها</button>
                            </div>
                            <p class="crm-field-hint" id="camp-result">برای شروع، فیلترها را تنظیم کنید و «یافتن مشتریان» را بزنید.</p>
                            <div class="crm-camp-tools">
                                <button type="button" class="crm-btn crm-btn-sm" id="camp-add-all">افزودن همه‌ی نتایج</button>
                                <button type="button" class="crm-btn crm-btn-sm crm-btn-ghost" id="camp-none">خالی‌کردن انتخاب‌ها</button>
                                <span class="crm-camp-count">انتخاب‌شده: <strong id="camp-selected">{{ $d(count((array) old('customer_ids', []))) }}</strong></span>
                            </div>
                            <div class="crm-camp-list" id="camp-list" aria-live="polite"></div>
                            <div id="camp-hidden"></div>
                        </fieldset>
                        <fieldset class="crm-camp-box">
                            <legend>تنظیمات تماس</legend>
                            <div class="crm-camp-filters">
                                <div class="crm-field"><label class="crm-label" for="priority">اولویت</label>
                                    <select class="crm-select" id="priority" name="priority">
                                        @foreach (\App\Crm\Activity\ActivityLabels::PRIORITIES as $k => $label)
                                            <option value="{{ $k }}" @selected(old('priority', 'important') === $k)>{{ $label }}</option>
                                        @endforeach
                                    </select></div>
                                <div class="crm-field"><label class="crm-label" for="due_time">ساعت تماس</label>
                                    <input class="crm-input" id="due_time" type="time" name="due_time" value="{{ old('due_time', '09:00') }}"></div>
                            </div>
                            <div class="crm-field"><label class="crm-label" for="assigned_user_id">تخصیص تماس‌ها به</label>
                                <select class="crm-select" id="assigned_user_id" name="assigned_user_id">
                                    <option value="">کارشناس مسئول هر مشتری</option>
                                    @foreach ($agents as $agent)
                                        <option value="{{ $agent->id }}" @selected((string) old('assigned_user_id') === (string) $agent->id)>{{ $agent->name }}</option>
                                    @endforeach
                                </select>
                                <p class="crm-field-hint">اگر انتخاب کنید، همه‌ی تماس‌ها به همین کارشناس سپرده می‌شود.</p></div>
                        </fieldset>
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
                var url = @json(route('crm.bi.campaigns.audience'));
                var form = document.getElementById('campaign-form');
                var list = document.getElementById('camp-list');
                var hidden = document.getElementById('camp-hidden');
                var counter = document.getElementById('camp-selected');
                var result = document.getElementById('camp-result');
                var selected = {};
                @json(array_map('intval', (array) old('customer_ids', []))).forEach(function (id) { selected[id] = true; });
                var found = [];
                var fa = '۰۱۲۳۴۵۶۷۸۹';
                function d(n) { return String(n).replace(/\d/g, function (x) { return fa[x]; }); }
                function money(n) { return d(Math.round(n).toLocaleString('en-US')); }
                function count() { counter.textContent = d(Object.keys(selected).length); }
                function criteria() {
                    var p = new URLSearchParams();
                    document.querySelectorAll('[data-key]').forEach(function (el) {
                        if (el.type === 'checkbox') { if (el.checked) p.set(el.dataset.key, '1'); }
                        else if (el.value !== '') { p.set(el.dataset.key, el.value); }
                    });
                    return p;
                }
                function render() {
                    list.textContent = '';
                    found.forEach(function (c) {
                        var label = document.createElement('label');
                        label.className = 'crm-camp-item';
                        var box = document.createElement('input');
                        box.type = 'checkbox'; box.value = c.id; box.checked = !!selected[c.id];
                        box.addEventListener('change', function () { if (box.checked) selected[c.id] = true; else delete selected[c.id]; count(); });
                        var name = document.createElement('span');
                        name.className = 'crm-camp-name'; name.textContent = c.name;
                        var meta = document.createElement('small');
                        var parts = [c.days_since === null ? 'بدون خرید' : d(c.days_since) + ' روز از آخرین خرید'];
                        if (c.invoice_count) parts.push(d(c.invoice_count) + ' فاکتور');
                        if (c.net_sales) parts.push(money(c.net_sales));
                        if (c.agent) parts.push(c.agent);
                        meta.textContent = parts.join(' • ');
                        label.appendChild(box); label.appendChild(name); label.appendChild(meta);
                        list.appendChild(label);
                    });
                }
                function search() {
                    result.textContent = 'در حال جستجو…';
                    fetch(url + '?' + criteria().toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                        .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                        .then(function (data) {
                            found = data.customers;
                            render();
                            result.textContent = d(found.length) + ' مشتری یافت شد' + (data.truncated ? ' (فقط ' + d(found.length) + ' مورد اول؛ فیلترها را دقیق‌تر کنید)' : '') + '.';
                        })
                        .catch(function () { result.textContent = 'جستجو انجام نشد. فیلترها را بررسی کنید.'; });
                }
                document.getElementById('camp-search').addEventListener('click', search);
                document.getElementById('camp-reset').addEventListener('click', function () {
                    document.querySelectorAll('[data-key]').forEach(function (el) {
                        if (el.type === 'checkbox') el.checked = false; else if (el.tagName === 'SELECT') el.selectedIndex = 0; else el.value = '';
                    });
                });
                document.querySelectorAll('.crm-camp-filters input[data-key]').forEach(function (el) {
                    el.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); search(); } });
                });
                document.getElementById('camp-add-all').addEventListener('click', function () {
                    found.forEach(function (c) { selected[c.id] = true; });
                    render(); count();
                });
                document.getElementById('camp-none').addEventListener('click', function () { selected = {}; render(); count(); });
                form.addEventListener('submit', function () {
                    hidden.textContent = '';
                    Object.keys(selected).forEach(function (id) {
                        var i = document.createElement('input');
                        i.type = 'hidden'; i.name = 'customer_ids[]'; i.value = id;
                        hidden.appendChild(i);
                    });
                });
                count();
                search();
            })();
        </script>
    @endif
@endsection
