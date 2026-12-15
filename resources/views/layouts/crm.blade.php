<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>@yield('title', 'پارسیا پرو')</title>

    @vite('resources/css/app.css')
</head>
<body class="crm-layout">
    <aside class="crm-sidebar">
        <div class="crm-brand">پارسیا پرو</div>

        <nav class="crm-nav" aria-label="منوی CRM">
            <a
                class="crm-nav-link"
                href="{{ route('crm.dashboard') }}"
                @if (request()->routeIs('crm.dashboard')) aria-current="page" @endif
            >
                داشبورد فروش
            </a>
            <a class="crm-nav-link" href="{{ route('crm.customers.index') }}">
                مشتریان
            </a>
        </nav>
    </aside>

    <main class="crm-main">
        <header class="crm-header">
            <h1>@yield('heading')</h1>
            @auth
                <form method="POST" action="{{ route('crm.logout') }}">
                @csrf

                <button type="submit" class="crm-logout">
                خروج
                </button>
                </form>
            @endauth
        </header>

        @yield('content')
    </main>
</body>
</html>
