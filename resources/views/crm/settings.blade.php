@extends('crm.layout')

@section('title', 'تنظیمات مجموعه')

@section('content')
    <div class="page-heading">
        <div>
            <p class="eyebrow">مدیریت مجموعه</p>
            <h1>تنظیمات مجموعه</h1>
            <p class="muted">نام، معرفی و واحد پولی که در بخش‌های CRM نمایش داده می‌شود.</p>
        </div>
    </div>

    @if ($errors->any())
        <ul class="errors" id="settings-errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form class="panel form-grid settings-form" method="POST" action="{{ route('crm.admin.settings.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PATCH')
        <div class="field">
            <label for="name">نام مجموعه</label>
            <input id="name" name="name" type="text" maxlength="100" value="{{ old('name', $settings['name']) }}" required autocomplete="organization"
                @error('name') aria-invalid="true" aria-describedby="settings-errors" @enderror>
        </div>
        <div class="field">
            <label for="currency">واحد پولی</label>
            <select id="currency" name="currency" required @error('currency') aria-invalid="true" aria-describedby="settings-errors" @enderror>
                <option value="toman" @selected(old('currency', $settings['currency']) === 'toman')>تومان</option>
                <option value="rial" @selected(old('currency', $settings['currency']) === 'rial')>ریال</option>
            </select>
        </div>
        <div class="field field--full">
            <label for="description">معرفی مجموعه <span class="muted">(اختیاری)</span></label>
            <textarea id="description" name="description" maxlength="500" rows="3" @error('description') aria-invalid="true" aria-describedby="settings-errors" @enderror>{{ old('description', $settings['description']) }}</textarea>
            <span class="hint">حداکثر ۵۰۰ نویسه</span>
        </div>
        <div class="field field--full">
            <label for="logo">نشان مجموعه</label>
            @if ($settings['logo'])
                <div class="logo-preview">
                    <img class="organization-logo organization-logo--preview" src="{{ route('crm.brand.logo') }}" alt="نشان فعلی مجموعه">
                    <span class="muted">نشان فعلی</span>
                </div>
            @endif
            <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" aria-describedby="logo-help @error('logo') settings-errors @enderror"
                @error('logo') aria-invalid="true" @enderror>
            <span id="logo-help" class="hint">PNG، JPEG یا WebP؛ حداکثر ۵۱۲ کیلوبایت و ابعاد ۱۲۰۰ در ۱۲۰۰ پیکسل.</span>
            @if ($settings['logo'])
                <label class="choice"><input type="checkbox" name="remove_logo" value="1" @checked(old('remove_logo'))> حذف نشان فعلی</label>
            @endif
        </div>
        <div class="field field--full">
            <div class="form-actions">
                <button type="submit">ذخیرهٔ تنظیمات</button>
                <a class="button-link button-link--secondary" href="{{ route('crm.activity-history.index') }}">مشاهدهٔ تاریخچهٔ فعالیت</a>
            </div>
        </div>
    </form>

    <section class="panel settings-facts" aria-labelledby="settings-facts-title">
        <h2 id="settings-facts-title">قواعد ثابت CRM</h2>
        <dl>
            <div><dt>تقویم و منطقهٔ زمانی</dt><dd>تقویم فارسی و ساعت تهران</dd></div>
            <div><dt>واحد وزن</dt><dd>کیلوگرم</dd></div>
            <div><dt>پیش‌بینی فروش</dt><dd>وزن‌دهی‌شده بر اساس احتمال</dd></div>
            <div><dt>مهلت بیکاری نشست</dt><dd>۲۴ ساعت</dd></div>
        </dl>
    </section>
@endsection
