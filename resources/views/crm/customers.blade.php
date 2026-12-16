@extends('crm.layout')

@section('title', 'مشتریان')

@section('content')
    <div class="page-heading">
        <div>
            <p class="muted">ارتباط‌ها و پرونده‌ها</p>
            <h1>مشتریان</h1>
            <p class="muted">فهرست مشتریان و کارشناسان مسئول را ببینید.</p>
        </div>
        <div class="form-actions">
            @can('create', \App\Models\Customer::class)
                <a class="button-link" href="{{ route('crm.customers.create') }}">مشتری جدید</a>
            @endcan
            @can('manageCatalog', \App\Models\Customer::class)
                <a class="button-link button-link--secondary" href="{{ route('crm.customers.catalog.index') }}">مدیریت دسته‌بندی‌ها</a>
            @endcan
        </div>
    </div>

    @if ($customers->isEmpty())
        <section class="panel" aria-labelledby="customers-empty-title">
            <h2 id="customers-empty-title">هنوز مشتری‌ای ثبت نشده است</h2>
            <p class="muted">با ثبت نخستین مشتری، پرونده و اطلاعات پیگیری او اینجا نمایش داده می‌شود.</p>
            @can('create', \App\Models\Customer::class)
                <a class="button-link" href="{{ route('crm.customers.create') }}">ثبت مشتری</a>
            @endcan
        </section>
    @else
        <section class="panel" aria-label="فهرست مشتریان">
            <ul class="customer-list">
                @foreach ($customers as $customer)
                    <li>
                        <div>
                            <a href="{{ route('crm.customers.show', $customer) }}"><strong>{{ $customer->display_name }}</strong></a>
                            @if ($customer->city || $customer->province)
                                <span class="muted">{{ collect([$customer->city, $customer->province])->filter()->join('، ') }}</span>
                            @endif
                        </div>
                        <span class="muted">{{ $customer->assignedUser?->name ?? 'بدون کارشناس مسئول' }}</span>
                    </li>
                @endforeach
            </ul>
            @if ($customers->hasPages())
                <nav class="pagination" aria-label="صفحه‌های مشتریان">
                    @if ($customers->previousPageUrl())
                        <a class="button-link button-link--secondary" href="{{ $customers->previousPageUrl() }}">صفحهٔ قبل</a>
                    @else
                        <span class="muted" aria-disabled="true">صفحهٔ قبل</span>
                    @endif
                    <span class="muted">صفحهٔ {{ $customers->currentPage() }} از {{ $customers->lastPage() }}</span>
                    @if ($customers->nextPageUrl())
                        <a class="button-link button-link--secondary" href="{{ $customers->nextPageUrl() }}">صفحهٔ بعد</a>
                    @else
                        <span class="muted" aria-disabled="true">صفحهٔ بعد</span>
                    @endif
                </nav>
            @endif
        </section>
    @endif
@endsection
