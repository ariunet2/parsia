@extends('crm.layout')

@section('title', $customer->display_name)

@section('content')
    <a href="{{ route('crm.customers.index') }}">بازگشت به مشتریان</a>
    <div class="page-heading">
        <div><h1>{{ $customer->display_name }}</h1></div>
    </div>
    <dl class="panel">
        <dt>شهر</dt>
        <dd>{{ $customer->city ?? 'ثبت نشده' }}</dd>
        <dt>کارشناس مسئول</dt>
        <dd>{{ $customer->assignedUser?->name ?? 'بدون مسئول' }}</dd>
        @can('viewContact', $customer)
            <dt>تلفن</dt>
            <dd><bdi>{{ $customer->phone ?? 'ثبت نشده' }}</bdi></dd>
        @endcan
    </dl>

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
                            هنوز تماسی ثبت نشده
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
                            تعاملی ثبت نشده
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
                            پیگیری برنامه‌ریزی نشده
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
                @if ($activity['interactions']->hasPages())
                    <div class="pagination">{{ $activity['interactions']->links() }}</div>
                @endif
            </section>
            <section class="panel" aria-labelledby="customer-follow-ups-title">
                <h2 id="customer-follow-ups-title">تاریخچهٔ پیگیری‌ها</h2>
                @include('crm.activity.follow-up-list', ['followUps' => $activity['followUps']])
                @if ($activity['followUps']->hasPages())
                    <div class="pagination">{{ $activity['followUps']->links() }}</div>
                @endif
            </section>
        </div>
    @endif
@endsection
