@extends('crm.layout')

@section('title', 'جزئیات فرصت')
@section('main-class', 'sales-main')

@section('content')
    @php
        $organization = app(\App\Crm\Administration\OrganizationSettings::class);
        $icons = asset('crm-icons.svg');
        $formatDate = fn ($value) => $value ? \App\Crm\Activity\ActivityTime::format($value) : 'ثبت نشده';
        $statusLabels = ['open' => 'باز', 'won' => 'موفق', 'lost' => 'ناموفق'];
        $probability = max(0, min(100, (float) $opportunity->probability));
        $overdue = $opportunity->status === 'open' && $opportunity->follow_up_at && \Illuminate\Support\Carbon::parse($opportunity->follow_up_at)->isPast();
    @endphp
    <div class="pd">
        <div class="pd-head">
            <div class="pd-head__id">
                <span class="pl-avatar pd-avatar" aria-hidden="true">{{ mb_substr($opportunity->customer->display_name, 0, 1) }}</span>
                <div>
                    <p class="eyebrow">جزئیات فرصت فروش</p>
                    <h1>{{ $opportunity->customer->display_name }} <span class="pl-status pl-status--{{ $opportunity->status }}">{{ $statusLabels[$opportunity->status] ?? $opportunity->status }}</span></h1>
                    <p class="muted">{{ $opportunity->stage->pipeline->name }} · <span class="pl-stage">{{ $opportunity->stage->name }}</span></p>
                </div>
            </div>
            <div class="pl-head__actions">
                <a class="pl-btn" href="{{ route('crm.opportunities.index') }}"><svg class="crm-icon" aria-hidden="true"><use href="{{ $icons }}#opportunities"></use></svg>فهرست فرصت‌ها</a>
                <a class="pl-btn pl-btn--primary" href="{{ route('crm.customers.show', $opportunity->customer) }}"><svg class="crm-icon" aria-hidden="true"><use href="{{ $icons }}#customers"></use></svg>پروندهٔ مشتری</a>
            </div>
        </div>

        <dl class="pd-kpis" aria-label="خلاصهٔ فرصت">
            <div class="pd-kpi pd-kpi--value"><dt><svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ $icons }}#wallet"></use></svg>ارزش احتمالی</dt><dd><bdi>{{ $organization->formatMoney($opportunity->value) }}</bdi> <small>{{ $organization->currencyLabel() }}</small></dd></div>
            <div class="pd-kpi"><dt><svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ $icons }}#target"></use></svg>احتمال موفقیت</dt><dd>{{ number_format($probability, 0) }}٪</dd><span class="pd-bar" style="--p: {{ $probability }}%" aria-hidden="true"></span></div>
            <div class="pd-kpi"><dt><svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ $icons }}#user"></use></svg>کارشناس مسئول</dt><dd>{{ $opportunity->assignee?->name ?? 'بدون مسئول' }}</dd></div>
            <div class="pd-kpi{{ $overdue ? ' is-overdue' : '' }}"><dt><svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ $icons }}#{{ $overdue ? 'alert-triangle' : 'calendar' }}"></use></svg>موعد پیگیری</dt><dd>{{ $formatDate($opportunity->follow_up_at) }}@if ($overdue) <small>عقب‌افتاده</small>@endif</dd></div>
        </dl>

        <div class="pd-layout">
            <div class="pd-main">
                <section class="pl-card pd-card" aria-labelledby="opportunity-detail-title">
                    <h2 id="opportunity-detail-title">اطلاعات فرصت</h2>
                    <dl class="pd-info">
                        <div class="pd-info__wide"><dt>محصولات مورد تقاضا</dt><dd>
                            @forelse ($opportunity->products ?? [] as $product)<span class="pd-chip">{{ $product }}</span>@empty<span class="pl-none">محصولی ثبت نشده</span>@endforelse
                        </dd></div>
                        @if ($opportunity->result)<div><dt>نتیجهٔ فروش</dt><dd>{{ $opportunity->result }}</dd></div>@endif
                        @if ($opportunity->loss_reason)<div><dt>علت ناموفق شدن</dt><dd>{{ $opportunity->loss_reason }}</dd></div>@endif
                        @if ($opportunity->notes)<div class="pd-info__wide"><dt>توضیحات مذاکره</dt><dd class="pd-notes preserve-lines">{{ $opportunity->notes }}</dd></div>@endif
                    </dl>
                </section>

                <section class="pl-card pd-card opportunity-edit" aria-labelledby="opportunity-edit-title">
                    <h2 id="opportunity-edit-title"><svg class="crm-icon" aria-hidden="true"><use href="{{ $icons }}#edit"></use></svg>ویرایش فرصت</h2>
                    @include('crm.sales.form', ['mode' => 'edit', 'opportunity' => $opportunity])
                </section>
            </div>

            <aside class="pd-side">
                @if ($opportunity->visits->isNotEmpty())
                    <section class="pl-card pd-card" aria-labelledby="opportunity-history-title">
                        <h2 id="opportunity-history-title"><svg class="crm-icon" aria-hidden="true"><use href="{{ $icons }}#history"></use></svg>تاریخچهٔ مراحل</h2>
                        <ol class="pd-timeline">
                            @foreach ($opportunity->visits as $visit)
                                <li class="pd-step{{ $visit->left_at ? '' : ' is-current' }}">
                                    <h3>{{ $visit->stage_name }} @unless ($visit->left_at)<span class="pl-status pl-status--won">مرحلهٔ فعلی</span>@endunless</h3>
                                    <p>ورود: <time datetime="{{ $visit->entered_at?->toIso8601String() }}">{{ $formatDate($visit->entered_at) }}</time></p>
                                    @if ($visit->left_at)<p>خروج: <time datetime="{{ $visit->left_at->toIso8601String() }}">{{ $formatDate($visit->left_at) }}</time></p>@endif
                                    @if ($visit->changedBy)<p class="muted">ثبت توسط {{ $visit->changedBy->name }}</p>@endif
                                </li>
                            @endforeach
                        </ol>
                    </section>
                @endif
            </aside>
        </div>
    </div>
@endsection
