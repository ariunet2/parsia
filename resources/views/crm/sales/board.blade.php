@extends('crm.layout')

@section('title', 'برد فروش')
@section('main-class', 'sales-main')

@section('content')
    @php
        $organization = app(\App\Crm\Administration\OrganizationSettings::class);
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
    <div class="pp">
    <header class="pp-head">
        <div class="pp-head__text">
            <h1>تابلوی فروش</h1>
            <p>هر کارت یک مشتری است. برای پیشرفت فروش، کارت را بگیرید و در ستون مرحلهٔ بعد رها کنید.</p>
        </div>
        <div class="pp-head__actions">
            @if ($pipelines->isNotEmpty() && $stages->isNotEmpty())
                <button type="button" class="pp-btn pp-btn--primary" data-open-dialog="dlg-new"><span aria-hidden="true">＋</span> ثبت فرصت جدید</button>
            @endif
            @if ($pipelines->isNotEmpty())
                <button type="button" class="pp-btn" data-open-dialog="dlg-metrics">نرخ تبدیل مراحل</button>
            @endif
            @if ($pipelines->isNotEmpty() && $canManage)
                <button type="button" class="pp-btn" data-open-dialog="dlg-stages">مدیریت مراحل</button>
            @endif
            <a class="pp-btn" href="{{ route('crm.opportunities.index') }}">فهرست فرصت‌ها</a>
        </div>
    </header>

    @if ($pipelines->isNotEmpty())
        <form class="pp-filters" method="GET" action="{{ route('crm.pipeline.index') }}">
            <div class="pp-filter">
                <label for="pipeline_id">پایپ‌لاین</label>
                <select id="pipeline_id" name="pipeline_id" data-auto-submit>
                    @foreach ($pipelines as $availablePipeline)
                        <option value="{{ $availablePipeline->id }}" @selected((int) $pipeline->id === (int) $availablePipeline->id)>{{ $availablePipeline->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pp-filter">
                <label for="assigned_user_id">کارشناس</label>
                <select id="assigned_user_id" name="assigned_user_id" data-auto-submit>
                    <option value="">همهٔ کارشناسان</option>
                    @foreach ($assignees as $assignee)
                        <option value="{{ $assignee->id }}" @selected((string) $filters['assigned_user_id'] === (string) $assignee->id)>{{ $assignee->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pp-filter">
                <label for="status">وضعیت فرصت</label>
                <select id="status" name="status" data-auto-submit>
                    <option value="open" @selected($filters['status'] === 'open')>باز</option>
                    <option value="won" @selected($filters['status'] === 'won')>موفق</option>
                    <option value="lost" @selected($filters['status'] === 'lost')>ناموفق</option>
                    <option value="all" @selected($filters['status'] === 'all')>همه</option>
                </select>
            </div>
            <noscript><button type="submit" class="pp-btn pp-btn--primary">اعمال فیلتر</button></noscript>

            <dl class="pp-metrics" aria-label="شاخص‌های فروش">
                <div class="pp-metric"><dt>فرصت‌های باز</dt><dd>{{ $formatMoney($metrics['open_count']) }}</dd></div>
                <div class="pp-metric"><dt>ارزش فرصت‌های باز</dt><dd><bdi>{{ $organization->formatMoney($metrics['open_value']) }}</bdi><small>{{ $organization->currencyLabel() }}</small></dd></div>
                <div class="pp-metric"><dt>پیش‌بینی فروش</dt><dd><bdi>{{ $organization->formatMoney($metrics['weighted_forecast']) }}</bdi><small>{{ $organization->currencyLabel() }}</small></dd></div>
                <div class="pp-metric pp-metric--good"><dt>فروش موفق</dt><dd><bdi>{{ $organization->formatMoney($metrics['won_value']) }}</bdi><small>{{ $organization->currencyLabel() }}</small></dd></div>
                <div class="pp-metric {{ (int) $metrics['overdue_count'] > 0 ? 'pp-metric--warn' : '' }}"><dt>پیگیری عقب‌افتاده</dt><dd>{{ $formatMoney($metrics['overdue_count']) }}</dd></div>
            </dl>
        </form>

        @if ($canManage)
            <dialog class="pp-dialog" id="dlg-stages" aria-labelledby="dlg-stages-title">
                <div class="pp-dialog__head"><h2 id="dlg-stages-title">مدیریت پایپ‌لاین و مراحل</h2><button type="button" class="pp-dialog__close" data-close-dialog aria-label="بستن">✕</button></div>
                <div class="pp-dialog__body stage-manager__content">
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
            </dialog>
        @endif

        <div class="kanban-board" aria-label="مراحل پایپ‌لاین {{ $pipeline->name }}">
            @forelse ($stages as $stage)
                <section class="pipeline-column" data-tone="{{ $loop->index % 5 }}" data-stage-id="{{ $stage->id }}" aria-labelledby="stage-title-{{ $stage->id }}">
                    <header class="pipeline-column__heading">
                        <div class="pipeline-column__top">
                            <h2 id="stage-title-{{ $stage->id }}">{{ $stage->name }}</h2>
                            <span class="badge">{{ $stage->opportunities->count() }}</span>
                        </div>
                        <p class="pipeline-column__sum"><bdi>{{ $organization->formatMoney($stage->opportunities->sum('value')) }}</bdi> {{ $organization->currencyLabel() }}</p>
                    </header>
                    <ul class="opportunity-cards">
                        @forelse ($stage->opportunities as $opportunity)
                            @php($isOverdue = $opportunity->status === 'open' && $opportunity->follow_up_at && $opportunity->follow_up_at->isPast())
                            <li class="opportunity-card" data-opportunity-card data-opportunity-id="{{ $opportunity->id }}" data-stage-id="{{ $stage->id }}">
                                <div class="opportunity-card__row">
                                    <a class="opportunity-card__title" href="{{ route('crm.opportunities.show', $opportunity) }}">{{ $opportunity->customer->display_name }}</a>
                                    @if ($opportunity->status !== 'open')<span class="badge badge--{{ $opportunity->status }}">{{ $opportunity->status === 'won' ? 'موفق' : 'ناموفق' }}</span>@endif
                                </div>
                                <p class="opportunity-card__products">{{ implode('، ', $opportunity->products ?? []) ?: 'محصول ثبت نشده' }}</p>
                                <p class="opportunity-card__value"><bdi>{{ $organization->formatMoney($opportunity->value) }}</bdi> <small>{{ $organization->currencyLabel() }}</small></p>
                                <div class="opportunity-card__prob" style="--p: {{ max(0, min(100, (int) $opportunity->probability)) }}%" title="احتمال موفقیت {{ $opportunity->probability }}٪">
                                    <span class="opportunity-card__bar" aria-hidden="true"></span>
                                    <span class="opportunity-card__pct">احتمال موفقیت {{ $opportunity->probability }}٪</span>
                                </div>
                                <dl class="opportunity-card__facts">
                                    <div><dt>کارشناس</dt><dd>{{ $opportunity->assignee?->name ?? 'بدون مسئول' }}</dd></div>
                                    <div class="{{ $isOverdue ? 'is-overdue' : '' }}"><dt>پیگیری</dt><dd>{{ $formatDate($opportunity->follow_up_at) }}@if ($isOverdue) · عقب‌افتاده@endif</dd></div>
                                </dl>
                                @if ($opportunity->status === 'open')
                                    <form class="card-move" method="POST" action="{{ route('crm.opportunities.move', $opportunity) }}" data-move-form>
                                        @csrf @method('PATCH')
                                        <label for="move-{{ $opportunity->id }}">انتقال به:</label>
                                        <select id="move-{{ $opportunity->id }}" name="sales_stage_id" data-auto-submit>
                                            @foreach ($stages as $destination)
                                                <option value="{{ $destination->id }}" @selected((int) $destination->id === (int) $opportunity->sales_stage_id)>{{ $destination->name }}</option>
                                            @endforeach
                                        </select>
                                        <noscript><button class="button--secondary" type="submit">انتقال</button></noscript>
                                    </form>
                                @endif
                            </li>
                        @empty
                            <li class="stage-empty">کارتی اینجا نیست.<br><span>کارت را به این ستون بکشید.</span></li>
                        @endforelse
                    </ul>
                </section>
            @empty
                <div class="panel empty-state">
                    <h2>این پایپ‌لاین هنوز مرحله‌ای ندارد</h2>
                    <p>برای شروع، روی «مدیریت مراحل» بزنید و یک مرحله اضافه کنید.</p>
                </div>
            @endforelse
        </div>

        <dialog class="pp-dialog pp-dialog--wide" id="dlg-new" aria-labelledby="opportunity-create-title" @if ($errors->any()) data-open-on-load @endif>
            <div class="pp-dialog__head"><h2 id="opportunity-create-title">ثبت فرصت فروش جدید</h2><button type="button" class="pp-dialog__close" data-close-dialog aria-label="بستن">✕</button></div>
            <div class="pp-dialog__body">
            @if ($stages->isNotEmpty())
                @include('crm.sales.form', ['mode' => 'create', 'customers' => $customers ?? collect(), 'opportunity' => null])
            @else
                <p class="muted">برای ثبت فرصت، ابتدا یک مرحله به پایپ‌لاین اضافه کنید.</p>
            @endif
            </div>
        </dialog>

        <dialog class="pp-dialog pp-dialog--wide" id="dlg-metrics" aria-labelledby="stage-metrics-title">
            <div class="pp-dialog__head"><h2 id="stage-metrics-title">نرخ تبدیل و زمان توقف در مراحل</h2><button type="button" class="pp-dialog__close" data-close-dialog aria-label="بستن">✕</button></div>
            <div class="pp-dialog__body">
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
            </div>
        </dialog>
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
    </div>
@endsection
