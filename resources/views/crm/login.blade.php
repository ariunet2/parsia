@extends('crm.layout')

@section('title', 'ورود به CRM')
@section('main-class', 'narrow')

@section('content')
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
        <label for="login">نام کاربری یا ایمیل</label>
        <input id="login" name="login" type="text" dir="ltr" autocomplete="username" value="{{ old('login') }}" required
            @error('login') aria-invalid="true" aria-describedby="login-errors" @enderror>
        <label for="password">رمز عبور</label>
        <input id="password" name="password" type="password" dir="ltr" autocomplete="current-password" required
            @error('password') aria-invalid="true" aria-describedby="login-errors" @enderror>
        <button type="submit">ورود</button>
    </form>
@endsection
