@extends('crm.layout')

@section('title', 'وظایف و پیگیری‌ها')

@section('content')
    @php
        $fa = fn ($n) => \App\Crm\Activity\ActivityTime::toPersianDigits((string) $n);
        $tz = \App\Crm\Activity\ActivityTime::TIMEZONE;
        $todayDay = \Carbon\CarbonImmutable::now($tz)->startOfDay();
        $params = array_filter(['q' => $query, 'assigned_user_id' => $assigneeId ?? null, 'kind' => $kind ?? null], fn ($v) => $v !== null && $v !== '');
        $filtersActive = $params !== [];
        $tabs = ['open' => 'انجام‌نشده', 'overdue' => 'معوق', 'today' => 'امروز', 'planned' => 'برنامه‌ریزی‌شده', 'scheduled' => 'در انتظار', 'completed' => 'انجام‌شده', 'all' => 'همه'];
        $priorityTone = ['urgent' => 'crm-badge-danger', 'important' => 'crm-badge-warning', 'normal' => ''];
        $assigneeName = $assignees->firstWhere('id', $assigneeId ?? 0)?->name;
        $statLink = fn ($st) => route('crm.follow-ups.index', array_merge($params, ['status' => $st]));
    @endphp

    <div class="fu-page">
    <div class="crm-page-head">
        <div class="crm-page-title-wrap">
            <!-- <h1 class="crm-page-title">وظایف و پیگیری‌ها</h1> -->
            <p class="crm-page-sub">برنامه‌ها و نتیجهٔ پیگیری‌های مشتریان؛ پیگیری‌های معوق را اول ببینید و همان‌جا تکمیل کنید.</p>
        </div>
    </div>

    <div class="ix-stats">
        <a class="ix-stat ix-stat--danger @if ($status === 'overdue') is-current @endif" href="{{ $statLink('overdue') }}"><span class="ix-stat__num">{{ $fa($stats['overdue']) }}</span><span class="ix-stat__label">معوق</span></a>
        <a class="ix-stat ix-stat--warn @if ($status === 'today') is-current @endif" href="{{ $statLink('today') }}"><span class="ix-stat__num">{{ $fa($stats['today']) }}</span><span class="ix-stat__label">امروز</span></a>
        <a class="ix-stat @if ($status === 'open') is-current @endif" href="{{ $statLink('open') }}"><span class="ix-stat__num">{{ $fa($stats['open']) }}</span><span class="ix-stat__label">کل انجام‌نشده</span></a>
        <a class="ix-stat ix-stat--ok @if ($status === 'completed') is-current @endif" href="{{ $statLink('completed') }}"><span class="ix-stat__num">{{ $fa($stats['done_week']) }}</span><span class="ix-stat__label">انجام‌شده در ۷ روز اخیر</span></a>
    </div>

    <section class="crm-card" aria-label="فهرست پیگیری‌ها">
        <div class="crm-card-head fu-head">
            <h2 class="crm-card-title">فهرست پیگیری‌ها</h2>
            <nav class="fu-tabs" aria-label="فیلتر وضعیت پیگیری">
                @foreach ($tabs as $key => $label)
                    <a href="{{ route('crm.follow-ups.index', array_merge($params, ['status' => $key])) }}" @if ($status === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        </div>

        <form method="GET" action="{{ route('crm.follow-ups.index') }}" class="ix-toolbar fu-toolbar" id="fu-filters" role="search">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="ix-tool ix-tool--search">
                <label class="crm-label" for="fu-q">جست‌وجو</label>
                <div class="ix-search">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input class="crm-input" id="fu-q" name="q" type="search" value="{{ $query }}" placeholder="عنوان پیگیری یا نام مشتری…">
                </div>
            </div>
            @if ($assignees->isNotEmpty())
                <div class="ix-tool">
                    <label class="crm-label" for="fu-assignee">مسئول پیگیری</label>
                    <select class="crm-select" id="fu-assignee" name="assigned_user_id">
                        <option value="">همهٔ مسئولان</option>
                        @foreach ($assignees as $assignee)
                            <option value="{{ $assignee->id }}" @selected((string) ($assigneeId ?? '') === (string) $assignee->id)>{{ $assignee->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="ix-tool">
                <label class="crm-label" for="fu-kind">نوع پیگیری</label>
                <select class="crm-select" id="fu-kind" name="kind">
                    <option value="">همه</option>
                    @foreach (\App\Crm\Activity\ActivityLabels::FOLLOW_UP_KINDS as $kindValue => $kindLabel)
                        <option value="{{ $kindValue }}" @selected(($kind ?? '') === $kindValue)>{{ $kindLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ix-tool ix-tool--btn"><button type="submit" class="crm-btn crm-btn-primary crm-btn-sm">جست‌وجو</button></div>
        </form>

        @if ($filtersActive)
            <div class="ix-active" aria-label="فیلترهای فعال">
                <span class="ix-active__title">فیلترهای فعال:</span>
                @if ($query !== '')<a class="ix-tag" href="{{ route('crm.follow-ups.index', array_merge(array_diff_key($params, ['q' => 1]), ['status' => $status])) }}">«{{ $query }}» <b aria-hidden="true">×</b><span class="sr-only">حذف</span></a>@endif
                @if (!empty($assigneeId))<a class="ix-tag" href="{{ route('crm.follow-ups.index', array_merge(array_diff_key($params, ['assigned_user_id' => 1]), ['status' => $status])) }}">{{ $assigneeName }} <b aria-hidden="true">×</b><span class="sr-only">حذف</span></a>@endif
                @if (!empty($kind))<a class="ix-tag" href="{{ route('crm.follow-ups.index', array_merge(array_diff_key($params, ['kind' => 1]), ['status' => $status])) }}">{{ \App\Crm\Activity\ActivityLabels::FOLLOW_UP_KINDS[$kind] }} <b aria-hidden="true">×</b><span class="sr-only">حذف</span></a>@endif
                <a class="ix-clear" href="{{ route('crm.follow-ups.index', ['status' => $status]) }}">پاک کردن همه</a>
            </div>
        @endif

        @include('crm.activity.follow-up-list')
        @include('crm.activity.interaction-pager', ['pager' => $followUps, 'noun' => 'پیگیری'])
    </section>
    </div>
@endsection
