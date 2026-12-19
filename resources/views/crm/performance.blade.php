@extends('crm.layout')

@use('App\Crm\Activity\ActivityTime')

@section('title', 'گزارش‌ها و تحلیل | عملکرد کارشناسان')
@section('subtitle', 'مجموع تماس‌ها در تمام دوره و پیگیری‌های معوق در حال حاضر')

@section('content')
    @php
        $d = fn ($n) => ActivityTime::toPersianDigits($n);
        $sortUrl = function (string $col) use ($sort, $dir) {
            $next = $sort === $col ? ($dir === 'asc' ? 'desc' : 'asc') : ($col === 'name' ? 'asc' : 'desc');
            return request()->fullUrlWithQuery(['sort' => $col, 'dir' => $next]);
        };
        $arrow = fn (string $col) => $sort === $col ? ($dir === 'asc' ? '▲' : '▼') : '';
        $maxCalls = max(1, (int) $experts->max('call_count'));
    @endphp

    @if (session('status'))
        <p class="notice" role="status">{{ session('status') }}</p>
    @endif

    <div class="crm-stats crm-perf-stats">
        <div class="crm-stat">
            <div class="crm-stat-top"><span class="crm-stat-label">کارشناسان</span></div>
            <div class="crm-stat-value">{{ $d($totals->experts) }}</div>
        </div>
        <div class="crm-stat">
            <div class="crm-stat-top"><span class="crm-stat-label">مجموع تماس‌ها</span></div>
            <div class="crm-stat-value">{{ $d($totals->call_count) }}</div>
        </div>
        <div class="crm-stat crm-perf-stat-danger">
            <div class="crm-stat-top"><span class="crm-stat-label">پیگیری معوق</span></div>
            <div class="crm-stat-value">{{ $d($totals->overdue_count) }}</div>
        </div>
    </div>

    <div class="crm-perf-layout">
        <div class="crm-card crm-perf-main">
            <div class="crm-card-head">
                <h2 class="crm-card-title">کارشناسان</h2>
                <form method="get" action="{{ route('crm.bi.index') }}" class="crm-perf-filter" aria-label="فیلتر گزارش عملکرد">
                    <input type="hidden" name="sort" value="{{ $sort }}">
                    <input type="hidden" name="dir" value="{{ $dir }}">
                    <select class="crm-select" id="report-user-filter" name="filters[user_id]" aria-label="کارشناس">
                        <option value="">همهٔ کارشناسان مجاز</option>
                        @foreach ($filterExperts as $filterExpert)
                            <option value="{{ $filterExpert->id }}" @selected((string) ($filters['user_id'] ?? '') === (string) $filterExpert->id)>{{ $filterExpert->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="crm-btn crm-btn-primary crm-btn-sm">اعمال فیلتر</button>
                    @if (! empty($filters['user_id']))
                        <a class="crm-btn crm-btn-ghost crm-btn-sm" href="{{ route('crm.bi.index') }}">حذف</a>
                    @endif
                </form>
            </div>
            @if ($experts->isEmpty())
                <div class="crm-empty"><strong>اطلاعاتی برای نمایش عملکرد کارشناسان در دسترس نیست.</strong></div>
            @else
                <div class="crm-table-wrap">
                    <table class="crm-table crm-perf-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th><a class="crm-sort" href="{{ $sortUrl('name') }}">کارشناس {{ $arrow('name') }}</a></th>
                                <th><a class="crm-sort" href="{{ $sortUrl('call_count') }}">تماس ثبت‌شده {{ $arrow('call_count') }}</a></th>
                                <th>هدف تماس</th>
                                <th><a class="crm-sort" href="{{ $sortUrl('overdue_count') }}">پیگیری معوق {{ $arrow('overdue_count') }}</a></th>
                                <th>هدف معوق</th>
                                @if ($isManager)<th class="crm-alert-col-actions">عملیات</th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($experts as $i => $expert)
                                @php
                                    $targets = $suggestedTargets[$expert->id] ?? [];
                                    $callTarget = $targets['call_count'] ?? null;
                                    $overTarget = $targets['overdue_count'] ?? null;
                                    $callPct = $callTarget ? min(100, (int) round($expert->call_count / $callTarget * 100)) : (int) round($expert->call_count / $maxCalls * 100);
                                    $overBad = $overTarget !== null ? $expert->overdue_count > $overTarget : $expert->overdue_count > 0;
                                @endphp
                                <tr>
                                    <td class="crm-nowrap crm-muted-cell">{{ $d($i + 1) }}</td>
                                    <td>
                                        <div class="crm-perf-user">
                                            <span class="crm-avatar" aria-hidden="true">{{ mb_substr($expert->name, 0, 1) }}</span>
                                            <strong>{{ $expert->name }}</strong>
                                        </div>
                                    </td>
                                    <td class="crm-perf-calls">
                                        <div class="crm-perf-num">{{ $d($expert->call_count) }}</div>
                                        <div class="crm-progress" role="progressbar" aria-valuenow="{{ $callPct }}" aria-valuemin="0" aria-valuemax="100"><div class="crm-progress-fill" style="width: {{ $callPct }}%"></div></div>
                                    </td>
                                    <td class="crm-muted-cell">{{ $callTarget !== null ? $d($callTarget) : '—' }}</td>
                                    <td>
                                        <span class="crm-badge {{ $overBad ? 'crm-badge-danger' : 'crm-badge-success' }}">{{ $d($expert->overdue_count) }}</span>
                                    </td>
                                    <td class="crm-muted-cell">{{ $overTarget !== null ? $d($overTarget) : '—' }}</td>
                                    @if ($isManager)
                                        <td class="crm-alert-col-actions">
                                            <a class="crm-btn crm-btn-sm crm-btn-soft" href="{{ route('crm.follow-ups.index', ['status' => 'overdue', 'assigned_user_id' => $expert->id]) }}">پیگیری‌های معوق</a>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <aside class="crm-perf-side">
            <div class="crm-card">
                <div class="crm-card-head"><h2 class="crm-card-title">ذخیرهٔ گزارش (تصویر ثابت)</h2></div>
                <form class="crm-card-body crm-perf-save" method="post" action="{{ route('crm.saved-reports.store') }}">
                    @csrf
                    <input type="hidden" name="report_type" value="performance">
                    @if (! empty($filters['user_id']))
                        <input type="hidden" name="filters[user_id]" value="{{ $filters['user_id'] }}">
                    @endif
                    <label class="crm-label" for="saved-report-name">نام گزارش</label>
                    <input class="crm-input" id="saved-report-name" name="name" maxlength="120" required value="{{ old('name') }}">
                    @error('name') <p class="form-error">{{ $message }}</p> @enderror
                    @error('filters.user_id') <p class="form-error">{{ $message }}</p> @enderror
                    <button type="submit" class="crm-btn crm-btn-primary">ذخیره</button>
                </form>
            </div>

            <div class="crm-card">
                <div class="crm-card-head"><h2 class="crm-card-title">گزارش‌های ذخیره‌شده</h2></div>
                @forelse ($savedReports as $saved)
                    <div class="crm-perf-saved">
                        <a href="{{ route('crm.saved-reports.open', $saved) }}">
                            {{ $saved->name }}
                            @if ($saved->snapshot_at)
                                <small class="crm-page-sub"><x-jalali-date :value="$saved->snapshot_at" /></small>
                            @else
                                <small class="crm-page-sub">زنده</small>
                            @endif
                        </a>
                        <form method="post" action="{{ route('crm.saved-reports.destroy', $saved) }}">
                            @csrf
                            @method('delete')
                            <button type="submit" class="crm-btn crm-btn-sm crm-btn-ghost">حذف</button>
                        </form>
                    </div>
                @empty
                    <div class="crm-card-body"><span class="crm-page-sub">هنوز گزارشی ذخیره نشده است.</span></div>
                @endforelse
            </div>
            @if ($sharedReports->isNotEmpty())
                <div class="crm-card">
                    <div class="crm-card-head"><h2 class="crm-card-title">به اشتراک گذاشته‌شده با من</h2></div>
                    @foreach ($sharedReports as $shared)
                        <div class="crm-perf-saved">
                            <a href="{{ route('crm.saved-reports.show', $shared) }}">
                                {{ $shared->name }}
                                <small class="crm-page-sub">از {{ $shared->user?->name }}</small>
                            </a>
                        </div>
                    @endforeach
                </div>
            @endif
        </aside>
    </div>
@endsection
