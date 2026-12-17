@extends('crm.public-layout')

@section('title', 'خانه')

@section('content')
    @php
        try {
            $organization = app(\App\Crm\Administration\OrganizationSettings::class)->get();
        } catch (\Throwable) {
            $organization = ['name' => 'پارسیا پرو', 'logo' => null];
        }
    @endphp
    <div class="crm-auth-card" style="text-align:center; align-items:center">
        <span class="crm-auth-mark">
            @if ($organization['logo'])
                <img src="{{ route('crm.brand.logo') }}" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:inherit">
            @else
                پ
            @endif
        </span>
        <h1 style="font-size:20px">پلتفرم مدیریت ارتباط با مشتریان</h1>
        <p class="crm-page-sub">دقت، هوشمندی و سرعت در یک پنل ساده و یکپارچه</p>
        @auth
            <a class="crm-btn crm-btn-primary" href="{{ route('crm.customers.index') }}" style="min-width:220px">
                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#customers"></use></svg>
                مشاهدهٔ مشتریان
            </a>
        @else
            <a class="crm-btn crm-btn-primary" href="{{ route('login') }}" style="min-width:220px">
                <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#logout"></use></svg>
                ورود به CRM
            </a>
        @endauth
    </div>
@endsection
