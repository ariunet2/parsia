@extends('crm.layout')

@use('App\Crm\Activity\ActivityTime')
@use('App\Crm\Reporting\BiFormat')

@section('title', 'هشدارهای فروش')

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <a href="{{ route('crm.bi.overview') }}">تحلیل BI</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <span aria-current="page">هشدارهای فروش</span>
@endsection

@section('subtitle', 'هشدارهای موتور تحلیل با امکان تبدیل به وظیفهٔ پیگیری یا فرصت فروش')

@section('actions')
    <a class="crm-btn" href="{{ route('crm.bi.overview') }}">
        <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#arrow-right"></use></svg>
        بازگشت به نمای کلی
    </a>
@endsection

@section('content')
    <form method="GET" action="{{ request()->url() }}" class="crm-filter-bar" aria-label="فیلتر هشدارها">
        <div class="crm-field" style="min-width: 180px">
            <label class="crm-label" for="status">وضعیت</label>
            <select class="crm-select" id="status" name="status">
                @foreach (['open' => 'باز', 'dismissed' => 'کنار گذاشته', 'converted' => 'تبدیل‌شده', 'all' => 'همه'] as $key => $label)
                    <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="crm-field" style="min-width: 180px">
            <label class="crm-label" for="severity">اهمیت</label>
            <select class="crm-select" id="severity" name="severity">
                <option value="">همه</option>
                @foreach (['critical' => 'بحرانی', 'important' => 'مهم', 'info' => 'اطلاع‌رسانی'] as $key => $label)
                    <option value="{{ $key }}" @selected($severity === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="crm-btn crm-btn-primary">
            <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#filter"></use></svg>
            اعمال
        </button>
    </form>

    <div class="crm-card">
        <div class="crm-card-head"><h2 class="crm-card-title">{{ BiFormat::number($alerts->count()) }} هشدار</h2></div>
        @forelse ($alerts as $alert)
            <div style="padding: 14px 18px; border-bottom: 1px solid var(--border); display: flex; flex-direction: column; gap: 8px">
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap">
                    <span class="crm-badge {{ match ($alert->severity) { 'critical' => 'crm-badge-danger', 'important' => 'crm-badge-warning', default => 'crm-badge-info' } }}">{{ match ($alert->severity) { 'critical' => 'بحرانی', 'important' => 'مهم', default => 'اطلاع‌رسانی' } }}</span>
                    <a href="{{ route('crm.customers.show', $alert->customer_id) }}" style="font-weight: 700">{{ $alert->customer?->display_name ?? 'مشتری حذف‌شده' }}</a>
                    <span class="crm-page-sub">— {{ $alert->title }}</span>
                </div>
                <p class="crm-page-sub">{{ $alert->reason }}</p>
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap">
                    <span class="crm-badge">کارشناس: {{ $alert->assignedUser?->name ?? '—' }}</span>
                    <span class="crm-badge">ثبت: <x-jalali-date :value="$alert->generated_at" /></span>
                    @if ($alert->status !== 'open')
                        <span class="crm-badge">{{ ['converted' => 'تبدیل‌شده', 'dismissed' => 'کنار گذاشته'][$alert->status] ?? $alert->status }}</span>
                    @endif
                </div>
                @if ($alert->status === 'open' && $canAssign)
                    <div class="crm-actions" style="padding-top: 2px">
                        <form method="POST" action="{{ route('crm.bi.alerts.convert', $alert) }}">
                            @csrf
                            <input type="hidden" name="target" value="follow_up">
                            <button type="submit" class="crm-btn crm-btn-sm crm-btn-soft">
                                <svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#tasks"></use></svg>
                                تبدیل به پیگیری
                            </button>
                        </form>
                        <form method="POST" action="{{ route('crm.bi.alerts.convert', $alert) }}">
                            @csrf
                            <input type="hidden" name="target" value="opportunity">
                            <button type="submit" class="crm-btn crm-btn-sm crm-btn-soft">
                                <svg class="crm-icon crm-icon-sm" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#opportunities"></use></svg>
                                تبدیل به فرصت فروش
                            </button>
                        </form>
                        <form method="POST" action="{{ route('crm.bi.alerts.dismiss', $alert) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="crm-btn crm-btn-sm crm-btn-ghost">کنار گذاشتن</button>
                        </form>
                    </div>
                @endif
            </div>
        @empty
            <div class="crm-empty">
                <span class="crm-empty-icon"><svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#check-circle"></use></svg></span>
                <strong>هشداری در این وضعیت وجود ندارد</strong>
                <span class="crm-page-sub">موتور تحلیل به‌صورت زمان‌بندی‌شده هشدارهای جدید تولید می‌کند</span>
            </div>
        @endforelse
    </div>
@endsection
