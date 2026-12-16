@extends('crm.base')

@section('head')
    <link rel="stylesheet" href="{{ url('crm-settings.css') }}">
    <script src="{{ url('crm-menu.js') }}" defer></script>
    @if (request()->routeIs('crm.pipeline.*', 'crm.opportunities.*'))
        <link rel="stylesheet" href="{{ url('crm-sales.css') }}">
        <script src="{{ url('crm-sales.js') }}" defer></script>
    @endif
    <script>
        try {
            if (localStorage.getItem('crm-menu-desktop') === 'closed') {
                document.documentElement.classList.add('menu-compact');
            }
        } catch {}
    </script>
@endsection

@section('body')
    @php($organization = app(\App\Crm\Administration\OrganizationSettings::class)->get())
    <header class="header">
        <button type="button" id="menu-toggle" class="menu-control" aria-label="باز کردن منو" aria-controls="crm-menu" aria-expanded="false" hidden><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#menu"></use></svg></button><a class="header__brand" href="{{ route('crm.customers.index') }}">@if ($organization['logo'])<img class="organization-logo" src="{{ route('crm.brand.logo') }}" alt="">@endif<span>{{ $organization['name'] }}</span></a>
    </header>
    <dialog id="crm-menu" aria-labelledby="menu-title" open>
        <div class="menu-heading">
            <button id="menu-desktop-toggle" class="menu-control" type="button" aria-label="جمع کردن منوی کناری" aria-controls="crm-navigation" aria-expanded="true" hidden><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#collapse"></use></svg></button>
            <strong id="menu-title" class="menu-label">پنل پارسیا پرو</strong>
            <button id="menu-close" class="menu-control" type="button" aria-label="بستن منو" hidden><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#close"></use></svg></button>
        </div>
        <nav id="crm-navigation" class="header__nav" aria-label="پیمایش اصلی">
            @auth
                @if (auth()->user()->hasPermission('crm.access'))
                    <a href="{{ route('crm.dashboard') }}" title="داشبورد اصلی" @if (request()->routeIs('crm.dashboard')) aria-current="page" @endif><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#dashboard"></use></svg><span class="menu-label">داشبورد اصلی</span></a>
                @endif
            @endauth
            @can('viewAny', \App\Models\Customer::class)
                <a href="{{ route('crm.customers.index') }}" title="مشتریان" @if (request()->routeIs('crm.customers.*')) aria-current="page" @endif><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#customers"></use></svg><span class="menu-label">مشتریان</span></a>
            @endcan
            @auth
                @if (auth()->user()->hasPermission('crm.opportunities.work'))
                    <a href="{{ route('crm.pipeline.index') }}" title="تابلوی فروش" @if (request()->routeIs('crm.pipeline.*')) aria-current="page" @endif><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#pipeline"></use></svg><span class="menu-label">تابلوی فروش</span></a>
                    <a href="{{ route('crm.opportunities.index') }}" title="فهرست فرصت‌ها" @if (request()->routeIs('crm.opportunities.*')) aria-current="page" @endif><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#opportunities"></use></svg><span class="menu-label">فهرست فرصت‌ها</span></a>
                @endif
                @can('viewAny', \App\Models\CustomerFollowUp::class)
                    <a href="{{ route('crm.interactions.index') }}" title="تماس‌ها و مکالمات" @if (request()->routeIs('crm.interactions.*')) aria-current="page" @endif><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#phone"></use></svg><span class="menu-label">تماس‌ها و مکالمات</span></a>
                    <a href="{{ route('crm.follow-ups.index') }}" title="وظایف و پیگیری‌ها" @if (request()->routeIs('crm.follow-ups.*')) aria-current="page" @endif><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#tasks"></use></svg><span class="menu-label">وظایف و پیگیری‌ها</span></a>
                    <a href="{{ route('crm.bi.index') }}" title="گزارش‌ها و تحلیل (BI)" @if (request()->routeIs('crm.bi.*', 'crm.performance.*')) aria-current="page" @endif><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#performance"></use></svg><span class="menu-label">گزارش‌ها و تحلیل (BI)</span></a>
                    <a href="{{ route('crm.notifications.index') }}" title="مرکز اعلان‌ها" @if (request()->routeIs('crm.notifications.*')) aria-current="page" @endif><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#notifications"></use></svg><span class="menu-label">مرکز اعلان‌ها</span></a>
                @endcan
                @if (auth()->user()->roles()->where('key', 'executive')->exists())
                    <a href="{{ route('crm.admin.settings.index') }}" title="تنظیمات مجموعه" @if (request()->routeIs('crm.admin.settings.*')) aria-current="page" @endif><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#api"></use></svg><span class="menu-label">تنظیمات مجموعه</span></a>
                    <a href="{{ route('crm.admin.users.index') }}" title="مدیریت کاربران و نقش‌ها" @if (request()->routeIs('crm.admin.users.*', 'crm.admin.roles.*')) aria-current="page" @endif><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#customers"></use></svg><span class="menu-label">کاربران و نقش‌ها</span></a>
                    <a href="{{ route('crm.admin.api.index') }}" title="مدیریت API" @if (request()->routeIs('crm.admin.api.*')) aria-current="page" @endif><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#api"></use></svg><span class="menu-label">مدیریت API</span></a>
                    <a href="{{ route('crm.activity-history.index') }}" title="تاریخچهٔ فعالیت‌ها" @if (request()->routeIs('crm.activity-history.*')) aria-current="page" @endif><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#tasks"></use></svg><span class="menu-label">تاریخچهٔ فعالیت‌ها</span></a>
                @endif
                <a href="{{ route('crm.password.edit') }}" title="تغییر رمز عبور" @if (request()->routeIs('crm.password.*')) aria-current="page" @endif><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#customers"></use></svg><span class="menu-label">تغییر رمز عبور</span></a>
                <form method="POST" action="{{ route('crm.logout') }}">
                    @csrf
                    <button class="button--quiet" type="submit" title="خروج"><svg class="menu-icon" aria-hidden="true" focusable="false"><use href="{{ asset('crm-icons.svg') }}#logout"></use></svg><span class="menu-label">خروج</span></button>
                </form>
            @endauth
        </nav></dialog>
    <main class="@yield('main-class')">
        @if (session('status'))
            @php($flashMessage = ['interaction-recorded' => 'تعامل ثبت شد.', 'follow-up-created' => 'پیگیری ثبت شد.', 'follow-up-completed' => 'پیگیری تکمیل شد.'][session('status')] ?? session('status'))
            <p class="notice" role="status">{{ $flashMessage }}</p>
        @endif
        @yield('content')
    </main>
@endsection
