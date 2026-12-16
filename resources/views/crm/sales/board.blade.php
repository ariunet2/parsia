@extends('crm.layout')

@section('title', 'برد فروش')
@section('main-class', 'sales-main')

@section('content')
    @php($organization = app(\App\Crm\Administration\OrganizationSettings::class))
    @php
        $formatMoney = fn ($amount) => number_format((float) $amount, 0);
        $formatDate = fn ($value) => $value ? \App\Crm\Activity\ActivityTime::format($value) : 'بدون موعد';
        $formatDuration = function ($seconds) {
            $seconds = max(0, (int) $seconds);
            if ($seconds < 60) return 'کمتر از یک دقیقه';
            $days = intdiv($seconds, 86400);
            $hours = intdiv($seconds % 86400, 3600);
            $minutes = intdiv($seconds % 3600, 60);
            $parts = [];
            if ($days) $parts[] = number_format($days).' روز';
            if ($hours) $parts[] = number_format($hours).' ساعت';
            if (! $days && $minutes) $parts[] = number_format($minutes).' دقیقه';
            return implode(' و ', $parts);
        };
    @endphp
    <div class="page-heading sales-heading">
        <div>
            <p class="eyebrow">مدیریت فرصت‌ها</p>
            <h1>برد فروش</h1>
            <p class="muted">فرصت‌ها را در مرحلهٔ مناسب پیگیری کنید و روند فروش را ببینید.</p>
        </div>
        <a class="button-link" href="{{ route('crm.opportunities.index') }}">فهرست همهٔ فرصت‌ها</a>
    </div>

    @if ($pipelines->isNotEmpty())
        <form class="panel pipeline-toolbar" method="GET" action="{{ route('crm.pipeline.index') }}">
            <div class="field">
                <label for="pipeline_id">پایپ‌لاین</label>
                <select id="pipeline_id" name="pipeline_id" data-auto-submit>
                    @foreach ($pipelines as $availablePipeline)
                        <option value="{{ $availablePipeline->id }}" @selected((int) $pipeline->id === (int) $availablePipeline->id)>{{ $availablePipeline->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="assigned_user_id">کارشناس</label>
                <select id="assigned_user_id" name="assigned_user_id">
                    <option value="">همهٔ کارشناسان</option>
                    @foreach ($assignees as $assignee)
                        <option value="{{ $assignee->id }}" @selected((string) $filters['assigned_user_id'] === (string) $assignee->id)>{{ $assignee->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="status">وضعیت فرصت</label>
                <select id="status" name="status">
                    <option value="open" @selected($filters['status'] === 'open')>باز</option>
                    <option value="won" @selected($filters['status'] === 'won')>موفق</option>
                    <option value="lost" @selected($filters['status'] === 'lost')>ناموفق</option>
                    <option value="all" @selected($filters['status'] === 'all')>همه</option>
                </select>
            </div>
            <button type="submit">اعمال فیلتر</button>
        </form>

        <section class="summary-grid sales-metrics" aria-label="شاخص‌های فروش">
            <div class="summary-card"><dt>فرصت‌های باز</dt><dd>{{ $formatMoney($metrics['open_count']) }}</dd></div>
            <div class="summary-card"><dt>ارزش فرصت‌های باز</dt><dd><bdi>{{ $organization->formatMoney($metrics['open_value']) }}</bdi><span class="metric-unit">{{ $organization->currencyLabel() }}</span></dd></div>
            <div class="summary-card"><dt>پیش‌بینی وزنی فروش</dt><dd><bdi>{{ $organization->formatMoney($metrics['weighted_forecast']) }}</bdi><span class="metric-unit">{{ $organization->currencyLabel() }}</span></dd></div>
            <div class="summary-card"><dt>فروش موفق</dt><dd><bdi>{{ $organization->formatMoney($metrics['won_value']) }}</bdi><span class="metric-unit">{{ $organization->currencyLabel() }}</span></dd></div>
            <div class="summary-card"><dt>پیگیری‌های عقب‌افتاده</dt><dd>{{ $formatMoney($metrics['overdue_count']) }}</dd></div>
        </section>

        @if ($canManage)
            <details class="panel stage-manager">
                <summary>مدیریت پایپ‌لاین و مراحل</summary>
                <div class="stage-manager__content">
                    <form class="inline-form stage-add" method="POST" action="{{ route('crm.pipeline.stages.store') }}">
                        @csrf
                        <input type="hidden" name="pipeline_id" value="{{ $pipeline->id }}">
                        <div class="field"><label for="new-stage-name">نام مرحلهٔ تازه</label><input id="new-stage-name" name="name" maxlength="100" required></div>
                        <button type="submit">افزودن مرحله</button>
                    </form>
                    <ol class="stage-admin-list">
                        @foreach ($stages as $stage)
                            @php
                                $stageIndex = $loop->index;
                                $stageOrder = $stages->pluck('id')->all();
                            @endphp
                            <li>
                                <form method="POST" action="{{ route('crm.pipeline.stages.update', $stage) }}" class="stage-rename">
                                    @csrf @method('PUT')
                                    <label for="stage-name-{{ $stage->id }}">نام مرحله</label>
                                    <input id="stage-name-{{ $stage->id }}" name="name" value="{{ $stage->name }}" maxlength="100" required>
                                    <button class="button--secondary" type="submit">ذخیره</button>
                                </form>
                                <div class="stage-admin-actions" aria-label="ترتیب و حذف مرحلهٔ {{ $stage->name }}">
                                    @if (! $loop->first)
                                        @php
                                            $moveUpOrder = $stageOrder;
                                            [$moveUpOrder[$stageIndex - 1], $moveUpOrder[$stageIndex]] = [$moveUpOrder[$stageIndex], $moveUpOrder[$stageIndex - 1]];
                                        @endphp
                                        <form method="POST" action="{{ route('crm.pipeline.stages.order') }}">
                                            @csrf @method('PUT')
                                            <input type="hidden" name="pipeline_id" value="{{ $pipeline->id }}">
                                            @foreach ($moveUpOrder as $orderedStageId)<input type="hidden" name="stages[]" value="{{ $orderedStageId }}">@endforeach
                                            <button class="button--quiet" type="submit" aria-label="انتقال {{ $stage->name }} به بالا">↑</button>
                                        </form>
                                    @endif
                                    @if (! $loop->last)
                                        @php
                                            $moveDownOrder = $stageOrder;
                                            [$moveDownOrder[$stageIndex], $moveDownOrder[$stageIndex + 1]] = [$moveDownOrder[$stageIndex + 1], $moveDownOrder[$stageIndex]];
                                        @endphp
                                        <form method="POST" action="{{ route('crm.pipeline.stages.order') }}">
                                            @csrf @method('PUT')
                                            <input type="hidden" name="pipeline_id" value="{{ $pipeline->id }}">
                                            @foreach ($moveDownOrder as $orderedStageId)<input type="hidden" name="stages[]" value="{{ $orderedStageId }}">@endforeach
                                            <button class="button--quiet" type="submit" aria-label="انتقال {{ $stage->name }} به پایین">↓</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('crm.pipeline.stages.destroy', $stage) }}" class="stage-delete" data-confirm="حذف این مرحله؟ فرصت‌های باز را به مرحلهٔ مقصد منتقل کنید.">
                                        @csrf @method('DELETE')
                                        @if ($stages->count() > 1)
                                            <label class="sr-only" for="destination-{{ $stage->id }}">مرحلهٔ مقصد برای فرصت‌های باز</label>
                                            <select id="destination-{{ $stage->id }}" name="destination_stage_id">
                                                <option value="">انتخاب مرحلهٔ مقصد</option>
                                                @foreach ($stages as $destination)
                                                    @if ($destination->id !== $stage->id)
                                                        <option value="{{ $destination->id }}">انتقال به {{ $destination->name }}</option>
                                                    @endif
                                                @endforeach
                                            </select>
                                        @endif
                                        <button class="button--quiet danger-text" type="submit" @disabled($stages->count() <= 1)>حذف</button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                    <form class="inline-form pipeline-add" method="POST" action="{{ route('crm.pipeline.store') }}">
                        @csrf
                        <div class="field"><label for="new-pipeline-name">نام پایپ‌لاین</label><input id="new-pipeline-name" name="name" maxlength="100" required></div>
                        <button class="button--secondary" type="submit">ساخت پایپ‌لاین</button>
                    </form>
                </div>
            </details>
        @endif

        <div class="kanban-board" aria-label="مراحل پایپ‌لاین {{ $pipeline->name }}">
            @forelse ($stages as $stage)
                <section class="pipeline-column" data-stage-id="{{ $stage->id }}" aria-labelledby="stage-title-{{ $stage->id }}">
                    <header class="pipeline-column__heading">
                        <h2 id="stage-title-{{ $stage->id }}">{{ $stage->name }}</h2>
                        <span class="badge">{{ $stage->opportunities->count() }}</span>
                    </header>
                    <ul class="opportunity-cards">
                        @forelse ($stage->opportunities as $opportunity)
                            <li class="opportunity-card" data-opportunity-card data-opportunity-id="{{ $opportunity->id }}" data-stage-id="{{ $stage->id }}">
                                <a class="opportunity-card__title" href="{{ route('crm.opportunities.show', $opportunity) }}">{{ $opportunity->customer->display_name }}</a>
                                <p class="opportunity-card__products">{{ implode('، ', $opportunity->products ?? []) ?: 'محصول ثبت نشده' }}</p>
                                <dl class="opportunity-card__facts">
                                    <div><dt>ارزش</dt><dd><bdi>{{ $organization->formatMoney($opportunity->value) }}</bdi> {{ $organization->currencyLabel() }}</dd></div>
                                    <div><dt>احتمال موفقیت</dt><dd>{{ $opportunity->probability }}٪</dd></div>
                                    <div><dt>کارشناس</dt><dd>{{ $opportunity->assignee?->name ?? 'بدون مسئول' }}</dd></div>
                                    <div><dt>پیگیری</dt><dd>{{ $formatDate($opportunity->follow_up_at) }}</dd></div>
                                </dl>
                                @if ($opportunity->status !== 'open')<span class="badge badge--completed">{{ $opportunity->status === 'won' ? 'موفق' : 'ناموفق' }}</span>@endif
                                @if ($opportunity->status === 'open')
                                    <form class="card-move" method="POST" action="{{ route('crm.opportunities.move', $opportunity) }}" data-move-form>
                                        @csrf @method('PATCH')
                                        <label for="move-{{ $opportunity->id }}">انتقال به مرحله</label>
                                        <select id="move-{{ $opportunity->id }}" name="sales_stage_id">
                                            @foreach ($stages as $destination)
                                                <option value="{{ $destination->id }}" @selected((int) $destination->id === (int) $opportunity->sales_stage_id)>{{ $destination->name }}</option>
                                            @endforeach
                                        </select>
                                        <button class="button--secondary" type="submit">انتقال</button>
                                    </form>
                                @endif
                            </li>
                        @empty
                            <li class="stage-empty">در این مرحله فرصتی نیست.</li>
                        @endforelse
                    </ul>
                </section>
            @empty
                <div class="panel empty-state">
                    <h2>این پایپ‌لاین هنوز مرحله‌ای ندارد</h2>
                    <p>برای شروع، از بخش مدیریت پایپ‌لاین یک مرحله اضافه کنید.</p>
                </div>
            @endforelse
        </div>

        <section class="panel opportunity-create" aria-labelledby="opportunity-create-title" id="new-opportunity">
            <h2 id="opportunity-create-title">ثبت فرصت فروش</h2>
            @if ($stages->isNotEmpty())
                @include('crm.sales.form', ['mode' => 'create', 'customers' => $customers ?? collect(), 'opportunity' => null])
            @else
                <p class="muted">برای ثبت فرصت، ابتدا یک مرحله به پایپ‌لاین اضافه کنید.</p>
            @endif
        </section>

        <section class="panel stage-metrics-panel" aria-labelledby="stage-metrics-title">
            <h2 id="stage-metrics-title">نرخ تبدیل و زمان توقف در مراحل</h2>
            <div class="stage-metrics-scroll" tabindex="0" aria-label="جدول نرخ تبدیل و میانگین زمان توقف">
                <table class="stage-metrics-table">
                    <thead><tr><th scope="col">مرحله</th><th scope="col">ورود به مرحله</th><th scope="col">حرکت به مراحل بعدی</th><th scope="col">نرخ تبدیل رو به جلو</th><th scope="col">میانگین زمان توقف</th></tr></thead>
                    <tbody>
                        @foreach ($stages as $stage)
                            @php($stageMetric = ($stage_metrics ?? [])[$stage->id] ?? [])
                            <tr>
                                <th scope="row">{{ $stage->name }}</th>
                                <td>{{ $formatMoney($stageMetric['entered_count'] ?? 0) }}</td>
                                <td>{{ $formatMoney($stageMetric['converted_count'] ?? 0) }}</td>
                                <td>{{ number_format((float) ($stageMetric['conversion_rate'] ?? 0), 1) }}٪</td>
                                <td>{{ isset($stageMetric['average_dwell_seconds']) ? $formatDuration($stageMetric['average_dwell_seconds']) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @else
        <section class="panel empty-state">
            <h2>هنوز پایپ‌لاینی برای نمایش وجود ندارد</h2>
            <p>برای آغاز، یک پایپ‌لاین بسازید.</p>
            @if ($canManage)
                <form class="inline-form pipeline-add" method="POST" action="{{ route('crm.pipeline.store') }}">
                    @csrf
                    <div class="field"><label for="first-pipeline-name">نام پایپ‌لاین</label><input id="first-pipeline-name" name="name" maxlength="100" required></div>
                    <button type="submit">ساخت پایپ‌لاین</button>
                </form>
            @endif
        </section>
    @endif
@endsection
