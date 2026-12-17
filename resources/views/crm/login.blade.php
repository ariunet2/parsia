@extends('crm.public-layout')

@section('title', 'ورود به CRM')

@section('content')
    @php($organization = app(\App\Crm\Administration\OrganizationSettings::class)->get())
    <div class="crm-auth-card">
        <div class="crm-auth-brand">
            <span class="crm-auth-mark">
                @if ($organization['logo'])
                    <img src="{{ route('crm.brand.logo') }}" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:inherit">
                @else
                    پ
                @endif
            </span>
            <div>
                <h1 style="font-size:18px">ورود به پنل CRM</h1>
                <p class="crm-page-sub">{{ $organization['name'] }}</p>
            </div>
        </div>

        @if ($errors->any())
            <div class="crm-flash is-error" role="alert" id="login-errors">
                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#x-circle"></use></svg>
                <div>
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            </div>
        @endif

        <form method="POST" action="{{ route('crm.login.store') }}" class="crm-form-stack">
            @csrf
            <div class="crm-field">
                <label class="crm-label" for="phone">شماره تماس</label>
                <input class="crm-input" id="phone" name="phone" type="tel" inputmode="tel" dir="ltr" autocomplete="username" value="{{ old('phone') }}" required
                    @error('phone') aria-invalid="true" aria-describedby="login-errors" @enderror>
            </div>
            <div class="crm-field">
                <label class="crm-label" for="password">رمز عبور</label>
                <input class="crm-input" id="password" name="password" type="password" dir="ltr" autocomplete="current-password" required
                    @error('password') aria-invalid="true" aria-describedby="login-errors" @enderror>
            </div>
            <button type="submit" class="crm-btn crm-btn-primary" style="width:100%">
                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#logout"></use></svg>
                ورود
            </button>
        </form>
    </div>
@endsection
