@extends('crm.layout')

@section('title', 'مشتریان')
@section('subtitle', 'جست‌وجو، فیلتر و مدیریت پروندهٔ مشتریان و کارشناسان مسئول')

@section('actions')
    @can('manageCatalog', \App\Models\Customer::class)
        <a class="crm-btn" href="{{ route('crm.customers.catalog.index') }}">
            <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#tag"></use></svg>
            دسته‌بندی و فیلدها
        </a>
    @endcan
    @can('create', \App\Models\Customer::class)
        <a class="crm-btn crm-btn-primary" href="{{ route('crm.customers.create') }}">
            <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#plus"></use></svg>
            مشتری جدید
        </a>
    @endcan
@endsection

@section('content')
    <form method="GET" action="{{ route('crm.customers.index') }}" class="crm-filter-bar" aria-label="جست‌وجو و فیلتر مشتریان">
        <div class="crm-filter-search">
            <svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#search"></use></svg>
            <input class="crm-input" type="search" name="q" value="{{ $filters['q'] }}" placeholder="جست‌وجوی نام، شرکت، موبایل یا کد مشتری...">
        </div>
        @if ($cities->isNotEmpty())
            <select class="crm-select" name="city" style="width:auto;min-width:140px" aria-label="شهر">
                <option value="">همهٔ شهرها</option>
                @foreach ($cities as $city)
                    <option value="{{ $city }}" @selected($filters['city'] === $city)>{{ $city }}</option>
                @endforeach
            </select>
        @endif
        @if ($provinces->isNotEmpty())
            <select class="crm-select" name="province" style="width:auto;min-width:140px" aria-label="استان">
                <option value="">همهٔ استان‌ها</option>
                @foreach ($provinces as $province)
                    <option value="{{ $province }}" @selected($filters['province'] === $province)>{{ $province }}</option>
                @endforeach
            </select>
        @endif
        @if ($assignees->isNotEmpty())
            <select class="crm-select" name="assigned_user_id" style="width:auto;min-width:160px" aria-label="کارشناس مسئول">
                <option value="">همهٔ کارشناسان</option>
                <option value="unassigned" @selected($filters['assigned_user_id'] === 'unassigned')>بدون کارشناس</option>
                @foreach ($assignees as $assignee)
                    <option value="{{ $assignee->id }}" @selected($filters['assigned_user_id'] === (string) $assignee->id)>{{ $assignee->name }}</option>
                @endforeach
            </select>
        @endif
        <button type="submit" class="crm-btn crm-btn-primary">
            <svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#filter"></use></svg>
            اعمال
        </button>
        @if (collect($filters)->filter()->isNotEmpty())
            <a href="{{ route('crm.customers.index') }}" class="crm-btn crm-btn-ghost">پاک کردن</a>
        @endif
    </form>

    @if ($customers->isEmpty())
        <div class="crm-card">
            <div class="crm-empty">
                <span class="crm-empty-icon"><svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#customers"></use></svg></span>
                <strong>{{ collect($filters)->filter()->isNotEmpty() ? 'مشتری مطابق با فیلتر انتخابی یافت نشد' : 'هنوز مشتری‌ای ثبت نشده است' }}</strong>
                <p class="crm-page-sub">{{ collect($filters)->filter()->isNotEmpty() ? 'فیلترها را تغییر دهید یا پاک کنید.' : 'با ثبت نخستین مشتری، پرونده و اطلاعات پیگیری او اینجا نمایش داده می‌شود.' }}</p>
                @can('create', \App\Models\Customer::class)
                    <a class="crm-btn crm-btn-primary" href="{{ route('crm.customers.create') }}">ثبت مشتری جدید</a>
                @endcan
            </div>
        </div>
    @else
        <div class="crm-card">
            <div class="crm-table-wrap">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>نام مشتری</th>
                            <th>موقعیت</th>
                            <th>کارشناس مسئول</th>
                            <th>عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($customers as $customer)
                            <tr>
                                <td>
                                    <a href="{{ route('crm.customers.show', $customer) }}" style="font-weight:700">{{ $customer->display_name }}</a>
                                    @if ($customer->customer_code)
                                        <div class="crm-page-sub" dir="ltr">{{ $customer->customer_code }}</div>
                                    @endif
                                </td>
                                <td>{{ collect([$customer->city, $customer->province])->filter()->join('، ') ?: '—' }}</td>
                                <td>
                                    @if ($customer->assignedUser)
                                        <span class="crm-badge crm-badge-success">{{ $customer->assignedUser->name }}</span>
                                    @else
                                        <span class="crm-badge">بدون کارشناس</span>
                                    @endif
                                </td>
                                <td>
                                    <a class="crm-btn crm-btn-sm crm-btn-soft" href="{{ route('crm.customers.show', $customer) }}">
                                        مشاهدهٔ پرونده
                                        <svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($customers->hasPages())
                <nav class="crm-pagination" aria-label="صفحه‌های مشتریان">
                    <span>صفحهٔ {{ \App\Crm\Activity\ActivityTime::toPersianDigits($customers->currentPage()) }}</span>
                    <div class="crm-pagination-links">
                        @if ($customers->previousPageUrl())
                            <a class="crm-page-link" href="{{ $customers->previousPageUrl() }}">صفحهٔ قبل</a>
                        @else
                            <span class="crm-page-link is-disabled">صفحهٔ قبل</span>
                        @endif
                        @if ($customers->nextPageUrl())
                            <a class="crm-page-link" href="{{ $customers->nextPageUrl() }}">صفحهٔ بعد</a>
                        @else
                            <span class="crm-page-link is-disabled">صفحهٔ بعد</span>
                        @endif
                    </div>
                </nav>
            @endif
        </div>
    @endif
@endsection
