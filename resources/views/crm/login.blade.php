<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#23451A">

    <title>ورود به CRM | پارسیا پرو</title>

    @vite('resources/css/app.css')
</head>
<body class="min-h-dvh bg-crm-bg font-sans text-crm-text antialiased">
    <main class="grid min-h-dvh lg:grid-cols-[minmax(0,1.08fr)_minmax(0,0.92fr)]">
        <aside
            aria-labelledby="crm-brand-title"
            class="relative isolate flex items-center justify-center overflow-hidden bg-crm-dark px-5 py-5 text-crm-surface sm:px-8 lg:order-last lg:px-12 lg:py-12"
        >
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_28%_22%,var(--crm-teal)_0%,transparent_64%)] opacity-75"
            ></div>

            <div class="flex items-center gap-3 lg:flex-col lg:gap-0 lg:text-center">
                <div
                    aria-hidden="true"
                    class="grid size-12 shrink-0 place-items-center rounded-2xl border border-crm-beige/50 bg-crm-surface/5 text-crm-beige lg:size-28 lg:rounded-[2rem]"
                >
                    <svg viewBox="0 0 96 96" fill="currentColor" class="size-7 lg:size-16">
                        <path d="M23 18h39c17 0 27 10 27 25 0 16-11 26-28 26H45v-17h15c7 0 11-3 11-9s-4-9-11-9H40v40c0 11-7 18-18 18V18Z"/>
                    </svg>
                </div>

                <div>
                    <p id="crm-brand-title" class="text-xl font-black lg:mt-7 lg:text-5xl">
                        پارسیا پرو
                    </p>
                    <p class="mt-1 text-xs text-crm-beige lg:mt-3 lg:text-base">
                        مدیریت ارتباط با مشتریان
                    </p>
                </div>
            </div>

            <svg
                class="pointer-events-none absolute inset-x-0 bottom-0 -z-10 hidden h-1/3 w-full lg:block"
                viewBox="0 0 560 230"
                preserveAspectRatio="none"
                aria-hidden="true"
                fill="none"
            >
                <path
                    class="stroke-crm-brand/65"
                    d="M-20 38h70c52 0 75 16 108 49l78 77c24 24 48 34 88 34h260"
                    stroke-width="2"
                    vector-effect="non-scaling-stroke"
                />
                <path
                    class="stroke-crm-beige/35"
                    d="M-20 112h275c45 0 67 13 97 43l73 73"
                    stroke-width="2"
                    vector-effect="non-scaling-stroke"
                />
            </svg>
        </aside>

        <section
            aria-labelledby="crm-login-heading"
            class="grid min-w-0 place-items-center px-4 py-8 sm:px-8 sm:py-12 lg:px-12"
        >
            <div class="w-full max-w-md rounded-[1.75rem] border border-crm-border bg-crm-surface p-6 shadow-[0_20px_65px_-28px_var(--crm-teal-dark)] sm:p-9">
                <div
                    aria-hidden="true"
                    class="grid size-12 place-items-center rounded-2xl bg-crm-soft text-crm-dark"
                >
                    <svg viewBox="0 0 32 32" fill="none" class="size-7">
                        <circle cx="16" cy="10" r="5" stroke="currentColor" stroke-width="2.2"/>
                        <path d="M5 27v-2.4A7.6 7.6 0 0 1 12.6 17h6.8a7.6 7.6 0 0 1 7.6 7.6V27H5Z" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round"/>
                    </svg>
                </div>

                <h1 id="crm-login-heading" class="mt-4 text-2xl font-black text-crm-dark sm:text-3xl">
                    ورود به <bdi dir="ltr">CRM</bdi>
                </h1>

                @if ($errors->any())
                    <ul
                        id="login-errors"
                        role="alert"
                        class="mt-5 list-disc rounded-xl border border-crm-danger/25 bg-crm-danger-soft py-3 ps-8 pe-4 text-sm leading-6 text-crm-danger"
                    >
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif

                <form
                    class="mt-7 grid gap-5"
                    method="POST"
                    action="{{ route('crm.login.store') }}"
                >
                    @csrf

                    <div class="grid gap-2">
                        <label for="login" class="text-sm font-bold">
                            نام کاربری یا ایمیل
                        </label>

                        <div class="relative">
                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                aria-hidden="true"
                                class="pointer-events-none absolute top-1/2 start-4 size-5 -translate-y-1/2 text-crm-muted"
                            >
                                <circle cx="12" cy="8" r="3.5" stroke="currentColor" stroke-width="1.8"/>
                                <path d="M4.5 20v-1.5a6 6 0 0 1 6-6h3a6 6 0 0 1 6 6V20h-15Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                            </svg>

                            <input
                                id="login"
                                name="login"
                                type="text"
                                dir="auto"
                                autocomplete="username"
                                autocapitalize="none"
                                spellcheck="false"
                                value="{{ old('login') }}"
                                required
                                @error('login')
                                    aria-invalid="true"
                                    aria-describedby="login-errors"
                                @enderror
                                class="min-h-13 w-full rounded-xl border border-crm-field bg-crm-surface py-3 pr-12 pl-4 text-base text-crm-text transition-colors focus-visible:border-crm-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-crm-primary aria-invalid:border-crm-danger"
                            >
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <label for="password" class="text-sm font-bold">
                            رمز عبور
                        </label>

                        <div class="relative">
                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                aria-hidden="true"
                                class="pointer-events-none absolute top-1/2 start-4 size-5 -translate-y-1/2 text-crm-muted"
                            >
                                <rect x="5" y="10" width="14" height="11" rx="2" stroke="currentColor" stroke-width="1.8"/>
                                <path d="M8 10V7a4 4 0 1 1 8 0v3m-4 4v3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                            </svg>

                            <input
                                id="password"
                                name="password"
                                type="password"
                                dir="ltr"
                                autocomplete="current-password"
                                required
                                @error('password')
                                    aria-invalid="true"
                                    aria-describedby="login-errors"
                                @enderror
                                class="min-h-13 w-full rounded-xl border border-crm-field bg-crm-surface py-3 pr-12 pl-4 text-base text-crm-text transition-colors focus-visible:border-crm-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-crm-primary aria-invalid:border-crm-danger"
                            >
                        </div>
                    </div>

                    <button
                        type="submit"
                        class="mt-1 inline-flex min-h-13 w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-crm-primary px-4 py-3 font-extrabold text-crm-surface transition-colors hover:bg-crm-hover focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-crm-primary"
                    >
                        ورود
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="size-5">
                            <path d="M19 12H5m0 0 6 6m-6-6 6-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                </form>
            </div>
        </section>
    </main>
</body>
</html>