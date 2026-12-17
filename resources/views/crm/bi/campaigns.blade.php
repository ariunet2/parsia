@extends('crm.layout')

@use('App\Crm\Activity\ActivityTime')
@use('App\Crm\Reporting\BiFormat')

@section('title', 'کمپین فعال‌سازی مشتریان غیرفعال')

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <a href="{{ route('crm.bi.overview') }}">تحلیل BI</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <span aria-current="page">کمپین فعال‌سازی</span>
@endsection

@section('subtitle', 'ساخت کمپین گروهی تماس با مشتریان غیرفعال و اندازه‌گیری بازگشت به خرید')

@section('content')
    @if ($canAssign)
        <div class="crm-card">
            <div class="crm-card-head">
                <h2 class="crm-card-title">ساخت کمپین جدید</h2>
            </div>
            <div class="crm-card-body">
                <form method="POST" action="{{ route('crm.bi.campaigns.store') }}" class="crm-form-stack">
                    @csrf
                    <div class="crm-form-grid">
                        <div class="crm-field">
                            <label class="crm-label" for="title">عنوان کمپین <span class="crm-req" aria-hidden="true">*</span></label>
                            <input class="crm-input" id="title" type="text" name="title" value="{{ old('title') }}" required>
                        </div>
                        <x-jalali-picker name="due_on" :value="old('due_on')" label="تاریخ تماس" required />
                        <div class="crm-field">
                            <label class="crm-label" for="measure_days">پنجرهٔ سنجش بازگشت (روز)</label>
                            <input class="crm-input" id="measure_days" type="number" name="measure_days" value="{{ old('measure_days', 30) }}" min="7" max="365">
                        </div>
                    </div>
                    <div class="crm-field">
                        <label class="crm-label" for="customer_ids">انتخاب مشتریان <span class="crm-req" aria-hidden="true">*</span></label>
                        <select class="crm-select" id="customer_ids" name="customer_ids[]" multiple size="8" required>
                            @foreach (\App\Models\Customer::query()->visibleTo(auth()->user())->orderBy('display_name')->limit(500)->get() as $customer)
                                <option value="{{ $customer->id }}">{{ $customer->display_name }}</option>
                            @endforeach
                        </select>
                        <p class="crm-field-hint">با نگه‌داشتن Ctrl یا کلید فرمان چند مشتری را انتخاب کنید.</p>
                    </div>
                    <div class="crm-field">
                        <label class="crm-label" for="notes">یادداشت</label>
                        <textarea class="crm-textarea" id="notes" name="notes" placeholder="موضوع تماس با مشتریان">{{ old('notes') }}</textarea>
                    </div>
                    <div class="crm-actions">
                        <button type="submit" class="crm-btn crm-btn-primary">
                            <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#megaphone"></use></svg>
                            ساخت کمپین و تخصیص تماس‌ها
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="crm-card">
        <div class="crm-card-head"><h2 class="crm-card-title">کمپین‌های پیشین</h2></div>
        <div class="crm-table-wrap">
            <table class="crm-table">
                <thead><tr><th>عنوان</th><th>تعداد هدف</th><th>تاریخ تماس</th><th>سنجش (روز)</th><th></th></tr></thead>
                <tbody>
                    @forelse ($campaigns as $campaign)
                        <tr>
                            <td style="font-weight: 700">{{ $campaign->title }}</td>
                            <td>{{ BiFormat::number($campaign->targets_count) }}</td>
                            <td><x-jalali-date :value="$campaign->due_on" /></td>
                            <td>{{ BiFormat::number($campaign->measure_days) }}</td>
                            <td><a class="crm-btn crm-btn-sm" href="{{ route('crm.bi.campaigns.view', $campaign) }}">گزارش کمپین</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="crm-empty">
                            <span class="crm-empty-icon"><svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#megaphone"></use></svg></span>
                            هنوز کمپینی ساخته نشده است
                        </div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
