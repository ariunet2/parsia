@extends('crm.layout')

@section('title', 'گزارش‌ها و تحلیل | عملکرد کارشناسان')

@section('content')
    <div class="page-heading">
        <div>
            <h1>عملکرد کارشناسان</h1>
            <p class="muted">مجموع تماس‌ها در تمام دوره و پیگیری‌های معوق در حال حاضر</p>
        </div>
    </div>

    @if (session('status'))
        <p class="notice" role="status">{{ session('status') }}</p>
    @endif

    <section class="panel" aria-labelledby="saved-reports-title">
        <h2 id="saved-reports-title">گزارش‌های ذخیره‌شده</h2>
        @forelse ($savedReports as $saved)
            <article class="record">
                <div class="record__head">
                    <h3>{{ $saved->name }}</h3>
                    <a href="{{ route('crm.saved-reports.open', $saved) }}">باز کردن گزارش زنده</a>
                </div>
                <form method="post" action="{{ route('crm.saved-reports.destroy', $saved) }}">
                    @csrf
                    @method('delete')
                    <button type="submit">حذف</button>
                </form>
            </article>
        @empty
            <p class="muted">هنوز گزارشی ذخیره نشده است.</p>
        @endforelse
    </section>

    <section class="panel" aria-labelledby="report-filters-title">
        <h2 id="report-filters-title">فیلتر گزارش عملکرد</h2>
        <form method="get" action="{{ route('crm.bi.index') }}">
            <label for="report-user-filter">کارشناس</label>
            <select id="report-user-filter" name="filters[user_id]">
                <option value="">همهٔ کارشناسان مجاز</option>
                @foreach ($filterExperts as $filterExpert)
                    <option value="{{ $filterExpert->id }}" @selected((string) ($filters['user_id'] ?? '') === (string) $filterExpert->id)>{{ $filterExpert->name }}</option>
                @endforeach
            </select>
            <button type="submit">اعمال فیلتر</button>
        </form>
        <form method="post" action="{{ route('crm.saved-reports.store') }}">
            @csrf
            <input type="hidden" name="report_type" value="performance">
            @if (! empty($filters['user_id']))
                <input type="hidden" name="filters[user_id]" value="{{ $filters['user_id'] }}">
            @endif
            <label for="saved-report-name">نام گزارش</label>
            <input id="saved-report-name" name="name" maxlength="120" required value="{{ old('name') }}">
            <button type="submit">ذخیرهٔ این تنظیمات</button>
            @error('name') <p class="form-error">{{ $message }}</p> @enderror
            @error('filters.user_id') <p class="form-error">{{ $message }}</p> @enderror
        </form>
    </section>

    <section class="panel" aria-labelledby="performance-list-title">
        <h2 id="performance-list-title">کارشناسان</h2>
        @forelse ($experts as $expert)
            @php($targets = $suggestedTargets[$expert->id] ?? [])
            <article class="record">
                <div class="record__head">
                    <h3>{{ $expert->name }}</h3>
                    @if ($isManager)
                        <a href="{{ route('crm.follow-ups.index', ['status' => 'overdue', 'assigned_user_id' => $expert->id]) }}">پیگیری‌های معوق</a>
                    @endif
                </div>
                <dl class="summary-grid">
                    <div class="summary-card">
                        <dt>تماس ثبت‌شده در تمام دوره</dt>
                        <dd>{{ $expert->call_count }}</dd>
                    </div>
                    <div class="summary-card">
                        <dt>پیگیری معوق در حال حاضر</dt>
                        <dd>{{ $expert->overdue_count }}</dd>
                    </div>
                    @if (is_array($targets) && array_key_exists('call_count', $targets))
                        <div class="summary-card">
                            <dt>هدف پیشنهادی تماس</dt>
                            <dd>{{ $targets['call_count'] }}</dd>
                        </div>
                    @endif
                    @if (is_array($targets) && array_key_exists('overdue_count', $targets))
                        <div class="summary-card">
                            <dt>هدف پیشنهادی پیگیری معوق</dt>
                            <dd>{{ $targets['overdue_count'] }}</dd>
                        </div>
                    @endif
                </dl>
                @if ($targets === [])
                    <p class="muted">هدف پیشنهادی ثبت نشده است.</p>
                @endif
            </article>
        @empty
            <p class="muted">اطلاعاتی برای نمایش عملکرد کارشناسان در دسترس نیست.</p>
        @endforelse
    </section>
@endsection
