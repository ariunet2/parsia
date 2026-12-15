@extends('crm.layout')

@section('title', 'تاریخچه فعالیت‌ها')

@section('head')
    @parent
    <link rel="stylesheet" href="{{ url('crm-activity-history.css') }}">
@endsection

@section('content')
    @php
        $eventLabels = [
            'model.created' => 'ایجاد',
            'model.updated' => 'ویرایش',
            'model.deleted' => 'حذف',
            'session.login' => 'ورود',
            'session.logout' => 'خروج',
        ];
        $entityLabels = [
            'session' => 'نشست',
            'User' => 'کاربر',
            'Role' => 'نقش',
            'Customer' => 'مشتری',
            'CustomerInteraction' => 'ارتباط با مشتری',
            'CustomerFollowUp' => 'پیگیری',
            'SalesPipeline' => 'مسیر فروش',
            'SalesStage' => 'مرحله فروش',
            'SalesOpportunity' => 'فرصت فروش',
            'SavedReport' => 'گزارش ذخیره‌شده',
            'AccountingSource' => 'منبع حسابداری',
            'AccountingSyncRun' => 'همگام‌سازی حسابداری',
        ];
    @endphp

    <div class="activity-history">
        <header class="activity-history__heading">
            <span class="activity-history__icon" aria-hidden="true">
                <svg><use href="{{ url('crm-icons.svg') }}#tasks"></use></svg>
            </span>
            <div>
                <h1 id="activity-history-title">تاریخچه فعالیت‌ها</h1>
                <p>سوابق ورود، خروج و تغییرات ثبت‌شده در سامانه</p>
            </div>
        </header>

        <section class="activity-history__panel" aria-labelledby="activity-history-title">
            @if ($activityLogs->isNotEmpty())
                <div class="activity-history__summary">
                    <span>فعالیت‌های ثبت‌شده</span>
                    <span class="badge">{{ number_format($activityLogs->total()) }} فعالیت</span>
                </div>
                <table class="activity-history__table" role="table" aria-labelledby="activity-history-title">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th scope="col" role="columnheader">تاریخ و ساعت</th>
                            <th scope="col" role="columnheader">کاربر</th>
                            <th scope="col" role="columnheader">فعالیت</th>
                            <th scope="col" role="columnheader">رکورد</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        @foreach ($activityLogs as $entry)
                            <tr role="row">
                                <td role="cell">
                                    <span class="activity-history__label" aria-hidden="true">تاریخ و ساعت</span>
                                    <time class="activity-history__time" datetime="{{ $entry->occurred_at->toAtomString() }}">
                                        {{ \App\Crm\Activity\ActivityTime::format($entry->occurred_at) }}
                                    </time>
                                </td>
                                <td role="cell">
                                    <span class="activity-history__label" aria-hidden="true">کاربر</span>
                                    <bdi>{{ $entry->actor?->name ?? 'سامانه یا کاربر حذف‌شده' }}</bdi>
                                </td>
                                <td role="cell">
                                    <span class="activity-history__label" aria-hidden="true">فعالیت</span>
                                    <span class="badge activity-history__event">{{ $eventLabels[$entry->event] ?? $entry->event }}</span>
                                </td>
                                <td role="cell">
                                    <span class="activity-history__label" aria-hidden="true">رکورد</span>
                                    <span>
                                        {{ $entityLabels[$entry->entity_type] ?? $entry->entity_type }}
                                        @if ($entry->entity_id !== null)
                                            <bdi class="activity-history__id">#{{ $entry->entity_id }}</bdi>
                                        @endif
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="activity-history__empty">
                    <span class="activity-history__icon" aria-hidden="true">
                        <svg><use href="{{ url('crm-icons.svg') }}#tasks"></use></svg>
                    </span>
                    <p>{{ $activityLogs->total() ? 'این صفحه فعالیتی ندارد.' : 'هنوز فعالیتی ثبت نشده است.' }}</p>
                    @if ($activityLogs->total())
                        <a href="{{ $activityLogs->url(1) }}">بازگشت به صفحهٔ اول</a>
                    @endif
                </div>
            @endif

            @if ($activityLogs->hasPages())
                <nav class="activity-history__pagination" aria-label="صفحه‌های تاریخچه">
                    <span>صفحهٔ {{ $activityLogs->currentPage() }} از {{ $activityLogs->lastPage() }}</span>
                    <div>
                        @if ($activityLogs->previousPageUrl())
                            <a class="button-link button-link--secondary" rel="prev" href="{{ $activityLogs->previousPageUrl() }}">صفحه قبل</a>
                        @endif
                        @if ($activityLogs->nextPageUrl())
                            <a class="button-link button-link--secondary" rel="next" href="{{ $activityLogs->nextPageUrl() }}">صفحه بعد</a>
                        @endif
                    </div>
                </nav>
            @endif
        </section>
    </div>
@endsection
