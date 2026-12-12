@extends('crm.layout')

@section('title', $customer->display_name)

@section('content')
    <a href="{{ route('crm.customers.index') }}">بازگشت به مشتریان</a>
    <h1>{{ $customer->display_name }}</h1>
    <dl class="panel">
        <dt>شهر</dt>
        <dd>{{ $customer->city ?? 'ثبت نشده' }}</dd>
        <dt>کارشناس مسئول</dt>
        <dd>{{ $customer->assignedUser?->name ?? 'بدون مسئول' }}</dd>
        @can('viewContact', $customer)
            <dt>تلفن</dt>
            <dd><bdi>{{ $customer->phone ?? 'ثبت نشده' }}</bdi></dd>
        @endcan
    </dl>
@endsection
