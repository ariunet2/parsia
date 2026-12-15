@extends('crm.layout')

@section('title', 'داشبورد')

@section('content')
    <div class="page-heading">
        <div>
            <h1>داشبورد</h1>
            <p class="muted">نمای کلی فعالیت‌های مشتریان</p>
        </div>
    </div>

    @if ($canViewActivity)
        <section aria-labelledby="dashboard-activity-title">
            <h2 id="dashboard-activity-title">فعالیت‌های پیگیری</h2>
            <dl class="summary-grid">
                <div class="summary-card">
                    <dt>پیگیری‌های امروز</dt>
                    <dd><a href="{{ route('crm.follow-ups.index', ['status' => 'today']) }}">{{ $metrics['today'] ?? 0 }}</a></dd>
                </div>
                <div class="summary-card">
                    <dt>پیگیری‌های معوق</dt>
                    <dd><a href="{{ route('crm.follow-ups.index', ['status' => 'overdue']) }}">{{ $metrics['overdue'] ?? 0 }}</a></dd>
                </div>
                <div class="summary-card">
                    <dt>اقدام‌های برنامه‌ریزی‌شده</dt>
                    <dd><a href="{{ route('crm.follow-ups.index', ['status' => 'scheduled', 'kind' => 'action']) }}">{{ $metrics['plannedActions'] }}</a></dd>
                </div>
                <div class="summary-card">
                    <dt>اقدام‌های انجام‌شده</dt>
                    <dd><a href="{{ route('crm.follow-ups.index', ['status' => 'completed', 'kind' => 'action']) }}">{{ $metrics['completedActions'] }}</a></dd>
                </div>
                <div class="summary-card">
                    <dt>تماس‌های انجام‌شده</dt>
                    <dd><a href="{{ route('crm.interactions.index', ['type' => 'phone']) }}">{{ $metrics['completedCalls'] }}</a></dd>
                </div>
                <div class="summary-card">
                    <dt>تماس‌های برنامه‌ریزی‌شده</dt>
                    <dd><a href="{{ route('crm.follow-ups.index', ['status' => 'scheduled', 'kind' => 'phone']) }}">{{ $metrics['plannedCalls'] }}</a></dd>
                </div>
            </dl>
        </section>

        <div class="activity-grid">
            @foreach (['today' => 'پیگیری‌های امروز', 'overdue' => 'پیگیری‌های معوق'] as $previewKey => $title)
                <section class="panel" aria-labelledby="follow-up-preview-{{ $previewKey }}">
                    <h2 id="follow-up-preview-{{ $previewKey }}">{{ $title }}</h2>
                    @forelse ($followUpPreviews[$previewKey] as $followUp)
                        <article class="record">
                            <h3><a href="{{ route('crm.customers.show', $followUp->customer) }}">{{ $followUp->customer->display_name }}</a> — {{ $followUp->title }}</h3>
                            <div class="record__meta">
                                <span>{{ \App\Crm\Activity\ActivityTime::format($followUp->due_at) }}</span>
                                @if ($followUp->assignedUser)<span>مسئول: {{ $followUp->assignedUser->name }}</span>@endif
                            </div>
                        </article>
                    @empty
                        <p class="muted">پیگیری‌ای برای نمایش وجود ندارد.</p>
                    @endforelse
                    <a href="{{ route('crm.follow-ups.index', ['status' => $previewKey]) }}">نمایش همه</a>
                </section>
            @endforeach
        </div>
    @else
        <section class="panel" aria-labelledby="dashboard-customers-title">
            <h2 id="dashboard-customers-title">مشتریان</h2>
            <p>برای دیدن مشتریان در دسترس خود به فهرست مشتریان بروید.</p>
            <a href="{{ route('crm.customers.index') }}">نمایش مشتریان</a>
        </section>
    @endif
@endsection
