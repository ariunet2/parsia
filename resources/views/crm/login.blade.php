@extends('crm.public-layout')

@section('title', 'ورود به CRM')

@section('head')
    <link rel="stylesheet" href="{{ url('crm-settings.css') }}">
@endsection

@section('content')
    @php($organization = app(\App\Crm\Administration\OrganizationSettings::class)->get())
    <div class="login-brand">
        @if ($organization['logo'])<img class="organization-logo" src="{{ route('crm.brand.logo') }}" alt="">@endif
        <p class="eyebrow">{{ $organization['name'] }}</p>
    </div>
    <h1>ورود به CRM</h1>
    @if ($errors->any())
        <ul class="errors" id="login-errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    <form class="panel fields" method="POST" action="{{ route('crm.login.store') }}">
        @csrf
        <label for="phone">شماره تماس</label>
        <input id="phone" name="phone" type="tel" inputmode="tel" dir="ltr" autocomplete="username" value="{{ old('phone') }}" required
            @error('phone') aria-invalid="true" aria-describedby="login-errors" @enderror>
        <label for="password">رمز عبور</label>
        <input id="password" name="password" type="password" dir="ltr" autocomplete="current-password" required
            @error('password') aria-invalid="true" aria-describedby="login-errors" @enderror>
        <button type="submit">ورود</button>
    </form>
@endsection
