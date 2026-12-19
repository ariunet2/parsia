@extends('crm.layout')

@section('head')
    @parent
    <link rel="stylesheet" href="{{ asset('report-results.css') }}">
    <script defer src="{{ asset('report-results.js') }}"></script>
@endsection

@section('title'){{ $report->name }}@endsection
@section('subtitle'){{ $report->description }}@endsection

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span aria-hidden="true">/</span>
    <a href="{{ route('crm.reports.index') }}">گزارش‌ساز</a>
    <span aria-hidden="true">/</span>
    <span aria-current="page">{{ $report->name }}</span>
@endsection

@php
    $print = $print ?? false;
    $sortQuery = request()->only(['sort', 'direction']);
    $showParams = ['report' => $report, ...$sortQuery];
@endphp

@section('actions')
    <div class="report-result-actions">
        @if($print)
            <button type="button" class="crm-btn crm-btn-primary" data-report-print>چاپ گزارش</button>
            <a href="{{ route('crm.reports.show', $showParams) }}" class="crm-btn">بازگشت به گزارش</a>
        @else
            @can('update', $report)
                <a href="{{ route('crm.reports.edit', $report) }}" class="crm-btn crm-btn-primary">ویرایش</a>
            @endcan
            <a href="{{ route('crm.reports.export', $showParams + ['format' => 'csv']) }}" class="crm-btn">دریافت CSV</a>
            <a href="{{ route('crm.reports.export', $showParams + ['format' => 'xlsx']) }}" class="crm-btn">دریافت Excel</a>
            <a href="{{ route('crm.reports.show', $showParams + ['print' => 1]) }}" class="crm-btn">چاپ</a>
            <a href="{{ route('crm.reports.export', $showParams + ['format' => 'pdf']) }}" class="crm-btn">ذخیره به‌صورت PDF</a>
        @endif
    </div>
@endsection

@section('content')
    @if($print && request()->boolean('pdf'))
        <p class="report-print-instruction">«چاپ گزارش» را بزنید و در پنجرهٔ چاپ، مقصد را روی «ذخیره به‌صورت PDF» بگذارید.</p>
    @endif
    @include('crm.reports._result', ['result' => $data, 'print' => $print, 'report' => $report])

    @if(!$print && ($canShare ?? false))
        <section class="crm-card report-share" aria-labelledby="report-share-heading">
            <div class="crm-card-head"><h2 class="crm-card-title" id="report-share-heading">اشتراک‌گذاری گزارش</h2></div>
            <div class="crm-card-body">
                @if($errors->any())
                    <ul role="alert" class="crm-flash is-error">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif
                @if($shareRecipients->isNotEmpty())
                    <form class="report-share-form" method="POST" action="{{ route('crm.reports.share', $report) }}">
                        @csrf
                        <fieldset>
                            <legend>کاربران</legend>
                            <div class="report-recipient-list">
                                @foreach($shareRecipients as $recipient)
                                    <label>
                                        <input type="checkbox" name="users[]" value="{{ $recipient->id }}" @checked(in_array($recipient->id, (array) old('users', [])))>
                                        <span>{{ $recipient->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <label class="report-access-label">
                            سطح دسترسی
                            <select class="crm-input" name="permission">
                                <option value="view" @selected(old('permission') === 'view')>مشاهده</option>
                                <option value="edit" @selected(old('permission') === 'edit')>مشاهده و ویرایش</option>
                            </select>
                        </label>
                        <button class="crm-btn crm-btn-primary" type="submit">ثبت دسترسی</button>
                    </form>
                @endif

                @if($report->shares->isNotEmpty())
                    <h3>دسترسی‌های فعلی</h3>
                    <ul class="report-grants">
                        @foreach($report->shares as $share)
                            <li>
                                <span>{{ $share->user?->name ?? $share->user_id }}</span>
                                <span class="crm-badge">{{ $share->permission === 'edit' ? 'مشاهده و ویرایش' : 'مشاهده' }}</span>
                                <form method="POST" action="{{ route('crm.reports.share.revoke', ['report' => $report, 'user' => $share->user_id]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="crm-btn crm-btn-sm" type="submit" aria-label="لغو دسترسی {{ $share->user?->name ?? $share->user_id }}">لغو دسترسی</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @elseif($shareRecipients->isEmpty())
                    <p class="crm-text-muted">کاربر واجد شرایطی برای اشتراک‌گذاری وجود ندارد.</p>
                @endif
            </div>
        </section>
    @endif
@endsection
