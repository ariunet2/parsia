@extends('crm.layout')

@section('title', 'وظایف و پیگیری‌ها')

@section('content')
    <div class="page-heading">
        <div><h1>وظایف و پیگیری‌ها</h1><p class="muted">برنامه‌ها و نتیجه‌های پیگیری مشتریان</p></div>
    </div>
    <section class="panel" aria-label="جست‌وجو و فیلتر پیگیری‌ها">
        <form method="GET" action="{{ route('crm.follow-ups.index') }}">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="filter-row">
                <div class="field">
                    <label for="follow-up-query">جست‌وجو</label>
                    <input id="follow-up-query" name="q" type="search" value="{{ $query }}" placeholder="عنوان یا نام مشتری">
                </div>
                @if ($assignees->isNotEmpty())
                    <div class="field">
                        <label for="follow-up-assignee-filter">مسئول پیگیری</label>
                        <select id="follow-up-assignee-filter" name="assigned_user_id">
                            <option value="">همهٔ مسئولان</option>
                            @foreach ($assignees as $assignee)
                                <option value="{{ $assignee->id }}" @selected((string) ($assigneeId ?? '') === (string) $assignee->id)>{{ $assignee->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="field">
                    <label for="follow-up-kind-filter">نوع پیگیری</label>
                    <select id="follow-up-kind-filter" name="kind">
                        <option value="">همهٔ انواع</option>
                        @foreach (\App\Crm\Activity\ActivityLabels::FOLLOW_UP_KINDS as $kindValue => $kindLabel)
                            <option value="{{ $kindValue }}" @selected(($kind ?? '') === $kindValue)>{{ $kindLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit">جست‌وجو</button>
            </div>
        </form>
        <nav class="filter-buttons" aria-label="فیلتر وضعیت پیگیری">
            @foreach (['all' => 'همه', 'today' => 'امروز', 'overdue' => 'معوق', 'planned' => 'برنامه‌ریزی‌شده', 'scheduled' => 'در انتظار', 'open' => 'انجام‌نشده', 'completed' => 'انجام‌شده'] as $key => $label)
                <a href="{{ route('crm.follow-ups.index', ['status' => $key, 'q' => $query, 'assigned_user_id' => $assigneeId ?? null, 'kind' => $kind ?? null]) }}" @if ($status === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </section>
    <section class="panel" aria-label="فهرست پیگیری‌ها">
        @include('crm.activity.follow-up-list')
        @if ($followUps->hasPages())
            <div class="pagination">{{ $followUps->withQueryString()->links() }}</div>
        @endif
    </section>
@endsection
