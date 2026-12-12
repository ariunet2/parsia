<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | پارسیا پرو</title>
    <link rel="icon" type="image/png" href="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNgYAAAAAMAASsJTYQAAAAASUVORK5CYII=">
    <link rel="stylesheet" href="{{ asset('crm.css') }}">
</head>
<body>
    <header class="header">
        <a href="{{ route('crm.customers.index') }}">پارسیا پرو</a>
        @auth
            <form method="POST" action="{{ route('crm.logout') }}">
                @csrf
                <button type="submit">خروج</button>
            </form>
        @endauth
    </header>
    <main class="@yield('main-class')">
        @yield('content')
    </main>
</body>
</html>
