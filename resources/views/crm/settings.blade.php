@extends('crm.layout')

@section('title', 'تنظیمات مجموعه')
@section('subtitle', 'نام، معرفی و واحد پولی که در بخش‌های CRM نمایش داده می‌شود.')

@section('content')
    @if ($errors->any())
        <ul class="errors crm-set-errors" id="settings-errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <div class="crm-set-layout">
        <form class="crm-card" method="POST" action="{{ route('crm.admin.settings.update') }}" enctype="multipart/form-data">
            @csrf
            @method('PATCH')
            <div class="crm-card-head"><h2 class="crm-card-title">مشخصات مجموعه</h2></div>
            <div class="crm-card-body crm-form-stack">
                <div class="crm-form-grid">
                    <div class="crm-field">
                        <label class="crm-label" for="name">نام مجموعه <span class="crm-req" aria-hidden="true">*</span></label>
                        <input class="crm-input" id="name" name="name" type="text" maxlength="100" value="{{ old('name', $settings['name']) }}" required autocomplete="organization"
                            @error('name') aria-invalid="true" aria-describedby="settings-errors" @enderror>
                    </div>
                    <div class="crm-field">
                        <label class="crm-label" for="currency">واحد پولی <span class="crm-req" aria-hidden="true">*</span></label>
                        <select class="crm-select" id="currency" name="currency" required @error('currency') aria-invalid="true" aria-describedby="settings-errors" @enderror>
                            <option value="toman" @selected(old('currency', $settings['currency']) === 'toman')>تومان</option>
                            <option value="rial" @selected(old('currency', $settings['currency']) === 'rial')>ریال</option>
                        </select>
                    </div>
                </div>

                <div class="crm-field">
                    <label class="crm-label" for="description">معرفی مجموعه <span class="crm-field-hint">(اختیاری)</span></label>
                    <textarea class="crm-textarea" id="description" name="description" maxlength="500" rows="4" @error('description') aria-invalid="true" aria-describedby="settings-errors" @enderror>{{ old('description', $settings['description']) }}</textarea>
                    <span class="crm-field-hint"><span id="description-count">0</span> از ۵۰۰ نویسه</span>
                </div>

                <div class="crm-field">
                    <span class="crm-label">نشان مجموعه</span>
                    <div class="crm-set-logo">
                        <div class="crm-set-logo-box">
                            @if ($settings['logo'])
                                <img class="organization-logo organization-logo--preview" id="logo-preview" src="{{ route('crm.brand.logo') }}" alt="نشان فعلی مجموعه">
                            @else
                                <img class="organization-logo organization-logo--preview" id="logo-preview" alt="پیش‌نمایش نشان" hidden>
                                <span class="crm-field-hint" id="logo-empty">بدون نشان</span>
                            @endif
                        </div>
                        <div class="crm-form-stack">
                            <input class="crm-input" id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" aria-describedby="logo-help @error('logo') settings-errors @enderror"
                                @error('logo') aria-invalid="true" @enderror>
                            <span id="logo-help" class="crm-field-hint">PNG، JPEG یا WebP؛ حداکثر ۵۱۲ کیلوبایت و ابعاد ۱۲۰۰ در ۱۲۰۰ پیکسل.</span>
                            @if ($settings['logo'])
                                <label class="crm-sr-check"><input type="checkbox" name="remove_logo" value="1" @checked(old('remove_logo'))><span>حذف نشان فعلی</span></label>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="crm-actions">
                    <button type="submit" class="crm-btn crm-btn-primary">ذخیرهٔ تنظیمات</button>
                    <a class="crm-btn crm-btn-ghost" href="{{ route('crm.activity-history.index') }}">مشاهدهٔ تاریخچهٔ فعالیت</a>
                </div>
            </div>
        </form>

        <aside class="crm-set-side">
            <div class="crm-card">
                <div class="crm-card-head"><h2 class="crm-card-title" id="settings-facts-title">قواعد ثابت CRM</h2></div>
                <div class="crm-table-wrap">
                    <table class="crm-table">
                        <tbody>
                            <tr><td class="crm-muted-cell">تقویم و منطقهٔ زمانی</td><td><strong>تقویم فارسی و ساعت تهران</strong></td></tr>
                            <tr><td class="crm-muted-cell">واحد وزن</td><td><strong>کیلوگرم</strong></td></tr>
                            <tr><td class="crm-muted-cell">پیش‌بینی فروش</td><td><strong>وزن‌دهی‌شده بر اساس احتمال</strong></td></tr>
                            <tr><td class="crm-muted-cell">مهلت بیکاری نشست</td><td><strong>۲۴ ساعت</strong></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="crm-card">
                <div class="crm-card-head"><h2 class="crm-card-title">بخش‌های مدیریت</h2></div>
                <div class="crm-set-links">
                    <a href="{{ route('crm.admin.users.index') }}">کاربران</a>
                    <a href="{{ route('crm.admin.roles.index') }}">نقش‌ها و دسترسی‌ها</a>
                    <a href="{{ route('crm.admin.api.index') }}">اتصال‌ها و API</a>
                    <a href="{{ route('crm.activity-history.index') }}">تاریخچهٔ فعالیت</a>
                </div>
            </div>
        </aside>
    </div>

    <script>
        (function () {
            var fa = '۰۱۲۳۴۵۶۷۸۹';
            var area = document.getElementById('description');
            var counter = document.getElementById('description-count');
            function count() { counter.textContent = String(area.value.length).replace(/\d/g, function (x) { return fa[x]; }); }
            area.addEventListener('input', count);
            count();

            var input = document.getElementById('logo');
            var img = document.getElementById('logo-preview');
            var empty = document.getElementById('logo-empty');
            var original = img.getAttribute('src');
            var url = null;
            input.addEventListener('change', function () {
                if (url) { URL.revokeObjectURL(url); url = null; }
                var file = input.files && input.files[0];
                if (file) {
                    url = URL.createObjectURL(file);
                    img.src = url; img.hidden = false;
                    if (empty) empty.hidden = true;
                } else if (original) {
                    img.src = original;
                } else {
                    img.removeAttribute('src'); img.hidden = true;
                    if (empty) empty.hidden = false;
                }
            });
        })();
    </script>
@endsection
