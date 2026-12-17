@extends('crm.layout')

@section('title', 'گزارش‌ساز سفارشی')

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <span aria-current="page">گزارش‌ساز</span>
@endsection

@section('subtitle', 'ساخت و مدیریت گزارش‌های سفارشی از داده‌های سیستم')

@section('content')
    <div class="crm-card">
        <div class="crm-card-head">
            <h2 class="crm-card-title">گزارش‌های من</h2>
            <div class="crm-card-actions">
                <a href="{{ route('crm.reports.create') }}" class="crm-btn crm-btn-primary">
                    <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#file-plus"></use></svg>
                    گزارش جدید
                </a>
            </div>
        </div>

        @if($reports->isEmpty())
            <div class="crm-empty">
                <span class="crm-empty-icon">
                    <svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#file-text"></use></svg>
                </span>
                <p class="crm-empty-title">هیچ گزارشی وجود ندارد</p>
                <p class="crm-empty-text">با ساخت گزارش اول خود شروع کنید</p>
                <div class="crm-empty-actions">
                    <a href="{{ route('crm.reports.create') }}" class="crm-btn crm-btn-primary">
                        <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#file-plus"></use></svg>
                        گزارش جدید بسازید
                    </a>
                </div>
            </div>
        @else
            <div class="crm-table-wrap">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>نام گزارش</th>
                            <th>توضیحات</th>
                            <th>نوع</th>
                            <th>آخرین بروزرسانی</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($reports as $report)
                            <tr>
                                <td style="font-weight: 700">{{ $report->name }}</td>
                                <td>
                                    @if($report->description)
                                        <span class="crm-text-muted">{{ Str::limit($report->description, 60) }}</span>
                                    @else
                                        <span class="crm-text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if($report->is_template)
                                        <span class="crm-badge crm-badge-info">قالب</span>
                                    @else
                                        <span class="crm-badge">سفارشی</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="crm-text-muted">{{ $report->updated_at->diffForHumans() }}</span>
                                </td>
                                <td>
                                    <div class="crm-actions">
                                        <a href="{{ route('crm.reports.show', $report) }}" class="crm-btn crm-btn-sm">نمایش</a>
                                        <a href="{{ route('crm.reports.edit', $report) }}" class="crm-btn crm-btn-sm">ویرایش</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
