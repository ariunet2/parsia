@extends('crm.layout')

@section('title', 'مدیریت نقش‌ها')

@section('head')
    @parent
    <link rel="stylesheet" href="{{ asset('access-administration.css') }}">
@endsection

@section('content')
<div class="access-admin">
<section class="page-heading">
    <div>
        <p class="eyebrow">مدیریت دسترسی</p>
        <h1>نقش‌ها و مجوزها</h1>
        <p class="muted">مجوزهای نقش‌های داخلی فقط‌خواندنی هستند؛ نقش‌های سفارشی را می‌توانید ویرایش کنید.</p>
    </div>
</section>

@include('crm.administration.navigation', ['current' => 'roles'])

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
    <summary><strong>ساخت نقش اختصاصی</strong></summary>
    <div class="access-body">
        <form method="post" action="{{ route('crm.admin.roles.store') }}">
            @csrf
            <input type="hidden" name="_access_form" value="create">
            <div class="form-grid">
                <label class="field field--full">
                    <span>نام نقش</span>
                    <input name="name" value="{{ (old('_access_form') === 'create' ? old('name') : null) }}" maxlength="100" required>
                </label>
                @foreach ($permissions as $category => $categoryPermissions)
                    <fieldset class="fieldset field--full">
                        <legend>{{ $category }}</legend>
                        <div class="choice-row">
                            @foreach ($categoryPermissions as $permission)
                                <label class="choice">
                                    <input type="checkbox" name="permission_ids[]" value="{{ $permission->id }}" @checked(in_array((string) $permission->id, array_map('strval', (old('_access_form') === 'create' ? (array) old('permission_ids', []) : [])), true))>
                                    <span>{{ $permissionLabels[$permission->key] ?? $permission->key }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>
            <div class="form-actions">
                <button class="button" type="submit">ایجاد نقش</button>
            </div>
        </form>
    </div>
</details>

@if ($salesManager)
    @php
        $salesPermissionKeys = $salesManager->permissions->pluck('key');
    @endphp
    <section class="panel" aria-labelledby="sales-financial-title">
        <div class="panel__header">
            <div>
                <h2 id="sales-financial-title">دسترسی مالی مدیر فروش</h2>
                <p class="muted">نمایش بهای خرید و سود را مستقل از مجوزهای دیگر تنظیم کنید.</p>
            </div>
            <span class="badge">sales_manager</span>
        </div>
        <form method="post" action="{{ route('crm.admin.roles.sales-financial') }}">
            @csrf
            @method('PATCH')
            <div class="choice-row">
                <label class="choice">
                    <input type="checkbox" name="purchase_cost" value="1" @checked(old('purchase_cost', $salesPermissionKeys->contains('crm.sales.fields.purchase_cost.view')))
                    >
                    <span>{{ $permissionLabels['crm.sales.fields.purchase_cost.view'] }}</span>
                </label>
                <label class="choice">
                    <input type="checkbox" name="profit" value="1" @checked(old('profit', $salesPermissionKeys->contains('crm.sales.fields.profit.view')))
                    >
                    <span>{{ $permissionLabels['crm.sales.fields.profit.view'] }}</span>
                </label>
                <label class="choice">
                    <input type="checkbox" name="balance" value="1" @checked(old('balance', $salesPermissionKeys->contains('crm.sales.fields.balance.view')))
                    >
                    <span>{{ $permissionLabels['crm.sales.fields.balance.view'] ?? 'crm.sales.fields.balance.view' }}</span>
                </label>
            </div>
            <div class="form-actions">
                <button class="button" type="submit">ذخیرهٔ دسترسی مالی</button>
            </div>
        </form>
    </section>
@endif

<section class="panel" aria-labelledby="roles-list-title">
    <div class="panel__header">
        <div>
            <h2 id="roles-list-title">فهرست نقش‌ها</h2>
            <p class="muted">مجوزها با کلید فنی و عنوان قابل‌خواندن نمایش داده می‌شوند.</p>
        </div>
    </div>
    @forelse ($roles as $role)
        @php($isCustomRole = str_starts_with($role->key, 'custom_'))
        @php($editing = $errors->any() && old('_access_form') === 'edit-'.$role->id)
        <details class="access-item" @if ($editing) open @endif>
            <summary>
                <span class="access-identity">
                    <strong>{{ $role->name }}</strong>
                    <small><bdi>{{ $role->key }}</bdi></small>
                </span>
                <span class="access-meta">
                    <span class="badge">{{ $isCustomRole ? 'اختصاصی' : 'پیش‌فرض و محافظت‌شده' }}</span>
                    <small>{{ $role->permissions->count() }} مجوز</small>
                </span>
            </summary>
            <div class="access-body">
                @if ($isCustomRole)
                    <form method="post" action="{{ route('crm.admin.roles.update', $role) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="_access_form" value="edit-{{ $role->id }}">
                        <div class="form-grid">
                            <label class="field field--full">
                                <span>نام نقش</span>
                                <input name="name" value="{{ ($editing ? old('name', $role->name) : $role->name) }}" maxlength="100" required>
                            </label>
                            @foreach ($permissions as $category => $categoryPermissions)
                                @php($selectedPermissionIds = array_map('strval', ($editing ? (array) old('permission_ids', []) : $role->permissions->pluck('id')->all())))
                                <fieldset class="fieldset field--full">
                                    <legend>{{ $category }}</legend>
                                    <div class="choice-row">
                                        @foreach ($categoryPermissions as $permission)
                                            <label class="choice">
                                                <input type="checkbox" name="permission_ids[]" value="{{ $permission->id }}" @checked(in_array((string) $permission->id, $selectedPermissionIds, true))>
                                                <span>{{ $permissionLabels[$permission->key] ?? $permission->key }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>
                            @endforeach
                        </div>
                        <div class="form-actions">
                            <button class="button" type="submit">ذخیرهٔ نقش</button>
                        </div>
                    </form>
                @else
                    @forelse ($permissions as $category => $categoryPermissions)
                        @php($roleCategoryPermissions = $role->permissions->whereIn('id', $categoryPermissions->pluck('id')))
                        @if ($roleCategoryPermissions->isNotEmpty())
                            <section class="fieldset" aria-label="{{ $category }}">
                                <h4>{{ $category }}</h4>
                                <ul>
                                    @foreach ($roleCategoryPermissions as $permission)
                                        <li>{{ $permissionLabels[$permission->key] ?? $permission->key }}</li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif
                    @empty
                        <p class="muted">برای این نقش مجوزی تعریف نشده است.</p>
                    @endforelse
                    @if ($role->permissions->isEmpty())
                        <p class="muted">برای این نقش مجوزی تعریف نشده است.</p>
                    @endif
                @endif
            </div>
        </details>
    @empty
        <p class="muted">هنوز نقشی تعریف نشده است.</p>
    @endforelse
</section>
</div>
@endsection
