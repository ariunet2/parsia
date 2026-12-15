@extends('crm.layout')

@section('title', 'مدیریت کاربران')

@section('head')
    @parent
    <link rel="stylesheet" href="{{ asset('access-administration.css') }}">
@endsection

@section('content')
<div class="access-admin">
<section class="page-heading">
    <div>
        <p class="eyebrow">مدیریت دسترسی</p>
        <h1>کاربران</h1>
        <p class="muted">حساب‌های کاربری و نقش‌های دسترسی را مدیریت کنید.</p>
    </div>
</section>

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

<details class="access-item access-create" @if ($errors->any() && old('_access_form') === 'create') open @endif>
    <summary><strong>افزودن کاربر</strong></summary>
    <div class="access-body">
        <form method="post" action="{{ route('crm.admin.users.store') }}">
            @csrf
            <input type="hidden" name="_access_form" value="create">
            <div class="form-grid">
                <label class="field">
                    <span>نام</span>
                    <input name="name" value="{{ (old('_access_form') === 'create' ? old('name') : null) }}" autocomplete="name" required>
                </label>
                <label class="field">
                    <span>شماره تماس</span>
                    <input type="tel" inputmode="tel" dir="ltr" name="phone" value="{{ (old('_access_form') === 'create' ? old('phone') : null) }}" autocomplete="tel-national" required>
                </label>
                <label class="field">
                    <span>گذرواژه</span>
                    <input type="password" name="password" autocomplete="new-password" required>
                </label>
                <fieldset class="fieldset field--full">
                    <legend>نقش‌ها</legend>
                    <div class="choice-row">
                        @foreach ($roles->reject(fn ($role) => $role->key === 'executive') as $role)
                            <label class="choice">
                                <input type="checkbox" name="role_ids[]" value="{{ $role->id }}" @checked(in_array((string) $role->id, array_map('strval', (old('_access_form') === 'create' ? (array) old('role_ids', []) : [])), true))>
                                <span>{{ $role->name }} <span class="muted">({{ $role->key }})</span></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </div>
            <div class="form-actions">
                <button class="button" type="submit">ایجاد کاربر</button>
            </div>
        </form>
    </div>
</details>

<section class="panel" aria-labelledby="users-list-title">
    <div class="panel__header">
        <div>
            <h2 id="users-list-title">فهرست کاربران</h2>
            <p class="muted">{{ $users->count() }} کاربر</p>
        </div>
    </div>
    <x-search
        :action="route('crm.admin.users.index')"
        :clear-url="route('crm.admin.users.index')"
        id="user-search"
        label="جست‌وجوی کاربران"
        placeholder="نام یا شماره تماس"
        :value="$search"
    />

    @forelse ($users as $user)
        @php($isExecutive = $user->roles->contains('key', 'executive'))
        @php($editing = $errors->any() && old('_access_form') === 'edit-'.$user->id)
        <details class="access-item" @if ($editing) open @endif>
            <summary>
                <span class="access-identity">
                    <strong>{{ $user->name }}</strong>
                    <small><bdi>{{ $user->phone }}</bdi></small>
                </span>
                <span class="access-meta">
                    <span class="badge" @if (! $user->disabled_at) data-active @endif>{{ $user->disabled_at ? 'غیرفعال' : 'فعال' }}</span>
                    <small>{{ $user->roles->pluck('name')->implode('، ') }}</small>
                </span>
            </summary>
            <div class="access-body">
                <form method="post" action="{{ route('crm.admin.users.update', $user) }}">
                    @csrf
                    @method('PATCH')
                        <input type="hidden" name="_access_form" value="edit-{{ $user->id }}">
                    <div class="form-grid">
                        <label class="field">
                            <span>نام</span>
                            <input name="name" value="{{ ($editing ? old('name', $user->name) : $user->name) }}" autocomplete="name" required>
                        </label>
                        <label class="field">
                            <span>شماره تماس</span>
                            <input type="tel" inputmode="tel" dir="ltr" name="phone" value="{{ ($editing ? old('phone', $user->phone) : $user->phone) }}" autocomplete="tel-national" required>
                        </label>
                        <label class="field">
                            <span>گذرواژهٔ تازه <span class="muted">(اختیاری)</span></span>
                            <input type="password" name="password" autocomplete="new-password">
                        </label>
                        <fieldset class="fieldset field--full">
                            <legend>نقش‌ها</legend>
                            <div class="choice-row">
                                @if ($isExecutive)
                                    @foreach ($user->roles as $role)
                                        <input type="hidden" name="role_ids[]" value="{{ $role->id }}">
                                    @endforeach
                                    <p class="hint">نقش‌های این حساب اجرایی از این صفحه قابل تغییر نیستند.</p>
                                    @foreach ($user->roles as $role)
                                        <span class="badge">{{ $role->name }} <span class="muted">({{ $role->key }})</span></span>
                                    @endforeach
                                @else
                                    @php($selectedRoleIds = array_map('strval', ($editing ? (array) old('role_ids', []) : $user->roles->pluck('id')->all())))
                                    @foreach ($roles->reject(fn ($role) => $role->key === 'executive') as $role)
                                        <label class="choice">
                                            <input type="checkbox" name="role_ids[]" value="{{ $role->id }}" @checked(in_array((string) $role->id, $selectedRoleIds, true))>
                                            <span>{{ $role->name }} <span class="muted">({{ $role->key }})</span></span>
                                        </label>
                                    @endforeach
                                @endif
                            </div>
                        </fieldset>
                    </div>
                    <div class="form-actions">
                        <button class="button" type="submit">ذخیرهٔ تغییرات</button>
                        @if (! $isExecutive && ! $user->disabled_at && ! auth()->user()->is($user))
                            <button class="button button--quiet" type="submit" form="disable-user-{{ $user->id }}">غیرفعال‌کردن</button>
                        @endif
                    </div>
                </form>
                @if (! $isExecutive && ! $user->disabled_at && ! auth()->user()->is($user))
                    <form id="disable-user-{{ $user->id }}" method="post" action="{{ route('crm.admin.users.disable', $user) }}" hidden>
                        @csrf
                        @method('PATCH')
                    </form>
                @endif
            </div>
        </details>
    @empty
        <p class="muted">{{ $search === '' ? 'هنوز کاربری ثبت نشده است.' : 'کاربری با این عبارت پیدا نشد.' }}</p>
    @endforelse

    @if (method_exists($users, 'links'))
        <div class="pagination">{{ $users->links() }}</div>
    @endif
</section>
</div>
@endsection
