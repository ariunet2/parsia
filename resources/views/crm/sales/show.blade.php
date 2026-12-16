@extends('crm.layout')

@section('title', 'جزئیات فرصت')
@section('main-class', 'sales-main')

@section('content')
    @php($organization = app(\App\Crm\Administration\OrganizationSettings::class))
    @php

        $formatDate = fn ($value) => $value ? \App\Crm\Activity\ActivityTime::format($value) : 'ثبت نشده';
        $statusLabels = ['open' => 'باز', 'won' => 'موفق', 'lost' => 'ناموفق'];
    @endphp
    <div class="page-heading sales-heading">
        <div><p class="eyebrow">جزئیات فرصت فروش</p><h1>{{ $opportunity->customer->display_name }}</h1><p class="muted">{{ $opportunity->stage->pipeline->name }} · {{ $opportunity->stage->name }}</p></div>
        <div class="sales-heading__actions"><a class="button-link button-link--secondary" href="{{ route('crm.customers.show', $opportunity->customer) }}">بازگشت به پروندهٔ مشتری</a><a class="button-link button-link--secondary" href="{{ route('crm.opportunities.index') }}">فهرست فرصت‌ها</a></div>
    </div>
    <section class="summary-grid opportunity-summary" aria-label="خلاصهٔ فرصت">
        <div class="summary-card"><dt>وضعیت</dt><dd><span class="badge">{{ $statusLabels[$opportunity->status] ?? $opportunity->status }}</span></dd></div>
        <div class="summary-card"><dt>ارزش احتمالی</dt><dd><bdi>{{ $organization->formatMoney($opportunity->value) }}</bdi> {{ $organization->currencyLabel() }}</dd></div>
        <div class="summary-card"><dt>احتمال موفقیت</dt><dd>{{ number_format((float) $opportunity->probability, 0) }}٪</dd></div>
        <div class="summary-card"><dt>کارشناس مسئول</dt><dd>{{ $opportunity->assignee?->name ?? 'بدون مسئول' }}</dd></div>
        <div class="summary-card"><dt>موعد پیگیری</dt><dd>{{ $formatDate($opportunity->follow_up_at) }}</dd></div>
    </section>
    <section class="panel opportunity-detail" aria-labelledby="opportunity-detail-title">
        <h2 id="opportunity-detail-title">اطلاعات فرصت</h2>
        <dl class="detail-grid">
            <div><dt>محصولات مورد تقاضا</dt><dd>{{ implode('، ', $opportunity->products ?? []) ?: 'محصولی ثبت نشده' }}</dd></div>
            @if ($opportunity->result)<div><dt>نتیجهٔ فروش</dt><dd>{{ $opportunity->result }}</dd></div>@endif
            @if ($opportunity->loss_reason)<div><dt>علت ناموفق شدن</dt><dd>{{ $opportunity->loss_reason }}</dd></div>@endif
            @if ($opportunity->notes)<div class="detail-grid__wide"><dt>توضیحات مذاکره</dt><dd class="preserve-lines">{{ $opportunity->notes }}</dd></div>@endif
        </dl>
    </section>
    @if ($opportunity->visits->isNotEmpty())
        <section class="panel opportunity-history" aria-labelledby="opportunity-history-title">
            <h2 id="opportunity-history-title">تاریخچهٔ مراحل</h2>
            <ol class="history-list">@foreach ($opportunity->visits as $visit)
                <li class="history-item"><h3>{{ $visit->stage_name }}</h3>
                    <p>ورود: <time datetime="{{ $visit->entered_at?->toIso8601String() }}">{{ $formatDate($visit->entered_at) }}</time></p>
                    <p>خروج: @if ($visit->left_at)<time datetime="{{ $visit->left_at->toIso8601String() }}">{{ $formatDate($visit->left_at) }}</time>@else <span class="badge">مرحلهٔ فعلی</span>@endif</p>
                    @if ($visit->changedBy)<p class="muted">ثبت توسط {{ $visit->changedBy->name }}</p>@endif
                </li>
            @endforeach</ol>
        </section>
    @endif
    <section class="panel opportunity-edit" aria-labelledby="opportunity-edit-title">
        <h2 id="opportunity-edit-title">ویرایش فرصت</h2>
        @include('crm.sales.form', ['mode' => 'edit', 'opportunity' => $opportunity])
    </section>
@endsection
