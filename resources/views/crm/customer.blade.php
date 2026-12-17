@extends('crm.layout')

@php
    $customerProfile = $customer->profile ?? [];
    $profileLabels = ['business_type' => 'نوع کسب‌وکار', 'customer_group' => 'گروه مشتری', 'relationship_status' => 'وضعیت ارتباط'];
    $getOptionName = function ($kind, $id) use ($profileOptions) {
        if ($id === null || $id === '') return null;
        $option = collect($profileOptions[$kind] ?? [])->first(fn ($item) => (string) $item->id === (string) $id);
        return $option?->name ?? 'گزینهٔ حذف‌شده';
    };
@endphp

@section('title', $customer->display_name)
@section('subtitle', $customer->customer_code ? 'کد مشتری: '.$customer->customer_code : 'پروندهٔ جامع مشتری، سوابق خرید و پیگیری‌ها')

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <a href="{{ route('crm.customers.index') }}">مشتریان</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <span aria-current="page">{{ $customer->display_name }}</span>
@endsection

@section('actions')
    <a class="crm-btn" href="{{ route('crm.customers.index') }}">
        <svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#arrow-right"></use></svg>
        بازگشت به مشتریان
    </a>
    @if (auth()->user()->hasPermission('crm.opportunities.work'))
        <a class="crm-btn" href="{{ route('crm.opportunities.index') }}">
            <svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#opportunities"></use></svg>
            فرصت‌های فروش
        </a>
    @endif
    @can('update', $customer)
        <a class="crm-btn crm-btn-primary" href="{{ route('crm.customers.edit', $customer) }}">
            <svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#edit"></use></svg>
            ویرایش پرونده
        </a>
    @endcan
@endsection

@section('content')
    <div class="crm-tabs" role="tablist" aria-label="بخش‌های پروندهٔ مشتری" data-crm-tabs>
        <button type="button" class="crm-tab is-active" role="tab" aria-selected="true" data-tab="all">همهٔ بخش‌ها</button>
        <button type="button" class="crm-tab" role="tab" aria-selected="false" data-tab="overview">اطلاعات و خرید</button>
        <button type="button" class="crm-tab" role="tab" aria-selected="false" data-tab="notes">یادداشت‌ها</button>
        @if ($activity)
            <button type="button" class="crm-tab" role="tab" aria-selected="false" data-tab="interactions">تعامل‌ها</button>
            <button type="button" class="crm-tab" role="tab" aria-selected="false" data-tab="followups">پیگیری‌ها</button>
        @endif
    </div>

    <div data-tab-panel="overview" class="crm-form-stack">
        <section class="crm-card" aria-labelledby="customer-details-title">
            <div class="crm-card-head">
                <h2 id="customer-details-title" class="crm-card-title">
                    <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#user"></use></svg>
                    اطلاعات پرونده
                </h2>
            </div>
            <div class="crm-card-body">
                <div class="crm-info-grid">
                    @if ($customer->company_name)
                        <div class="crm-info-item"><span class="crm-info-label">شرکت</span><span class="crm-info-value">{{ $customer->company_name }}</span></div>
                    @endif
                    @can('viewContact', $customer)
                        <div class="crm-info-item"><span class="crm-info-label">شهر</span><span class="crm-info-value">{{ $customer->city ?: 'ثبت نشده' }}</span></div>
                        <div class="crm-info-item"><span class="crm-info-label">استان</span><span class="crm-info-value">{{ $customer->province ?: 'ثبت نشده' }}</span></div>
                        <div class="crm-info-item"><span class="crm-info-label">منطقه</span><span class="crm-info-value">{{ $customer->region ?: 'ثبت نشده' }}</span></div>
                        <div class="crm-info-item"><span class="crm-info-label">نشانی</span><span class="crm-info-value">{{ $customer->address ?: 'ثبت نشده' }}</span></div>
                    @endcan
                    <div class="crm-info-item"><span class="crm-info-label">کارشناس مسئول</span><span class="crm-info-value">{{ $customer->assignedUser?->name ?? 'بدون کارشناس مسئول' }}</span></div>
                    @can('viewContact', $customer)
                        <div class="crm-info-item"><span class="crm-info-label">تلفن همراه</span><span class="crm-info-value" dir="ltr">{{ $customer->mobile ?: 'ثبت نشده' }}</span></div>
                    @endcan
                    @foreach ($profileLabels as $key => $label)
                        @php $value = $getOptionName($key, data_get($customerProfile, $key)); @endphp
                        @if ($value)
                            <div class="crm-info-item"><span class="crm-info-label">{{ $label }}</span><span class="crm-info-value">{{ $value }}</span></div>
                        @endif
                    @endforeach
                    @foreach (data_get($customerProfile, 'fields', []) as $fieldId => $fieldValue)
                        @php $fieldOption = collect($profileOptions['field'] ?? [])->first(fn ($item) => (string) $item->id === (string) $fieldId); @endphp
                        @if ($fieldOption && ($fieldValue !== null && $fieldValue !== ''))
                            <div class="crm-info-item"><span class="crm-info-label">{{ $fieldOption->name }}</span><span class="crm-info-value">{{ $fieldValue }}</span></div>
                        @endif
                    @endforeach
                </div>
                @php $tagIds = collect(data_get($customerProfile, 'tags', [])); @endphp
                @if ($tagIds->isNotEmpty())
                    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:14px">
                        @foreach ($tagIds as $tagId)
                            <span class="crm-badge">{{ $getOptionName('tag', $tagId) }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        @if ($purchase['summary'] !== null || $purchase['balance'] !== null)
            @php
                $organization = app(\App\Crm\Administration\OrganizationSettings::class);
                $formatMoney = fn ($amount) => $organization->formatMoney($amount);
            @endphp
            <section class="crm-card" aria-labelledby="customer-purchase-title">
                <div class="crm-card-head">
                    <h2 id="customer-purchase-title" class="crm-card-title">
                        <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#wallet"></use></svg>
                        سوابق خرید از حسابداری
                    </h2>
                </div>
                <div class="crm-card-body crm-form-stack">
                    @if ($purchase['summary'] !== null)
                        <div class="crm-stats">
                            <div class="crm-stat">
                                <span class="crm-stat-label">مجموع خرید خالص</span>
                                <div class="crm-stat-value"><bdi>{{ $formatMoney($purchase['summary']['net_sales']) }}</bdi> <span class="crm-page-sub">{{ $organization->currencyLabel() }}</span></div>
                            </div>
                            <div class="crm-stat">
                                <span class="crm-stat-label">تعداد فاکتور</span>
                                <div class="crm-stat-value">{{ \App\Crm\Activity\ActivityTime::toPersianDigits($purchase['summary']['invoice_count']) }}</div>
                            </div>
                            <div class="crm-stat">
                                <span class="crm-stat-label">میانگین ارزش سفارش</span>
                                <div class="crm-stat-value"><bdi>{{ $formatMoney($purchase['summary']['average_order_value']) }}</bdi> <span class="crm-page-sub">{{ $organization->currencyLabel() }}</span></div>
                            </div>
                            <div class="crm-stat">
                                <span class="crm-stat-label">آخرین خرید</span>
                                <div class="crm-stat-value" style="font-size:15px">{{ $purchase['summary']['last_purchase_at'] }}</div>
                            </div>
                            @if ($purchase['balance'] !== null)
                                <div class="crm-stat">
                                    <span class="crm-stat-label">ماندهٔ حساب</span>
                                    <div class="crm-stat-value"><bdi>{{ $formatMoney($purchase['balance']['amount']) }}</bdi> <span class="crm-page-sub">{{ $organization->currencyLabel() }} — {{ $purchase['balance']['source_name'] }}</span></div>
                                </div>
                            @endif
                        </div>
                    @endif

                    @if ($purchase['invoices'] !== [])
                        <div class="crm-timeline">
                            @foreach ($purchase['invoices'] as $invoice)
                                <div class="crm-timeline-item">
                                    <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap">
                                        <strong>{{ $invoice['document_type'] === 'return' ? 'برگشت فروش' : 'فاکتور فروش' }}{{ $invoice['number'] !== null ? ' شمارهٔ '.\App\Crm\Activity\ActivityTime::toPersianDigits(ltrim($invoice['number'], '0')) : '' }}</strong>
                                        <span class="crm-page-sub">{{ $invoice['jalali_date'] }}{{ $invoice['agent_name'] !== null ? ' — '.$invoice['agent_name'] : '' }}</span>
                                    </div>
                                    <div><bdi>{{ $formatMoney($invoice['net_amount']) }}</bdi> {{ $organization->currencyLabel() }}</div>
                                </div>
                            @endforeach
                        </div>
                    @elseif ($purchase['summary'] === null)
                        <p class="crm-page-sub">هنوز خریدی از حسابداری برای این مشتری ثبت نشده است.</p>
                    @endif

                    @if ($purchase['favorite_products'] !== [])
                        <div>
                            <h3 style="font-size:14px;margin-bottom:8px">کالاهای مورد علاقه</h3>
                            <div class="crm-timeline">
                                @foreach ($purchase['favorite_products'] as $product)
                                    <div class="crm-timeline-item" style="flex-direction:row;justify-content:space-between;flex-wrap:wrap">
                                        <strong>{{ $product['name'] }}</strong>
                                        <span class="crm-page-sub"><bdi>{{ $formatMoney($product['net_amount']) }}</bdi> {{ $organization->currencyLabel() }} / {{ \App\Crm\Activity\ActivityTime::toPersianDigits(rtrim(rtrim(number_format($product['quantity'], 3), '0'), '.')) }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </section>
        @endif
    </div>

    <div data-tab-panel="notes" class="crm-form-stack">
        <section class="crm-card" aria-labelledby="customer-notes-title">
            <div class="crm-card-head">
                <h2 id="customer-notes-title" class="crm-card-title">
                    <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#edit"></use></svg>
                    یادداشت‌های پرونده
                </h2>
            </div>
            <div class="crm-card-body crm-form-stack">
                @if ($errors->any())
                    <div class="crm-flash is-error" role="alert">یادداشت ذخیره نشد. {{ $errors->first('body') }}</div>
                @endif
                <form method="POST" action="{{ route('crm.customers.notes.store', $customer) }}" class="crm-form-stack">
                    @csrf
                    <div class="crm-field">
                        <label class="crm-label" for="customer-note-body">یادداشت جدید</label>
                        <textarea class="crm-textarea" id="customer-note-body" name="body" required>{{ old('body') }}</textarea>
                    </div>
                    <div class="crm-actions">
                        <button type="submit" class="crm-btn crm-btn-primary">ثبت یادداشت</button>
                    </div>
                </form>

                <div class="crm-timeline">
                    @forelse ($notes as $note)
                        <article class="crm-timeline-item">
                            <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap">
                                <strong>{{ $note->author?->name ?? 'کاربر ناشناس' }}</strong>
                                <time class="crm-page-sub" datetime="{{ $note->created_at?->toIso8601String() }}">
                                    <x-jalali-date :value="$note->created_at" mode="datetime" />
                                </time>
                            </div>
                            <p>{{ $note->body }}</p>
                        </article>
                    @empty
                        <p class="crm-page-sub">هنوز یادداشتی برای این پرونده ثبت نشده است.</p>
                    @endforelse
                </div>

                @if ($notes->hasPages())
                    <div class="crm-pagination-links">
                        @if ($notes->previousPageUrl())
                            <a class="crm-page-link" href="{{ $notes->previousPageUrl() }}">صفحهٔ قبل</a>
                        @endif
                        @if ($notes->nextPageUrl())
                            <a class="crm-page-link" href="{{ $notes->nextPageUrl() }}">صفحهٔ بعد</a>
                        @endif
                    </div>
                @endif
            </div>
        </section>
    </div>

    @if ($activity)
        <div data-tab-panel="interactions" class="crm-form-stack">
            <div class="crm-card">
            <section aria-labelledby="activity-summary-title">
                <div class="crm-card-head">
                    <h2 id="activity-summary-title" class="crm-card-title">
                        <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#phone"></use></svg>
                        خلاصهٔ ارتباط و پیگیری
                    </h2>
                </div>
                <div class="crm-card-body">
                    <div class="crm-stats">
                        <div class="crm-stat">
                            <span class="crm-stat-label">آخرین تماس</span>
                            <div class="crm-stat-value" style="font-size:15px">
                                @if ($activity['lastContact'])
                                    {{ \App\Crm\Activity\ActivityTime::format($activity['lastContact']->occurred_at) }}
                                @else
                                    هنوز تماسی ثبت نشده است
                                @endif
                            </div>
                        </div>
                        <div class="crm-stat">
                            <span class="crm-stat-label">تعامل آخر</span>
                            <div class="crm-stat-value" style="font-size:15px">
                                @if ($activity['latestInteraction'])
                                    {{ $activity['latestInteraction']->subject }}
                                    <div class="crm-page-sub">{{ \App\Crm\Activity\ActivityLabels::TYPES[$activity['latestInteraction']->type] ?? $activity['latestInteraction']->type }} — {{ \App\Crm\Activity\ActivityLabels::OUTCOMES[$activity['latestInteraction']->outcome] ?? $activity['latestInteraction']->outcome }}</div>
                                @else
                                    تعاملی ثبت نشده است
                                @endif
                            </div>
                        </div>
                        <div class="crm-stat">
                            <span class="crm-stat-label">پیگیری بعدی</span>
                            <div class="crm-stat-value" style="font-size:15px">
                                @if ($activity['nextFollowUp'])
                                    {{ $activity['nextFollowUp']->title }}
                                    <div class="crm-page-sub">{{ \App\Crm\Activity\ActivityTime::format($activity['nextFollowUp']->due_at) }}</div>
                                @else
                                    پیگیری برنامه‌ریزی نشده است
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            </div>

            @if ($activity['canCreate'])
                <div class="crm-grid-2">
                    @include('crm.activity.interaction-form')
                    @include('crm.activity.follow-up-form')
                </div>
            @endif

            <section class="crm-card" aria-labelledby="customer-interactions-title">
                <div class="crm-card-head">
                    <h2 id="customer-interactions-title" class="crm-card-title">تاریخچهٔ تعامل‌ها</h2>
                </div>
                <div class="crm-card-body crm-form-stack">
                    @include('crm.activity.interaction-list', ['interactions' => $activity['interactions']])
                    @if ($activity['interactions']->hasPages())
                        <div class="crm-pagination-links">
                            @if ($activity['interactions']->previousPageUrl())<a class="crm-page-link" href="{{ $activity['interactions']->previousPageUrl() }}">صفحهٔ قبل</a>@endif
                            @if ($activity['interactions']->nextPageUrl())<a class="crm-page-link" href="{{ $activity['interactions']->nextPageUrl() }}">صفحهٔ بعد</a>@endif
                        </div>
                    @endif
                </div>
            </section>
        </div>

        <div data-tab-panel="followups" class="crm-form-stack">
            <section class="crm-card" aria-labelledby="customer-follow-ups-title">
                <div class="crm-card-head">
                    <h2 id="customer-follow-ups-title" class="crm-card-title">تاریخچهٔ پیگیری‌ها</h2>
                </div>
                <div class="crm-card-body crm-form-stack">
                    @include('crm.activity.follow-up-list', ['followUps' => $activity['followUps']])
                    @if ($activity['followUps']->hasPages())
                        <div class="crm-pagination-links">
                            @if ($activity['followUps']->previousPageUrl())<a class="crm-page-link" href="{{ $activity['followUps']->previousPageUrl() }}">صفحهٔ قبل</a>@endif
                            @if ($activity['followUps']->nextPageUrl())<a class="crm-page-link" href="{{ $activity['followUps']->nextPageUrl() }}">صفحهٔ بعد</a>@endif
                        </div>
                    @endif
                </div>
            </section>
        </div>
    @endif

    <script>
        (function () {
            const bar = document.querySelector('[data-crm-tabs]');
            if (!bar) return;
            const tabs = bar.querySelectorAll('[data-tab]');
            const panels = document.querySelectorAll('[data-tab-panel]');
            tabs.forEach((tab) => {
                tab.addEventListener('click', () => {
                    const target = tab.dataset.tab;
                    tabs.forEach((t) => {
                        const active = t === tab;
                        t.classList.toggle('is-active', active);
                        t.setAttribute('aria-selected', active ? 'true' : 'false');
                    });
                    panels.forEach((p) => {
                        p.hidden = target !== 'all' && p.dataset.tabPanel !== target;
                    });
                });
            });
        })();
    </script>
@endsection
