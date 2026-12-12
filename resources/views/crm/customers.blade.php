@extends('crm.layout')

@section('title', 'مشتریان')

@section('content')
    <h1>مشتریان</h1>
    <p>{{ auth()->user()->name }}</p>
    <div id="crm-customers" data-endpoint="{{ route('crm.api.customers.index', ['page' => $customers->currentPage()], absolute: false) }}">
    @if ($customers->isEmpty())
        <p>هنوز مشتری قابل نمایش نیست.</p>
    @else
        <ul class="panel customer-list">
            @foreach ($customers as $customer)
                <li>
                    <a href="{{ route('crm.customers.show', $customer) }}">{{ $customer->display_name }}</a>
                    <span>{{ $customer->assignedUser?->name ?? 'بدون مسئول' }}</span>
                </li>
            @endforeach
        </ul>
        @if ($customers->hasPages())
            <nav class="header" aria-label="صفحه‌های مشتریان">
                @if ($customers->previousPageUrl())
                    <a href="{{ $customers->previousPageUrl() }}">صفحهٔ قبل</a>
                @endif
                @if ($customers->nextPageUrl())
                    <a href="{{ $customers->nextPageUrl() }}">صفحهٔ بعد</a>
                @endif
            </nav>
        @endif
    @endif
    </div>
    <script defer src="{{ asset('crm-customers.js') }}"></script>
@endsection
