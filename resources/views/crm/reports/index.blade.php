@extends('crm.layout')

@section('title', 'گزارش‌ساز سفارشی')

@section('actions')
    <a href="{{ route('crm.reports.create') }}" class="crm-btn crm-btn-primary">
        <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#file-plus"></use></svg>
        گزارش جدید
    </a>
@endsection

@section('content')
    <section class="crm-card" aria-labelledby="saved-reports-heading">
        <header class="crm-card-head">
            <h2 class="crm-card-title" id="saved-reports-heading">گزارش‌های ذخیره‌شده</h2>
        </header>
        @if($reports->isEmpty())
            <div class="crm-empty">
                <svg class="crm-icon crm-icon-lg" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#file-text"></use></svg>
                <p class="crm-empty-title">هنوز گزارشی ذخیره نشده است.</p>
            </div>
        @else
            <div class="crm-table-wrap" tabindex="0" role="region" aria-labelledby="saved-reports-heading">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th scope="col">گزارش</th>
                            <th scope="col">دسترسی</th>
                            <th scope="col">آخرین به‌روزرسانی</th>
                            <th scope="col">عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($reports as $report)
                            @php($owner = (int) $report->user_id === (int) auth()->id())
                            <tr>
                                <th scope="row">
                                    <a href="{{ route('crm.reports.show', $report) }}">{{ $report->name }}</a>
                                    @if($report->description)
                                        <div class="crm-text-muted">{{ Str::limit($report->description, 90) }}</div>
                                    @endif
                                </th>
                                <td><span class="crm-badge">{{ $owner ? 'مالک' : 'اشتراک‌گذاری‌شده' }}</span></td>
                                <td>
                                    @if($report->updated_at)
                                        <time datetime="{{ $report->updated_at->toAtomString() }}">{{ $report->updated_at->locale('fa')->diffForHumans() }}</time>
                                    @endif
                                </td>
                                <td>
                                    <div class="crm-actions">
                                        <a href="{{ route('crm.reports.show', $report) }}" class="crm-btn crm-btn-sm" aria-label="مشاهدهٔ {{ $report->name }}">مشاهده</a>
                                        @can('update', $report)
                                            <a href="{{ route('crm.reports.edit', $report) }}" class="crm-btn crm-btn-sm" aria-label="ویرایش {{ $report->name }}">ویرایش</a>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
