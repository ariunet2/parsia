@extends('crm.layout')

@use('App\Crm\Activity\ActivityTime')

@section('title', 'مدیریت نقش‌ها')
@section('subtitle', 'مجوزهای نقش‌های داخلی فقط‌خواندنی هستند؛ نقش‌های سفارشی را می‌توانید ویرایش کنید.')

@section('head')
    @parent
    <link rel="stylesheet" href="{{ asset('access-administration.css') }}">
@endsection

@section('content')
@php
    $d = fn ($n) => ActivityTime::toPersianDigits($n);
    $isCustom = fn ($role) => str_starts_with($role->key, 'custom_');
    $form = old('_access_form');
    $mode = $creating ? 'create' : ($isCustom($selectedRole) ? 'edit' : 'view');
    $formId = $creating ? 'create' : 'edit-'.$selectedRole?->id;
    $useOld = $errors->any() && $form === $formId;
    $selectedPermissionIds = array_map('strval', $useOld ? (array) old('permission_ids', []) : ($creating ? [] : $selectedRole->permissions->pluck('id')->all()));
@endphp
<div class="access-admin">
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

<div class="crm-perf-layout crm-usr-layout crm-role-layout">
    <div class="crm-card">
        @if ($mode === 'view')
            <div class="crm-card-head">
                <h2 class="crm-card-title">{{ $selectedRole->name }} <span class="crm-badge">{{ $d($selectedRole->permissions->count()) }} مجوز</span></h2>
                <span class="crm-badge crm-badge-info">پیش‌فرض و محافظت‌شده — فقط‌خواندنی</span>
            </div>
            <div class="crm-card-body crm-role-grid">
                @php $any = false; @endphp
                @foreach ($permissions as $category => $categoryPermissions)
                    @php $rolePerms = $selectedRole->permissions->whereIn('id', $categoryPermissions->pluck('id')); @endphp
                    @if ($rolePerms->isNotEmpty())
                        @php $any = true; @endphp
                        <section class="crm-camp-box" aria-label="{{ $category }}">
                            <legend>{{ $category }}</legend>
                            <ul class="crm-role-list">
                                @foreach ($rolePerms as $permission)
                                    <li>{{ $permissionLabels[$permission->key] ?? $permission->key }}</li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                @endforeach
                @unless ($any)
                    <p class="crm-page-sub">برای این نقش مجوزی تعریف نشده است.</p>
                @endunless
            </div>
        @else
            <div class="crm-card-head">
                <h2 class="crm-card-title">{{ $mode === 'create' ? 'ساخت نقش اختصاصی' : 'ویرایش نقش: '.$selectedRole->name }}</h2>
                <input class="crm-input crm-role-search" id="perm-search" type="search" placeholder="جستجوی مجوز…" autocomplete="off" aria-label="جستجوی مجوز">
            </div>
            <form class="crm-card-body crm-form-stack" method="post" action="{{ $mode === 'create' ? route('crm.admin.roles.store') : route('crm.admin.roles.update', $selectedRole) }}">
                @csrf
                @if ($mode === 'edit') @method('PATCH') @endif
                <input type="hidden" name="_access_form" value="{{ $formId }}">
                <div class="crm-field">
                    <label class="crm-label" for="role-name">نام نقش</label>
                    <input class="crm-input" id="role-name" name="name" value="{{ $useOld ? old('name') : ($creating ? '' : $selectedRole->name) }}" maxlength="100" required>
                </div>
                <div class="crm-role-grid" id="perm-grid">
                    @foreach ($permissions as $category => $categoryPermissions)
                        <fieldset class="crm-camp-box" data-category>
                            <legend>{{ $category }}</legend>
                            <label class="crm-sr-check crm-role-all"><input type="checkbox" data-toggle-all><span>انتخاب همه</span></label>
                            @foreach ($categoryPermissions as $permission)
                                @php $label = $permissionLabels[$permission->key] ?? $permission->key; @endphp
                                <label class="crm-sr-check" data-perm="{{ mb_strtolower($label.' '.$permission->key) }}">
                                    <input type="checkbox" name="permission_ids[]" value="{{ $permission->id }}" @checked(in_array((string) $permission->id, $selectedPermissionIds, true))>
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endforeach
                </div>
                <div class="crm-actions">
                    <button class="crm-btn crm-btn-primary" type="submit">{{ $mode === 'create' ? 'ایجاد نقش' : 'ذخیرهٔ نقش' }}</button>
                    <span class="crm-field-hint">انتخاب‌شده: <strong id="perm-count">0</strong></span>
                </div>
            </form>
            <script>
                (function () {
                    var grid = document.getElementById('perm-grid');
                    var search = document.getElementById('perm-search');
                    var count = document.getElementById('perm-count');
                    var fa = '۰۱۲۳۴۵۶۷۸۹';
                    function d(n) { return String(n).replace(/\d/g, function (x) { return fa[x]; }); }
                    function sync() {
                        count.textContent = d(grid.querySelectorAll('input[name="permission_ids[]"]:checked').length);
                        grid.querySelectorAll('[data-category]').forEach(function (cat) {
                            var boxes = cat.querySelectorAll('input[name="permission_ids[]"]');
                            var on = cat.querySelectorAll('input[name="permission_ids[]"]:checked').length;
                            var all = cat.querySelector('[data-toggle-all]');
                            all.checked = boxes.length > 0 && on === boxes.length;
                            all.indeterminate = on > 0 && on < boxes.length;
                        });
                    }
                    grid.addEventListener('change', function (e) {
                        if (e.target.matches('[data-toggle-all]')) {
                            e.target.closest('[data-category]').querySelectorAll('input[name="permission_ids[]"]').forEach(function (b) {
                                if (b.closest('[data-perm]').style.display !== 'none') b.checked = e.target.checked;
                            });
                        }
                        sync();
                    });
                    search.addEventListener('input', function () {
                        var q = search.value.trim().toLowerCase();
                        grid.querySelectorAll('[data-category]').forEach(function (cat) {
                            var shown = 0;
                            cat.querySelectorAll('[data-perm]').forEach(function (row) {
                                var ok = q === '' || row.dataset.perm.indexOf(q) !== -1;
                                row.style.display = ok ? '' : 'none';
                                if (ok) shown++;
                            });
                            cat.style.display = shown ? '' : 'none';
                        });
                    });
                    sync();
                })();
            </script>
        @endif
    </div>

    <aside class="crm-perf-side">
        <div class="crm-card">
            <div class="crm-card-head">
                <h2 class="crm-card-title" id="roles-list-title">نقش‌ها <span class="crm-page-sub">({{ $d($roles->count()) }})</span></h2>
                <a class="crm-btn crm-btn-sm crm-btn-primary" href="{{ route('crm.admin.roles.index', ['new' => 1]) }}">+ نقش جدید</a>
            </div>
            @forelse ($roles as $role)
                <a class="crm-role-item {{ ! $creating && $selectedRole && $selectedRole->id === $role->id ? 'is-active' : '' }}" href="{{ route('crm.admin.roles.index', ['role' => $role->id]) }}">
                    <span class="crm-role-name"><strong>{{ $role->name }}</strong><small><bdi>{{ $role->key }}</bdi></small></span>
                    <span class="crm-role-meta">
                        <span class="crm-badge {{ $isCustom($role) ? 'crm-badge-success' : '' }}">{{ $isCustom($role) ? 'اختصاصی' : 'پیش‌فرض' }}</span>
                        <small>{{ $d($role->permissions->count()) }} مجوز • {{ $d($role->users_count) }} کاربر</small>
                    </span>
                </a>
            @empty
                <div class="crm-card-body"><span class="crm-page-sub">هنوز نقشی تعریف نشده است.</span></div>
            @endforelse
        </div>

        @if ($salesManager)
            @php $salesPermissionKeys = $salesManager->permissions->pluck('key'); @endphp
            <div class="crm-card">
                <div class="crm-card-head">
                    <h2 class="crm-card-title" id="sales-financial-title">دسترسی مالی مدیر فروش</h2>
                    <span class="crm-badge">sales_manager</span>
                </div>
                <form class="crm-card-body crm-form-stack" method="post" action="{{ route('crm.admin.roles.sales-financial') }}">
                    @csrf
                    @method('PATCH')
                    <span class="crm-field-hint">نمایش بهای خرید و سود را مستقل از مجوزهای دیگر تنظیم کنید.</span>
                    <label class="crm-sr-check"><input type="checkbox" name="purchase_cost" value="1" @checked(old('purchase_cost', $salesPermissionKeys->contains('crm.sales.fields.purchase_cost.view')))><span>{{ $permissionLabels['crm.sales.fields.purchase_cost.view'] }}</span></label>
                    <label class="crm-sr-check"><input type="checkbox" name="profit" value="1" @checked(old('profit', $salesPermissionKeys->contains('crm.sales.fields.profit.view')))><span>{{ $permissionLabels['crm.sales.fields.profit.view'] }}</span></label>
                    <label class="crm-sr-check"><input type="checkbox" name="balance" value="1" @checked(old('balance', $salesPermissionKeys->contains('crm.sales.fields.balance.view')))><span>{{ $permissionLabels['crm.sales.fields.balance.view'] ?? 'crm.sales.fields.balance.view' }}</span></label>
                    <button class="crm-btn crm-btn-primary" type="submit">ذخیرهٔ دسترسی مالی</button>
                </form>
            </div>
        @endif
    </aside>
</div>
</div>
@endsection
