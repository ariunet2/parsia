@extends('crm.layout')

@section('title', 'مرکز اعلان‌ها')

@section('content')
    <div class="page-heading">
        <div>
            <h1>مرکز اعلان‌ها</h1>
        </div>
    </div>

    <section class="panel" aria-label="فیلتر اعلان‌ها">
        <nav class="filter-buttons" aria-label="فیلتر وضعیت اعلان">
            @foreach (['all' => 'همه', 'unread' => 'خوانده‌نشده', 'read' => 'خوانده‌شده'] as $key => $label)
                <a href="{{ route('crm.notifications.index', ['status' => $key]) }}" @if ($status === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </section>

    <section class="panel" aria-label="گزارش‌های آماده">
        <h2>گزارش‌های آماده</h2>
        @forelse ($reportNotices ?? [] as $notice)
            <p>
                <a href="{{ route('crm.reports.show', $notice->custom_report_id) }}">{{ $notice->title }}</a>
            </p>
        @empty
            <p class="muted">گزارش تازه‌ای اعلام نشده است.</p>
        @endforelse
    </section>
        @if ($notifications->isEmpty())
            <p class="muted">در این فیلتر اعلانی وجود ندارد.</p>
        @else
            <ul class="record-list notification-list">
                @foreach ($notifications as $notification)
                    @php
                        $followUp = $notification->followUp;
                        $isRead = $notification->read_at !== null;
                        $kindLabel = $notification->kind === 'today' ? 'موعد پیگیری امروز' : 'پیگیری معوق';
                    @endphp
                    <li class="record notification" @if ($isRead) data-read="true" @else data-read="false" @endif>
                        <div class="record__head">
                            <div>
                                <h2 class="notification__title">{{ $kindLabel }}@if ($followUp) · {{ $followUp->title }}@endif</h2>
                                <div class="record__meta">
                                    @if ($followUp?->customer)
                                        <span>مشتری: {{ $followUp->customer->display_name }}</span>
                                    @endif
                                    @if ($followUp)
                                        <span>موعد: <bdi>{{ \App\Crm\Activity\ActivityTime::format($followUp->due_at) }}</bdi></span>
                                        <span class="badge @if ($followUp->priority === 'urgent') badge--urgent @endif">اولویت: {{ \App\Crm\Activity\ActivityLabels::PRIORITIES[$followUp->priority] ?? $followUp->priority }}</span>
                                    @endif
                                    <span>دریافت: <bdi>{{ \App\Crm\Activity\ActivityTime::format($notification->notified_at) }}</bdi></span>
                                </div>
                            </div>
                            <span class="badge {{ $isRead ? 'badge--completed' : 'badge--unread' }}">{{ $isRead ? 'خوانده‌شده' : 'خوانده‌نشده' }}</span>
                        </div>

                        <div class="notification__actions">
                            @if ($followUp?->customer)
                                <a class="button-link button-link--secondary" href="{{ route('crm.customers.show', $followUp->customer) }}">مشاهده پرونده مشتری</a>
                            @endif
                            @if ($followUp)
                                <a href="{{ route('crm.follow-ups.index', ['status' => 'all', 'follow_up_id' => $followUp->id]) }}">مشاهده پیگیری مرتبط</a>
                            @endif
                        </div>

                        <form class="inline-form notification__read-form" method="POST" action="{{ route('crm.notifications.update', $notification) }}" aria-label="وضعیت اعلان {{ $kindLabel }}@if ($followUp)، {{ $followUp->title }}@endif @if ($followUp?->customer) برای مشتری {{ $followUp->customer->display_name }}@endif، دریافت‌شده در {{ \App\Crm\Activity\ActivityTime::format($notification->notified_at) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="read" value="{{ $isRead ? '0' : '1' }}">
                            <input type="hidden" name="status" value="{{ $status }}">
                            <button class="button--quiet" type="submit">علامت‌گذاری به‌عنوان {{ $isRead ? 'خوانده‌نشده' : 'خوانده‌شده' }}</button>
                        </form>
                    </li>
                @endforeach
            </ul>

            @if ($notifications->hasPages())
                <nav class="pagination notification-pagination" aria-label="پیمایش صفحه‌های اعلان">
                    @if ($notifications->previousPageUrl())
                        <a href="{{ $notifications->previousPageUrl() }}" rel="prev" aria-label="صفحه قبلی اعلان‌ها">صفحه قبلی</a>
                    @else
                        <span aria-disabled="true">صفحه قبلی</span>
                    @endif
                    <span aria-current="page">صفحه {{ $notifications->currentPage() }} از {{ $notifications->lastPage() }}</span>
                    @if ($notifications->nextPageUrl())
                        <a href="{{ $notifications->nextPageUrl() }}" rel="next" aria-label="صفحه بعدی اعلان‌ها">صفحه بعدی</a>
                    @else
                        <span aria-disabled="true">صفحه بعدی</span>
                    @endif
                </nav>
            @endif
        @endif
    </section>
@endsection
