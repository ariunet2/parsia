@extends('crm.layout')

@use('App\Crm\Activity\ActivityTime')

@section('title', 'مدیریت کاربران')
@section('subtitle', 'حساب‌های کاربری و نقش‌های دسترسی را مدیریت کنید.')

@section('head')
    @parent
    <link rel="stylesheet" href="{{ asset('access-administration.css') }}">
@endsection

@section('content')
@php
    $d = fn ($n) => ActivityTime::toPersianDigits($n);
    $assignable = $roles->reject(fn ($role) => $role->key === 'executive');
    $form = old('_access_form');
    $mode = $editUser ? 'edit' : 'create';
    $editingId = $editUser?->id;
    $errorsOnEdit = $errors->any() && str_starts_with((string) $form, 'edit-');
    if ($errorsOnEdit && ! $editUser) {
        $editUser = \App\Models\User::query()->with('roles:id,key,name')->find((int) substr($form, 5));
        $mode = $editUser ? 'edit' : 'create';
    }
    $useOld = $errors->any() && ($mode === 'create' ? $form === 'create' : $form === 'edit-'.($editUser?->id));
    $isExecutive = $editUser?->roles->contains('key', 'executive');
    $selectedRoleIds = array_map('strval', $useOld ? (array) old('role_ids', []) : ($editUser?->roles->pluck('id')->all() ?? []));
    $self = auth()->user();
@endphp
<div class="access-admin">
@include('crm.administration.navigation', ['current' => 'users'])

@if (session('status'))
    <div class="notice" role="status">{{ session('status') }}</div>
@endif

@if ($errors->any())
    <div class="errors" role="alert" aria-labelledby="administration-errors-title">
        <p id="administration-errors-title">لطفاً خطاهای زیر را بررسی کنید:</p>
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="crm-stats crm-perf-stats">
    <div class="crm-stat"><div class="crm-stat-top"><span class="crm-stat-label">همه‌ی کاربران</span></div><div class="crm-stat-value">{{ $d($stats['total']) }}</div></div>
    <div class="crm-stat"><div class="crm-stat-top"><span class="crm-stat-label">فعال</span></div><div class="crm-stat-value">{{ $d($stats['active']) }}</div></div>
    <div class="crm-stat crm-perf-stat-danger"><div class="crm-stat-top"><span class="crm-stat-label">غیرفعال</span></div><div class="crm-stat-value">{{ $d($stats['disabled']) }}</div></div>
</div>

<div class="crm-perf-layout crm-camp-layout crm-usr-layout">
    <div class="crm-card" aria-labelledby="users-list-title">
        <div class="crm-card-head">
            <h2 class="crm-card-title" id="users-list-title">فهرست کاربران <span class="crm-page-sub">({{ $d($users->total()) }})</span></h2>
            <form method="get" action="{{ route('crm.admin.users.index') }}" class="crm-perf-filter" id="user-search-form" role="search" aria-label="جست‌وجوی کاربران">
                <input class="crm-input" id="user-search" type="search" name="q" value="{{ $search }}" placeholder="نام یا شماره تماس" aria-label="جست‌وجوی کاربران">
                <select class="crm-select" name="status" aria-label="وضعیت">
                    @foreach (['all' => 'همه‌ی وضعیت‌ها', 'active' => 'فعال', 'disabled' => 'غیرفعال'] as $k => $label)
                        <option value="{{ $k }}" @selected($status === $k)>{{ $label }}</option>
                    @endforeach
                </select>
                <select class="crm-select" name="role" aria-label="نقش">
                    <option value="">همه‌ی نقش‌ها</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}" @selected((string) $roleFilter === (string) $role->id)>{{ $role->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="crm-btn crm-btn-primary crm-btn-sm">اعمال</button>
                @if ($search !== '' || $status !== 'all' || $roleFilter)
                    <a class="crm-btn crm-btn-ghost crm-btn-sm" href="{{ route('crm.admin.users.index') }}">حذف</a>
                @endif
            </form>
        </div>

        @if ($users->isEmpty())
            <div class="crm-empty"><strong>{{ $search === '' && $status === 'all' && ! $roleFilter ? 'هنوز کاربری ثبت نشده است.' : 'کاربری با این فیلتر پیدا نشد.' }}</strong></div>
        @else
            <div class="crm-table-wrap">
                <table class="crm-table crm-perf-table">
                    <thead><tr><th>کاربر</th><th>شماره تماس</th><th>نقش‌ها</th><th>وضعیت</th><th class="crm-alert-col-actions">عملیات</th></tr></thead>
                    <tbody>
                        @foreach ($users as $user)
                            @php
                                $rowExecutive = $user->roles->contains('key', 'executive');
                                $canDisable = ! $rowExecutive && ! $user->disabled_at && ! $self->is($user);
                            @endphp
                            <tr @if ($editUser && $editUser->id === $user->id) class="crm-usr-active" @endif>
                                <td><div class="crm-perf-user"><span class="crm-avatar" aria-hidden="true">{{ mb_substr($user->name, 0, 1) }}</span><strong>{{ $user->name }}</strong></div></td>
                                <td class="crm-nowrap"><bdi>{{ $user->phone }}</bdi></td>
                                <td>
                                    @foreach ($user->roles as $role)
                                        <span class="crm-badge {{ $role->key === 'executive' ? 'crm-badge-info' : '' }}">{{ $role->name }}</span>
                                    @endforeach
                                </td>
                                <td><span class="crm-badge {{ $user->disabled_at ? 'crm-badge-danger' : 'crm-badge-success' }}">{{ $user->disabled_at ? 'غیرفعال' : 'فعال' }}</span></td>
                                <td class="crm-alert-col-actions">
                                    <div class="crm-alert-actions">
                                        <a class="crm-btn crm-btn-sm crm-btn-soft" href="{{ request()->fullUrlWithQuery(['edit' => $user->id]) }}">ویرایش</a>
                                        @if ($canDisable)
                                            <form method="post" action="{{ route('crm.admin.users.disable', $user) }}" onsubmit="return confirm('این کاربر غیرفعال شود؟')">
                                                @csrf
                                                @method('PATCH')
                                                <button class="crm-btn crm-btn-sm crm-btn-ghost" type="submit">غیرفعال‌کردن</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($users->hasPages())
                @php
                    $last = $users->lastPage();
                    $cur = $users->currentPage();
                    $pages = collect([1, $last])->merge(range(max(1, $cur - 2), min($last, $cur + 2)))->unique()->sort()->values();
                @endphp
                <nav class="crm-pagination" aria-label="صفحه‌های کاربران">
                    <span>صفحهٔ {{ $d($cur) }} از {{ $d($last) }}</span>
                    <div class="crm-pagination-links">
                        @if ($users->previousPageUrl())<a class="crm-page-link" href="{{ $users->previousPageUrl() }}">قبلی</a>@else<span class="crm-page-link is-disabled">قبلی</span>@endif
                        @foreach ($pages as $i => $n)
                            @if ($i > 0 && $n - $pages[$i - 1] > 1)<span class="crm-page-gap">…</span>@endif
                            <a class="crm-page-link {{ $n === $cur ? 'is-active' : '' }}" href="{{ $users->url($n) }}" @if ($n === $cur) aria-current="page" @endif>{{ $d($n) }}</a>
                        @endforeach
                        @if ($users->nextPageUrl())<a class="crm-page-link" href="{{ $users->nextPageUrl() }}">بعدی</a>@else<span class="crm-page-link is-disabled">بعدی</span>@endif
                    </div>
                </nav>
            @endif
        @endif
    </div>

    <aside class="crm-perf-side">
        <div class="crm-card">
            <div class="crm-card-head">
                <h2 class="crm-card-title">{{ $mode === 'edit' ? 'ویرایش: '.$editUser->name : 'افزودن کاربر' }}</h2>
                @if ($mode === 'edit')
                    <a class="crm-btn crm-btn-sm crm-btn-ghost" href="{{ route('crm.admin.users.index', array_filter(['q' => $search, 'status' => $status !== 'all' ? $status : null, 'role' => $roleFilter])) }}">+ کاربر جدید</a>
                @endif
            </div>
            <form class="crm-card-body crm-form-stack" method="post" action="{{ $mode === 'edit' ? route('crm.admin.users.update', $editUser) : route('crm.admin.users.store') }}">
                @csrf
                @if ($mode === 'edit') @method('PATCH') @endif
                <input type="hidden" name="_access_form" value="{{ $mode === 'edit' ? 'edit-'.$editUser->id : 'create' }}">
                <div class="crm-field">
                    <label class="crm-label" for="u-name">نام</label>
                    <input class="crm-input" id="u-name" name="name" value="{{ $useOld ? old('name') : ($editUser?->name) }}" autocomplete="name" required>
                </div>
                <div class="crm-field">
                    <label class="crm-label" for="u-phone">شماره تماس</label>
                    <input class="crm-input" id="u-phone" type="tel" inputmode="tel" dir="ltr" name="phone" value="{{ $useOld ? old('phone') : ($editUser?->phone) }}" autocomplete="tel-national" required>
                </div>
                <div class="crm-field">
                    <label class="crm-label" for="u-pass">{{ $mode === 'edit' ? 'گذرواژهٔ تازه' : 'گذرواژه' }} @if ($mode === 'edit')<span class="crm-field-hint">(اختیاری)</span>@endif</label>
                    <input class="crm-input" id="u-pass" type="password" name="password" autocomplete="new-password" @if ($mode === 'create') required @endif>
                </div>
                <fieldset class="crm-camp-box">
                    <legend>نقش‌ها</legend>
                    @if ($mode === 'edit' && $isExecutive)
                        @foreach ($editUser->roles as $role)
                            <input type="hidden" name="role_ids[]" value="{{ $role->id }}">
                            <span class="crm-badge">{{ $role->name }} <span class="muted">({{ $role->key }})</span></span>
                        @endforeach
                        <p class="crm-field-hint">نقش‌های این حساب اجرایی از این صفحه قابل تغییر نیستند.</p>
                    @else
                        @foreach ($assignable as $role)
                            <label class="crm-sr-check">
                                <input type="checkbox" name="role_ids[]" value="{{ $role->id }}" @checked(in_array((string) $role->id, $selectedRoleIds, true))>
                                <span>{{ $role->name }} <span class="crm-field-hint">({{ $role->key }})</span></span>
                            </label>
                        @endforeach
                    @endif
                </fieldset>
                <button class="crm-btn crm-btn-primary" type="submit">{{ $mode === 'edit' ? 'ذخیرهٔ تغییرات' : 'ایجاد کاربر' }}</button>
            </form>
        </div>
    </aside>
</div>
</div>
@endsection
