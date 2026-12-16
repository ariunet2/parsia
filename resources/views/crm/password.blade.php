@extends('crm.layout')

@section('title', 'تغییر رمز عبور')

@section('content')
    <div class="page-heading">
        <div>
            <p class="eyebrow">امنیت حساب</p>
            <h1>تغییر رمز عبور</h1>
            <p class="muted">برای ادامه، رمز فعلی را وارد کنید و یک رمز تازه بسازید.</p>
        </div>
    </div>

    @if ($errors->any())
        <ul class="errors" id="password-errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form class="panel fields password-form" method="POST" action="{{ route('crm.password.update') }}">
        @csrf
        @method('PATCH')
        <div class="field">
            <label for="current_password">رمز عبور فعلی</label>
            <input id="current_password" name="current_password" type="password" dir="ltr" autocomplete="current-password" required
                @error('current_password') aria-invalid="true" aria-describedby="password-errors" @enderror>
        </div>
        <div class="field">
            <label for="password">رمز عبور جدید</label>
            <input id="password" name="password" type="password" dir="ltr" autocomplete="new-password" minlength="12" required
                @error('password') aria-invalid="true" aria-describedby="password-errors" @enderror>
            <span class="hint">رمز جدید باید دست‌کم ۱۲ نویسه داشته باشد.</span>
        </div>
        <div class="field">
            <label for="password_confirmation">تکرار رمز عبور جدید</label>
            <input id="password_confirmation" name="password_confirmation" type="password" dir="ltr" autocomplete="new-password" minlength="12" required>
        </div>
        <div class="form-actions"><button type="submit">ذخیرهٔ رمز جدید</button></div>
    </form>
@endsection
