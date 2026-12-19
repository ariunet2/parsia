@extends('crm.base')

@section('head')
    <script src="{{ url('crm-menu.js') }}" defer></script>
    <script src="{{ url('crm-jalali.js') }}" defer></script>
    @if (request()->routeIs('crm.interactions.*'))
        <link rel="stylesheet" href="{{ url('crm-interactions.css') }}">
        <script src="{{ url('crm-interactions.js') }}" defer></script>
    @endif
    @if (request()->routeIs('crm.follow-ups.*'))
        <link rel="stylesheet" href="{{ url('crm-interactions.css') }}">
        <link rel="stylesheet" href="{{ url('crm-follow-ups.css') }}">
        <script src="{{ url('crm-follow-ups.js') }}" defer></script>
    @endif
    @if (request()->routeIs('crm.pipeline.*', 'crm.opportunities.*'))
        <link rel="stylesheet" href="{{ url('crm-sales.css') }}">
        <script src="{{ url('crm-sales.js') }}" defer></script>
    @endif
@endsection

@section('body')
    @php
        $organization = app(\App\Crm\Administration\OrganizationSettings::class)->get();
        $currentGroup = match (true) {
            request()->routeIs('crm.pipeline.*', 'crm.opportunities.*') => 'sales',
            request()->routeIs('crm.interactions.*', 'crm.follow-ups.*') => 'activity',
            request()->routeIs('crm.bi.*', 'crm.performance.*') => 'bi',
            request()->routeIs('crm.admin.*', 'crm.activity-history.*', 'crm.password.*') => 'settings',
            default => '',
        };
    @endphp

    <div class="crm-shell">
        <header class="crm-topbar">
            <div class="crm-topbar-start">
                <button type="button" id="menu-toggle" class="crm-menu-btn" aria-label="باز کردن منو" aria-controls="crm-menu" aria-expanded="false">
                    <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#menu"></use></svg>
                </button>
                <nav class="crm-breadcrumbs" aria-label="مسیر صفحه">
                    @hasSection('breadcrumbs')
                        @yield('breadcrumbs')
                    @else
                        <a href="{{ route('crm.dashboard') }}">خانه</a>
                        <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
                        <span aria-current="page">@yield('title', 'داشبورد')</span>
                    @endif
                </nav>
            </div>
            <div class="crm-topbar-end">
                <a href="{{ route('crm.notifications.index') }}" class="crm-notif-btn" aria-label="مرکز اعلان‌ها" title="مرکز اعلان‌ها">
                    <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#notifications"></use></svg>
                </a>
                <div class="crm-user-chip">
                    <span class="crm-avatar">{{ mb_substr(auth()->user()->name ?? 'کاربر', 0, 1) }}</span>
                    <span class="crm-user-name">{{ auth()->user()->name }}</span>
                </div>
            </div>
        </header>

        <main class="crm-main">
            @if (session('status'))
                @php($flashMessage = ['interaction-recorded' => 'تعامل ثبت شد.', 'follow-up-created' => 'پیگیری ثبت شد.', 'follow-up-completed' => 'پیگیری تکمیل شد.', 'opportunity-moved' => 'فرصت به مرحلهٔ جدید منتقل شد.'][session('status')] ?? session('status'))
                <div class="crm-flash" role="status">
                    <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#check-circle"></use></svg>
                    {{ $flashMessage }}
                </div>
            @endif
            @if (session('error'))
                <div class="crm-flash is-error" role="alert">
                    <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#x-circle"></use></svg>
                    {{ session('error') }}
                </div>
            @endif

            <div class="crm-page-head">
                <div class="crm-page-title-wrap">
                    <h1 class="crm-page-title">@yield('title')</h1>
                    @hasSection('subtitle')
                        <p class="crm-page-sub">@yield('subtitle')</p>
                    @endif
                </div>
                @hasSection('actions')
                    <div class="crm-page-actions">@yield('actions')</div>
                @endif
            </div>

            @yield('content')
        </main>
    </div>

    <div class="crm-nav-backdrop" id="crm-nav-backdrop" hidden></div>

    <div class="crm-nav" id="crm-nav">
        <div id="crm-menu" class="crm-rail" aria-labelledby="menu-title" data-active-group="{{ $currentGroup }}">
            <a class="crm-rail-brand" href="{{ route('crm.dashboard') }}" aria-label="پنل پارسیا پرو" title="پنل پارسیا پرو">
                @if ($organization['logo'])
                    <img src="{{ route('crm.brand.logo') }}" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:inherit">
                @else
                    پ
                @endif
            </a>
            <strong id="menu-title" class="sr-only">پنل پارسیا پرو</strong>
            <nav class="crm-rail-list" aria-label="پیمایش اصلی">
                @auth
                    @if (auth()->user()->hasPermission('crm.access'))
                        <a class="crm-rail-item {{ request()->routeIs('crm.dashboard') ? 'is-active' : '' }}" href="{{ route('crm.dashboard') }}" @if (request()->routeIs('crm.dashboard')) aria-current="page" @endif title="داشبورد">
                            <svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#dashboard"></use></svg>
                            <span>داشبورد</span>
                        </a>
                    @endif
                @endauth
                @can('viewAny', \App\Models\Customer::class)
                    <a class="crm-rail-item {{ request()->routeIs('crm.customers.*') ? 'is-active' : '' }}" href="{{ route('crm.customers.index') }}" @if (request()->routeIs('crm.customers.*')) aria-current="page" @endif title="مشتریان">
                        <svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#customers"></use></svg>
                        <span>مشتریان</span>
                    </a>
                @endcan
                @auth
                    @if (auth()->user()->hasPermission('crm.opportunities.work'))
                        <button type="button" class="crm-rail-item {{ $currentGroup === 'sales' ? 'is-active' : '' }}" data-rail-group="sales" aria-expanded="false" title="فروش">
                            <svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#pipeline"></use></svg>
                            <span>فروش</span>
                        </button>
                        <button type="button" class="crm-rail-item {{ $currentGroup === 'activity' ? 'is-active' : '' }}" data-rail-group="activity" aria-expanded="false" title="فعالیت‌ها">
                            <svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#phone"></use></svg>
                            <span>فعالیت‌ها</span>
                        </button>
                    @endif
                    @can('viewAny', \App\Models\CustomerFollowUp::class)
                        <button type="button" class="crm-rail-item {{ $currentGroup === 'bi' ? 'is-active' : '' }}" data-rail-group="bi" aria-expanded="false" title="تحلیل و هوش">
                            <svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#performance"></use></svg>
                            <span>تحلیل BI</span>
                        </button>
                    @endcan
                @endauth
                @auth
                    @if (auth()->user()->roles()->where('key', 'executive')->exists())
                        <button type="button" class="crm-rail-item {{ $currentGroup === 'settings' ? 'is-active' : '' }}" data-rail-group="settings" aria-expanded="false" title="تنظیمات">
                            <svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#settings"></use></svg>
                            <span>تنظیمات</span>
                        </button>
                    @endif
                    <a class="crm-rail-item {{ request()->routeIs('crm.notifications.*') ? 'is-active' : '' }}" href="{{ route('crm.notifications.index') }}" @if (request()->routeIs('crm.notifications.*')) aria-current="page" @endif title="اعلان‌ها">
                        <svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#notifications"></use></svg>
                        <span>اعلان‌ها</span>
                    </a>
                @endauth
            </nav>
            <div class="crm-rail-foot">
                @auth
                    <a class="crm-rail-item {{ request()->routeIs('crm.password.*') ? 'is-active' : '' }}" href="{{ route('crm.password.edit') }}" @if (request()->routeIs('crm.password.*')) aria-current="page" @endif title="رمز عبور">
                        <svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#key"></use></svg>
                        <span>رمز عبور</span>
                    </a>
                    <form method="POST" action="{{ route('crm.logout') }}">
                        @csrf
                        <button class="crm-rail-item" type="submit" title="خروج">
                            <svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#logout"></use></svg>
                            <span>خروج</span>
                        </button>
                    </form>
                @endauth
            </div>
        </div>

        <aside class="crm-submenu" id="crm-submenu" aria-label="زیرمنو" hidden>
            <div class="crm-submenu-head">
                <span class="crm-submenu-title" data-sub-title></span>
                <button type="button" class="crm-submenu-close" aria-label="بستن زیرمنو">
                    <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#close"></use></svg>
                </button>
            </div>

            @auth
                @if (auth()->user()->hasPermission('crm.opportunities.work'))
                    <div data-sub-group="sales" hidden>
                        <div class="crm-submenu-list">
                            <a class="crm-submenu-link" href="{{ route('crm.pipeline.index') }}" @if (request()->routeIs('crm.pipeline.*')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#pipeline"></use></svg>
                                تابلوی فروش
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.opportunities.index') }}" @if (request()->routeIs('crm.opportunities.*')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#opportunities"></use></svg>
                                فرصت‌های فروش
                            </a>
                        </div>
                    </div>
                @endif
                @if (auth()->user()->hasPermission('crm.opportunities.work'))
                    <div data-sub-group="activity" hidden>
                        <div class="crm-submenu-list">
                            <a class="crm-submenu-link" href="{{ route('crm.interactions.index') }}" @if (request()->routeIs('crm.interactions.*')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#phone"></use></svg>
                                تماس‌ها و مکالمات
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.follow-ups.index') }}" @if (request()->routeIs('crm.follow-ups.*')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#tasks"></use></svg>
                                وظایف و پیگیری‌ها
                            </a>
                        </div>
                    </div>
                @endif
                @can('viewAny', \App\Models\CustomerFollowUp::class)
                    <div data-sub-group="bi" hidden>
                        <div class="crm-submenu-list">
                            <a class="crm-submenu-link" href="{{ route('crm.bi.overview') }}" @if (request()->routeIs('crm.bi.overview')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#dashboard"></use></svg>
                                نمای کلی تحلیل
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.bi.sales') }}" @if (request()->routeIs('crm.bi.sales')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#trending-up"></use></svg>
                                گزارش فروش
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.bi.purchase') }}" @if (request()->routeIs('crm.bi.purchase')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#package"></use></svg>
                                خرید و سودآوری
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.bi.customers') }}" @if (request()->routeIs('crm.bi.customers')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#customers"></use></svg>
                                تحلیل مشتریان
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.bi.rfm') }}" @if (request()->routeIs('crm.bi.rfm')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#pie-chart"></use></svg>
                                RFM و تحلیل فصلی
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.bi.alerts') }}" @if (request()->routeIs('crm.bi.alerts')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#alert-triangle"></use></svg>
                                هشدارهای فروش
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.bi.campaigns') }}" @if (request()->routeIs('crm.bi.campaigns')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#megaphone"></use></svg>
                                کمپین فعال‌سازی
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.bi.ask') }}" @if (request()->routeIs('crm.bi.ask')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#file-text"></use></svg>
                                گزارش‌ساز فارسی
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.reports.index') }}" @if (request()->routeIs('crm.reports.*')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#file-text"></use></svg>
                                گزارش‌ساز سفارشی
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.bi.index') }}" @if (request()->routeIs('crm.bi.index', 'crm.performance.*')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#target"></use></svg>
                                عملکرد کارشناسان
                            </a>
                        </div>
                    </div>
                @endcan
                @if (auth()->user()->roles()->where('key', 'executive')->exists())
                    <div data-sub-group="settings" hidden>
                        <div class="crm-submenu-list">
                            <a class="crm-submenu-link" href="{{ route('crm.admin.settings.index') }}" @if (request()->routeIs('crm.admin.settings.*')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#building"></use></svg>
                                تنظیمات مجموعه
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.admin.users.index') }}" @if (request()->routeIs('crm.admin.users.*')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#users"></use></svg>
                                کاربران
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.admin.roles.index') }}" @if (request()->routeIs('crm.admin.roles.*')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#shield"></use></svg>
                                نقش‌ها و دسترسی‌ها
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.admin.api.index') }}" @if (request()->routeIs('crm.admin.api.*')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#api"></use></svg>
                                API و اتصال الماس
                            </a>
                            <a class="crm-submenu-link" href="{{ route('crm.activity-history.index') }}" @if (request()->routeIs('crm.activity-history.*')) aria-current="page" @endif>
                                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#history"></use></svg>
                                تاریخچهٔ فعالیت‌ها
                            </a>
                        </div>
                    </div>
                @endif
            @endauth

            <button type="button" class="crm-mobile-back" data-mobile-back>
                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#chevron-right"></use></svg>
                بازگشت به منو
            </button>
        </aside>
    </div>
@endsection
