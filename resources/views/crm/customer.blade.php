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

@section('content')
    <div class="page-heading">
        <div>
            <a href="{{ route('crm.customers.index') }}">بازگشت به مشتریان</a>
            <h1>{{ $customer->display_name }}</h1>
            @if ($customer->customer_code)<p class="muted">کد مشتری: <bdi>{{ $customer->customer_code }}</bdi></p>@endif
        </div>
        @can('update', $customer)
            <a class="button-link" href="{{ route('crm.customers.edit', $customer) }}">ویرایش پرونده</a>
        @endcan
    </div>

    <section class="panel" aria-labelledby="customer-details-title">
        <h2 id="customer-details-title">اطلاعات پرونده</h2>
        <dl class="customer-details">
            @if ($customer->company_name)
                <dt>شرکت</dt><dd>{{ $customer->company_name }}</dd>
            @endif
            @can('viewContact', $customer)
                <dt>شهر</dt><dd>{{ $customer->city ?: 'ثبت نشده' }}</dd>
                <dt>استان</dt><dd>{{ $customer->province ?: 'ثبت نشده' }}</dd>
                <dt>منطقه</dt><dd>{{ $customer->region ?: 'ثبت نشده' }}</dd>
                <dt>نشانی</dt><dd>{{ $customer->address ?: 'ثبت نشده' }}</dd>
            @endcan
            <dt>کارشناس مسئول</dt><dd>{{ $customer->assignedUser?->name ?? 'بدون کارشناس مسئول' }}</dd>
            @can('viewContact', $customer)
                <dt>تلفن همراه</dt><dd><bdi>{{ $customer->mobile ?: 'ثبت نشده' }}</bdi></dd>
            @endcan
            @foreach ($profileLabels as $key => $label)
                @php $value = $getOptionName($key, data_get($customerProfile, $key)); @endphp
                @if ($value)<dt>{{ $label }}</dt><dd>{{ $value }}</dd>@endif
            @endforeach
            @php $tagIds = collect(data_get($customerProfile, 'tags', [])); @endphp
            @if ($tagIds->isNotEmpty())
                <dt>برچسب‌ها</dt>
                <dd class="choice-row">
                    @foreach ($tagIds as $tagId)
                        <span class="badge">{{ $getOptionName('tag', $tagId) }}</span>
                    @endforeach
                </dd>
            @endif
            @foreach (data_get($customerProfile, 'fields', []) as $fieldId => $fieldValue)
                @php $fieldOption = collect($profileOptions['field'] ?? [])->first(fn ($item) => (string) $item->id === (string) $fieldId); @endphp
                @if ($fieldOption && ($fieldValue !== null && $fieldValue !== ''))
                    <dt>{{ $fieldOption->name }}</dt><dd>{{ $fieldValue }}</dd>
                @endif
            @endforeach
        </dl>
    </section>

    @if ($purchase['summary'] !== null || $purchase['balance'] !== null)
        @php
            $organization = app(\App\Crm\Administration\OrganizationSettings::class);
            $formatMoney = fn ($amount) => $organization->formatMoney($amount);
        @endphp
        <section class="panel" aria-labelledby="customer-purchase-title">
            <h2 id="customer-purchase-title">سوابق خرید از حسابداری</h2>
            @if ($purchase['summary'] !== null)
                <dl class="summary-grid">
                    <div class="summary-card">
                        <dt>مجموع خرید خالص</dt>
                        <dd><bdi>{{ $formatMoney($purchase['summary']['net_sales']) }}</bdi> <span class="muted">{{ $organization->currencyLabel() }}</span></dd>
                    </div>
                    <div class="summary-card">
                        <dt>تعداد فاکتور</dt>
                        <dd>{{ $purchase['summary']['invoice_count'] }}</dd>
                    </div>
                    <div class="summary-card">
                        <dt>میانگین ارزش سفارش</dt>
                        <dd><bdi>{{ $formatMoney($purchase['summary']['average_order_value']) }}</bdi> <span class="muted">{{ $organization->currencyLabel() }}</span></dd>
                    </div>
                    <div class="summary-card">
                        <dt>آخرین خرید</dt>
                        <dd>{{ $purchase['summary']['last_purchase_at'] }}</dd>
                    </div>
                    @if ($purchase['balance'] !== null)
                        <div class="summary-card">
                            <dt>ماندهٔ حساب</dt>
                            <dd><bdi>{{ $formatMoney($purchase['balance']['amount']) }}</bdi> <span class="muted">{{ $organization->currencyLabel() }} — {{ $purchase['balance']['source_name'] }}</span></dd>
                        </div>
                    @endif
                </dl>
            @endif
            @if ($purchase['invoices'] !== [])
                <div class="record-list">
                    @foreach ($purchase['invoices'] as $invoice)
                        <article class="record">
                            <div class="record__head">
                                <strong>{{ $invoice['document_type'] === 'return' ? 'برگشت فروش' : 'فاکتور فروش' }}{{ $invoice['number'] !== null ? ' شمارهٔ '.ltrim($invoice['number'], '0') : '' }}</strong>
                                <span class="muted">{{ $invoice['jalali_date'] }}{{ $invoice['agent_name'] !== null ? ' — '.$invoice['agent_name'] : '' }}</span>
                            </div>
                            <p class="record__body"><bdi>{{ $formatMoney($invoice['net_amount']) }}</bdi> {{ $organization->currencyLabel() }}</p>
                        </article>
                    @endforeach
                </div>
            @elseif ($purchase['summary'] === null)
                <p class="muted">هنوز خریدی از حسابداری برای این مشتری ثبت نشده است.</p>
            @endif
            @if ($purchase['favorite_products'] !== [])
                <h3>کالاهای مورد علاقه</h3>
                <ul class="record-list">
                    @foreach ($purchase['favorite_products'] as $product)
                        <li class="record">
                            <strong>{{ $product['name'] }}</strong>
                            <span class="muted">— <bdi>{{ $formatMoney($product['net_amount']) }}</bdi> {{ $organization->currencyLabel() }} / {{ rtrim(rtrim(number_format($product['quantity'], 3), '0'), '.') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    <section class="panel" aria-labelledby="customer-notes-title">
        <h2 id="customer-notes-title">یادداشت‌های پرونده</h2>
        @if ($errors->any())
            <div class="errors" role="alert"><p>یادداشت ذخیره نشد. {{ $errors->first('body') }}</p></div>
        @endif
        <form method="POST" action="{{ route('crm.customers.notes.store', $customer) }}">
            @csrf
            <div class="field">
                <label for="customer-note-body">یادداشت جدید</label>
                <textarea id="customer-note-body" name="body" required @if ($errors->has('body')) aria-invalid="true" aria-describedby="customer-note-error" @endif>{{ old('body') }}</textarea>
                @if ($errors->has('body'))<span id="customer-note-error" class="danger-text">{{ $errors->first('body') }}</span>@endif
            </div>
            <div class="form-actions"><button type="submit">ثبت یادداشت</button></div>
        </form>
        <div class="record-list">
            @forelse ($notes as $note)
                <article class="record">
                    <div class="record__head">
                        <strong>{{ $note->author?->name ?? 'کاربر ناشناس' }}</strong>
                        <time class="muted" datetime="{{ $note->created_at?->toIso8601String() }}">{{ $note->created_at?->format('Y/m/d H:i') }}</time>
                    </div>
                    <p class="record__body">{{ $note->body }}</p>
                </article>
            @empty
                <p class="muted">هنوز یادداشتی برای این پرونده ثبت نشده است.</p>
            @endforelse
        </div>
        @if ($notes->hasPages())
            <div class="pagination">{{ $notes->links() }}</div>
        @endif
    </section>

    @if ($activity)
        <section aria-labelledby="activity-summary-title">
            <h2 id="activity-summary-title">خلاصهٔ ارتباط و پیگیری</h2>
            <dl class="summary-grid">
                <div class="summary-card">
                    <dt>آخرین تماس</dt>
                    <dd>
                        @if ($activity['lastContact'])
                            {{ \App\Crm\Activity\ActivityTime::format($activity['lastContact']->occurred_at) }}
                        @else
                            هنوز تماسی ثبت نشده است
                        @endif
                    </dd>
                </div>
                <div class="summary-card">
                    <dt>تعامل آخر</dt>
                    <dd>
                        @if ($activity['latestInteraction'])
                            {{ $activity['latestInteraction']->subject }}
                            <span class="muted">({{ \App\Crm\Activity\ActivityLabels::TYPES[$activity['latestInteraction']->type] ?? $activity['latestInteraction']->type }}، وضعیت ارتباط: {{ \App\Crm\Activity\ActivityLabels::OUTCOMES[$activity['latestInteraction']->outcome] ?? $activity['latestInteraction']->outcome }})</span>
                        @else
                            تعاملی ثبت نشده است
                        @endif
                    </dd>
                </div>
                <div class="summary-card">
                    <dt>پیگیری بعدی</dt>
                    <dd>
                        @if ($activity['nextFollowUp'])
                            {{ $activity['nextFollowUp']->title }}<br>
                            {{ \App\Crm\Activity\ActivityTime::format($activity['nextFollowUp']->due_at) }}
                        @else
                            پیگیری برنامه‌ریزی نشده است
                        @endif
                    </dd>
                </div>
            </dl>
        </section>

        @if ($activity['canCreate'])
            <div class="activity-grid">
                @include('crm.activity.interaction-form')
                @include('crm.activity.follow-up-form')
            </div>
        @endif

        <div class="activity-grid">
            <section class="panel" aria-labelledby="customer-interactions-title">
                <h2 id="customer-interactions-title">تاریخچهٔ تعامل‌ها</h2>
                @include('crm.activity.interaction-list', ['interactions' => $activity['interactions']])
                @if ($activity['interactions']->hasPages())<div class="pagination">{{ $activity['interactions']->links() }}</div>@endif
            </section>
            <section class="panel" aria-labelledby="customer-follow-ups-title">
                <h2 id="customer-follow-ups-title">تاریخچهٔ پیگیری‌ها</h2>
                @include('crm.activity.follow-up-list', ['followUps' => $activity['followUps']])
                @if ($activity['followUps']->hasPages())<div class="pagination">{{ $activity['followUps']->links() }}</div>@endif
            </section>
        </div>
    @endif
@endsection
