@extends('crm.layout')

@use('App\Crm\Activity\ActivityTime')
@use('App\Crm\Reporting\BiFormat')

@section('title', 'هشدارهای فروش')

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <a href="{{ route('crm.bi.overview') }}">تحلیل BI</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <span aria-current="page">هشدارهای فروش</span>
@endsection

@section('subtitle', 'هشدارهای موتور تحلیل با امکان تبدیل به وظیفهٔ پیگیری یا فرصت فروش')

@section('actions')
    <a class="crm-btn" href="{{ route('crm.bi.overview') }}">
        <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#arrow-right"></use></svg>
        بازگشت به نمای کلی
    </a>
@endsection

@section('content')
    <form method="GET" action="{{ request()->url() }}" class="crm-filter-bar" aria-label="فیلتر هشدارها">
        <div class="crm-field" style="min-width: 200px">
            <label class="crm-label" for="status">وضعیت</label>
            <select class="crm-select" id="status" name="status">
                @foreach (['open' => 'باز', 'dismissed' => 'کنار گذاشته', 'converted' => 'تبدیل‌شده', 'all' => 'همه'] as $key => $label)
                    <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="crm-field" style="min-width: 200px">
            <label class="crm-label" for="severity">اهمیت</label>
            <select class="crm-select" id="severity" name="severity">
                <option value="">همه</option>
                @foreach (['critical' => 'بحرانی', 'important' => 'مهم', 'info' => 'اطلاع‌رسانی'] as $key => $label)
                    <option value="{{ $key }}" @selected($severity === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="crm-field" style="min-width: 110px">
            <label class="crm-label" for="per_page">تعداد در صفحه</label>
            <select class="crm-select" id="per_page" name="per_page">
                @foreach ([10, 25, 50, 100] as $n)
                    <option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>
                @endforeach
            </select>
        </div>
        <div class="crm-field" style="flex: 1 1 240px">
            <label class="crm-label" for="q">جستجو</label>
            <input class="crm-input" id="q" type="search" name="q" value="{{ $search }}" placeholder="نام مشتری یا عنوان هشدار">
        </div>
        <button type="submit" class="crm-btn crm-btn-primary">
            <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#filter"></use></svg>
            اعمال
        </button>
        @if ($search !== '' || $severity || $status !== 'open')
            <a href="{{ request()->url() }}" class="crm-btn crm-btn-ghost">حذف فیلترها</a>
        @endif
    </form>

    @php
        $sevMeta = [
            'critical' => ['بحرانی', 'danger'],
            'important' => ['مهم', 'warning'],
            'info' => ['اطلاع‌رسانی', 'info'],
        ];
        $digits = fn ($n) => ActivityTime::toPersianDigits($n);
    @endphp

    <div class="crm-stats crm-alert-stats">
        @foreach ($sevMeta as $key => [$label, $tone])
            <a class="crm-stat crm-alert-stat crm-alert-stat-{{ $tone }} {{ $severity === $key ? 'is-active' : '' }}" href="{{ request()->fullUrlWithQuery(['severity' => $severity === $key ? null : $key, 'page' => null]) }}">
                <div class="crm-stat-top">
                    <span class="crm-stat-label">{{ $label }}</span>
                    <span class="crm-alert-dot crm-alert-dot-{{ $tone }}" aria-hidden="true"></span>
                </div>
                <div class="crm-stat-value">{{ BiFormat::number($counts[$key] ?? 0) }}</div>
            </a>
        @endforeach
    </div>

    <div class="crm-card">
        <div class="crm-card-head">
            <h2 class="crm-card-title">{{ BiFormat::number($alerts->total()) }} هشدار</h2>
            @if ($alerts->count())
                <span class="crm-page-sub">نمایش {{ $digits($alerts->firstItem()) }} تا {{ $digits($alerts->lastItem()) }}</span>
            @endif
        </div>
        @if ($alerts->count())
            <div class="crm-table-wrap">
                <table class="crm-table crm-alert-table">
                    <thead>
                        <tr>
                            <th>اهمیت</th>
                            <th>مشتری</th>
                            <th>هشدار</th>
                            <th>کارشناس</th>
                            <th>تاریخ ثبت</th>
                            <th>وضعیت</th>
                            @if ($canAssign)<th class="crm-alert-col-actions">عملیات</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($alerts as $alert)
                            @php $tone = $sevMeta[$alert->severity][1] ?? 'info'; @endphp
                            <tr class="crm-alert-row crm-alert-row-{{ $tone }}">
                                <td><span class="crm-badge crm-badge-{{ $tone }}">{{ $sevMeta[$alert->severity][0] ?? 'اطلاع‌رسانی' }}</span></td>
                                <td><a class="crm-alert-customer" href="{{ route('crm.customers.show', $alert->customer_id) }}">{{ $alert->customer?->display_name ?? 'مشتری حذف‌شده' }}</a></td>
                                <td class="crm-alert-cell-text">
                                    <strong class="crm-alert-title">{{ $alert->title }}</strong>
                                    <span class="crm-alert-reason">{{ $alert->reason }}</span>
                                </td>
                                <td>{{ $alert->assignedUser?->name ?? '—' }}</td>
                                <td class="crm-nowrap"><x-jalali-date :value="$alert->generated_at" /></td>
                                <td>
                                    @if ($alert->status === 'open')
                                        <span class="crm-badge crm-badge-success">باز</span>
                                    @else
                                        <span class="crm-badge">{{ ['converted' => 'تبدیل‌شده', 'dismissed' => 'کنار گذاشته'][$alert->status] ?? $alert->status }}</span>
                                    @endif
                                </td>
                                @if ($canAssign)
                                    <td class="crm-alert-col-actions">
                                        @if ($alert->status === 'open')
                                            <div class="crm-alert-actions">
                                                <form method="POST" action="{{ route('crm.bi.alerts.convert', $alert) }}">
                                                    @csrf
                                                    <input type="hidden" name="target" value="follow_up">
                                                    <button type="submit" class="crm-btn crm-btn-sm crm-btn-soft" title="تبدیل به پیگیری">
                                                        <svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#tasks"></use></svg>
                                                        پیگیری
                                                    </button>
                                                </form>
                                                <form method="POST" action="{{ route('crm.bi.alerts.convert', $alert) }}">
                                                    @csrf
                                                    <input type="hidden" name="target" value="opportunity">
                                                    <button type="submit" class="crm-btn crm-btn-sm crm-btn-soft" title="تبدیل به فرصت فروش">
                                                        <svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#opportunities"></use></svg>
                                                        فرصت
                                                    </button>
                                                </form>
                                                <form method="POST" action="{{ route('crm.bi.alerts.dismiss', $alert) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="crm-btn crm-btn-sm crm-btn-ghost">کنار گذاشتن</button>
                                                </form>
                                            </div>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($alerts->hasPages())
                @php
                    $last = $alerts->lastPage();
                    $cur = $alerts->currentPage();
                    $pages = collect([1, $last])->merge(range(max(1, $cur - 2), min($last, $cur + 2)))->unique()->sort()->values();
                @endphp
                <nav class="crm-pagination" aria-label="صفحه‌های هشدارها">
                    <span>صفحهٔ {{ $digits($cur) }} از {{ $digits($last) }}</span>
                    <div class="crm-pagination-links">
                        @if ($alerts->previousPageUrl())
                            <a class="crm-page-link" href="{{ $alerts->previousPageUrl() }}">قبلی</a>
                        @else
                            <span class="crm-page-link is-disabled">قبلی</span>
                        @endif
                        @foreach ($pages as $i => $n)
                            @if ($i > 0 && $n - $pages[$i - 1] > 1)<span class="crm-page-gap">…</span>@endif
                            <a class="crm-page-link {{ $n === $cur ? 'is-active' : '' }}" href="{{ $alerts->url($n) }}" @if ($n === $cur) aria-current="page" @endif>{{ $digits($n) }}</a>
                        @endforeach
                        @if ($alerts->nextPageUrl())
                            <a class="crm-page-link" href="{{ $alerts->nextPageUrl() }}">بعدی</a>
                        @else
                            <span class="crm-page-link is-disabled">بعدی</span>
                        @endif
                    </div>
                </nav>
            @endif
        @else
            <div class="crm-empty">
                <span class="crm-empty-icon"><svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#check-circle"></use></svg></span>
                <strong>هشداری در این وضعیت وجود ندارد</strong>
                <span class="crm-page-sub">موتور تحلیل به‌صورت زمان‌بندی‌شده هشدارهای جدید تولید می‌کند</span>
            </div>
        @endif
    </div>
@endsection
