@extends('crm.layout')

@section('head')
    @parent
    <link rel="stylesheet" href="{{ asset('crm-api-administration.css') }}">
@endsection

@section('title', 'مدیریت API')

@section('content')
    <div class="page-heading">
        <h1>مدیریت API</h1>
        <p>اتصال به الماس و دسترسی برنامه‌ها به API مشتریان را مدیریت کنید.</p>
    </div>

    @if (session('status'))
        <p role="status">{{ session('status') }}</p>
    @endif

    <div class="api-admin">
    <section class="panel api-admin__section" aria-labelledby="almas-title">
        <header class="api-admin__heading">
            <div>
                <h2 id="almas-title">اتصال به الماس</h2>
                <p>دریافت موجودی کالا از سرور الماس در شبکهٔ داخلی</p>
            </div>
            <span class="api-admin__status">{{ $almasLastSuccess ? 'دریافت موفق ثبت شده' : 'در انتظار اولین دریافت موفق' }}</span>
        </header>

        <form method="post" action="{{ route('crm.admin.api.almas.update') }}">
            @csrf
            @method('PATCH')
            <div class="api-admin__fields">
                <div class="api-admin__wide">
                    <label for="almas-url">نشانی پایهٔ سرور</label>
                    <input id="almas-url" type="url" dir="ltr" name="server_url" value="{{ old('server_url', $almasSettings['server_url']) }}" placeholder="http://localhost:8089" required aria-describedby="almas-url-help">
                    <small id="almas-url-help">نشانی مجاز سرور را بدون مسیر دریافت وارد کنید.</small>
                    @error('server_url') <p class="api-admin__error" role="alert">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="almas-interval">بازهٔ همگام‌سازی به دقیقه</label>
                    <input id="almas-interval" type="number" inputmode="numeric" name="sync_interval_minutes" min="1" max="1440" value="{{ old('sync_interval_minutes', $almasSettings['sync_interval_minutes']) }}" required>
                    @error('sync_interval_minutes') <p class="api-admin__error" role="alert">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="almas-auth">روش احراز هویت</label>
                    <select id="almas-auth" name="auth_type">
                        <option value="none" @selected(old('auth_type', $almasSettings['auth_type']) === 'none')>بدون احراز هویت</option>
                        <option value="basic" @selected(old('auth_type', $almasSettings['auth_type']) === 'basic')>نام کاربری و رمز (Basic)</option>
                        <option value="bearer" @selected(old('auth_type', $almasSettings['auth_type']) === 'bearer')>توکن (Bearer)</option>
                    </select>
                    @error('auth_type') <p class="api-admin__error" role="alert">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="almas-user">نام کاربری برای Basic</label>
                    <input id="almas-user" dir="ltr" name="auth_username" value="{{ old('auth_username', $almasSettings['auth_username']) }}" autocomplete="off">
                    @error('auth_username') <p class="api-admin__error" role="alert">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="almas-secret">رمز یا توکن</label>
                    <input id="almas-secret" type="password" dir="ltr" name="auth_secret" autocomplete="new-password" aria-describedby="almas-secret-help">
                    <small id="almas-secret-help">{{ $almasSettings['has_secret'] ? 'برای حفظ اعتبارنامهٔ فعلی، این فیلد را خالی بگذارید.' : 'ارسال رمز یا توکن به نشانی HTTPS نیاز دارد.' }}</small>
                    @error('auth_secret') <p class="api-admin__error" role="alert">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="api-admin__actions"><button type="submit">ذخیرهٔ تنظیمات</button></div>
        </form>
    </section>

    <section class="panel api-admin__section" aria-labelledby="almas-runs-title">
        <header class="api-admin__heading">
            <div>
                <h2 id="almas-runs-title">سوابق دریافت</h2>
                <p>آخرین دریافت موفق <strong>{{ $almasLastSuccess ? \App\Crm\Activity\ActivityTime::format($almasLastSuccess->finished_at) : 'ثبت نشده' }}</strong></p>
            </div>
            <form method="post" action="{{ route('crm.admin.api.almas.sync') }}">
                @csrf
                <button type="submit" @disabled(! $almasSettings['server_url_configured'])>{{ $almasRuns->first()?->failure_code ? 'تلاش مجدد' : 'دریافت دستی' }}</button>
            </form>
        </header>
        @unless ($almasSettings['server_url_configured'])
            <p class="api-admin__empty">برای شروع، تنظیمات اتصال را ذخیره کنید.</p>
        @endunless
        @if ($almasErrors['sync'] ?? null)
            <p class="api-admin__error" role="alert">{{ $almasErrors['sync'] }}</p>
        @endif
        @if ($almasRuns->isEmpty())
            <p class="api-admin__empty">هنوز گزارشی از دریافت موجودی ثبت نشده است.</p>
        @else
            <ul class="api-admin__runs">
                @foreach ($almasRuns as $run)
                    <li>
                        <time datetime="{{ $run->started_at->toIso8601String() }}">{{ \App\Crm\Activity\ActivityTime::format($run->started_at) }}</time>
                        @if ($run->failure_code)
                            <strong class="api-admin__error">ناموفق</strong>
                            <span>{{ $almasFailureCodes[$run->failure_code] ?? 'خطا در دریافت موجودی' }}</span>
                        @elseif ($run->finished_at)
                            <strong>موفق</strong>
                            <span>{{ $run->processed_count }} کالا</span>
                        @else
                            <strong>در حال دریافت</strong>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="panel api-admin__section" aria-labelledby="almas-commerce-runs-title">
        <header class="api-admin__heading">
            <div>
                <h2 id="almas-commerce-runs-title">سوابق دریافت تجاری</h2>
                <p>آخرین دریافت موفق تجاری <strong>{{ $almasCommerceLastSuccess ? \App\Crm\Activity\ActivityTime::format($almasCommerceLastSuccess->finished_at) : 'ثبت نشده' }}</strong></p>
            </div>
            <form method="post" action="{{ route('crm.admin.api.almas.commerce.sync') }}">
                @csrf
                <button type="submit" @disabled(! $almasSettings['server_url_configured'] || ! $almasCommerceViewsConfigured)>{{ $almasCommerceRuns->first()?->failure_code ? 'تلاش مجدد' : 'دریافت دستی' }}</button>
            </form>
        </header>
        @unless ($almasCommerceViewsConfigured)
            <p class="api-admin__empty">viewهای تجاری Almas در پیکربندی ثبت نشده‌اند؛ تا تأیید سند API الماس، گزارش‌ها با دادهٔ نمونهٔ فایل‌محور توسعه می‌یابند.</p>
        @endunless
        @if ($almasErrors['commerceSync'] ?? null)
            <p class="api-admin__error" role="alert">{{ $almasErrors['commerceSync'] }}</p>
        @endif
        @if ($almasCommerceRuns->isEmpty())
            <p class="api-admin__empty">هنوز گزارشی از دریافت تجاری ثبت نشده است.</p>
        @else
            <ul class="api-admin__runs">
                @foreach ($almasCommerceRuns as $run)
                    <li>
                        <time datetime="{{ $run->started_at->toIso8601String() }}">{{ \App\Crm\Activity\ActivityTime::format($run->started_at) }}</time>
                        @if ($run->failure_code)
                            <strong class="api-admin__error">ناموفق</strong>
                            <span>{{ $almasFailureCodes[$run->failure_code] ?? 'خطا در دریافت تجاری' }}</span>
                        @elseif ($run->finished_at)
                            <strong>موفق</strong>
                            <span>{{ $run->processed_count }} رکورد</span>
                        @else
                            <strong>در حال دریافت</strong>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="panel api-admin__section" aria-labelledby="customer-api-title">
        <header class="api-admin__heading">
            <div>
                <h2 id="customer-api-title">API مشتریان</h2>
                <p>در حالت فعال، نقش و محدودهٔ مشتری هر کاربر اعمال می‌شود.</p>
            </div>
        </header>
        <form method="post" action="{{ route('crm.admin.api.update') }}">
            @csrf
            @method('PATCH')
            <label for="crm-api-enabled">وضعیت API مشتریان</label>
            <select id="crm-api-enabled" name="enabled">
                <option value="1" @selected((string) old('enabled', (int) $enabled) === '1')>فعال</option>
                <option value="0" @selected((string) old('enabled', (int) $enabled) === '0')>غیرفعال</option>
            </select>
            @error('enabled')
                <p role="alert">وضعیت API را از گزینه‌های موجود انتخاب کنید.</p>
            @enderror
            <button type="submit">ذخیرهٔ وضعیت</button>
        </form>
    </section>
    </div>
@endsection
