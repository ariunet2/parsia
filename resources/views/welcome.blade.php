@extends('crm.public-layout')

@section('title', 'خانه')

@section('content')
    <section class="panel">
        <h1>مدیریت ارتباط با مشتریان</h1>
        @auth
            <a class="button-link" href="{{ route('crm.customers.index') }}">مشاهدهٔ مشتریان</a>
        @else
            <a class="button-link" href="{{ route('login') }}">ورود به CRM</a>
        @endauth
    </section>
@endsection
