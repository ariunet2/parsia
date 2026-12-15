@extends('crm.layout')

@section('title', 'تماس‌ها و مکالمات')

@section('content')
    <div class="page-heading">
        <div><h1>تماس‌ها و مکالمات</h1><p class="muted">گزارش تعامل‌های ثبت‌شده با مشتریان</p></div>
    </div>
    <section class="panel" aria-label="جست‌وجوی تعامل‌ها">
        <form method="GET" action="{{ route('crm.interactions.index') }}">
            <div class="filter-row">
                <div class="field">
                    <label for="interaction-query">جست‌وجو</label>
                    <input id="interaction-query" name="q" type="search" value="{{ $query }}" placeholder="موضوع یا نام مشتری">
                </div>
                <div class="field">
                    <label for="interaction-type">نوع ارتباط</label>
                    <select id="interaction-type" name="type">
                        <option value="">همهٔ انواع</option>
                        @foreach (\App\Crm\Activity\ActivityLabels::TYPES as $value => $label)
                            <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit">جست‌وجو</button>
            </div>
        </form>
    </section>
    <section class="panel" aria-label="فهرست تعامل‌ها">
        @include('crm.activity.interaction-list')
        @if ($interactions->hasPages())
            <div class="pagination">{{ $interactions->withQueryString()->links() }}</div>
        @endif
    </section>
@endsection
