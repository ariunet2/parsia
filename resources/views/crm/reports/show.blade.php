@extends('crm.layout')

@section('title', $report->name)

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <a href="{{ route('crm.reports.index') }}">گزارش‌ساز</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <span aria-current="page">{{ $report->name }}</span>
@endsection

@section('subtitle', $report->description)

@section('content')
<div x-data="{ exportOpen: false }">
    <!-- Actions -->
    <div class="crm-card">
        <div class="crm-card-body">
            <div class="crm-actions">
                <a href="{{ route('crm.reports.edit', $report) }}" class="crm-btn">
                    <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#edit"></use></svg>
                    ویرایش
                </a>
                <div style="position: relative;">
                    <button @click="exportOpen = !exportOpen" type="button" class="crm-btn crm-btn-primary">
                        <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#download"></use></svg>
                        خروجی
                    </button>
                    <div x-show="exportOpen" @click.away="exportOpen = false" x-cloak
                         class="crm-dropdown">
                        <a href="{{ route('crm.reports.export', ['report' => $report, 'format' => 'excel']) }}" 
                           class="crm-dropdown-item">Excel</a>
                        <a href="{{ route('crm.reports.export', ['report' => $report, 'format' => 'pdf']) }}" 
                           class="crm-dropdown-item">PDF</a>
                        <a href="{{ route('crm.reports.export', ['report' => $report, 'format' => 'csv']) }}" 
                           class="crm-dropdown-item">CSV</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Summary Cards -->
    @if(isset($data['summary']) && !empty($data['summary']))
        <div class="crm-stats-grid">
            @foreach($data['summary'] as $key => $value)
                <div class="crm-stat-card">
                    <div class="crm-stat-label">{{ $key }}</div>
                    <div class="crm-stat-value">
                        {{ is_numeric($value) ? number_format($value) : $value }}
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <!-- Chart -->
    @if(isset($data['chart']))
        <div class="crm-card">
            <div class="crm-card-head">
                <h2 class="crm-card-title">نمودار</h2>
            </div>
            <div class="crm-card-body">
                <div id="report-chart" style="height: 400px;"></div>
            </div>
        </div>
    @endif

    <!-- Data Table -->
    <div class="crm-card">
        <div class="crm-card-head">
            <h2 class="crm-card-title">داده‌ها</h2>
        </div>
        <div class="crm-table-wrap">
            <table class="crm-table">
                <thead>
                    <tr>
                        @foreach($data['columns'] as $column)
                            <th>{{ $column['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($data['data'] as $row)
                        <tr>
                            @foreach($data['columns'] as $column)
                                <td>{{ data_get($row, $column['field']) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
.crm-stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.crm-stat-card {
    background: var(--surface);
    padding: 20px;
    border-radius: var(--radius-md);
    box-shadow: var(--shadow-sm);
}

.crm-stat-label {
    font-size: 13px;
    color: var(--muted);
    margin-bottom: 8px;
}

.crm-stat-value {
    font-size: 28px;
    font-weight: 700;
    color: var(--ink);
}

.crm-dropdown {
    position: absolute;
    top: 100%;
    left: 0;
    margin-top: 8px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    box-shadow: var(--shadow-md);
    z-index: 10;
    min-width: 160px;
}

.crm-dropdown-item {
    display: block;
    padding: 10px 16px;
    color: var(--ink);
    transition: background 0.15s var(--ease);
}

.crm-dropdown-item:hover {
    background: var(--surface-hover);
}

.crm-dropdown-item:first-child {
    border-radius: var(--radius-md) var(--radius-md) 0 0;
}

.crm-dropdown-item:last-child {
    border-radius: 0 0 var(--radius-md) var(--radius-md);
}

[x-cloak] {
    display: none !important;
}
</style>
@endsection
