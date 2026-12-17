@extends('crm.layout')

@section('content')
<div class="max-w-7xl mx-auto px-4 py-8">
    <div class="mb-6 flex justify-between items-start">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ $report->name }}</h1>
            @if($report->description)
                <p class="text-gray-600 mt-1">{{ $report->description }}</p>
            @endif
        </div>
        <div class="flex gap-2">
            <a href="{{ route('crm.reports.edit', $report) }}" 
               class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                ویرایش
            </a>
            <div x-data="{ open: false }" class="relative">
                <button @click="open = !open" class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700">
                    خروجی
                </button>
                <div x-show="open" @click.away="open = false" 
                     class="absolute left-0 mt-2 w-48 bg-white rounded-lg shadow-lg z-10">
                    <a href="{{ route('crm.reports.export', ['report' => $report, 'format' => 'excel']) }}" 
                       class="block px-4 py-2 hover:bg-gray-100">Excel</a>
                    <a href="{{ route('crm.reports.export', ['report' => $report, 'format' => 'pdf']) }}" 
                       class="block px-4 py-2 hover:bg-gray-100">PDF</a>
                    <a href="{{ route('crm.reports.export', ['report' => $report, 'format' => 'csv']) }}" 
                       class="block px-4 py-2 hover:bg-gray-100">CSV</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Summary Cards -->
    @if(isset($data['summary']) && !empty($data['summary']))
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            @foreach($data['summary'] as $key => $value)
                <div class="bg-white rounded-lg shadow p-4">
                    <div class="text-sm text-gray-600">{{ $key }}</div>
                    <div class="text-2xl font-bold text-gray-900 mt-1">
                        {{ is_numeric($value) ? number_format($value) : $value }}
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <!-- Chart -->
    @if(isset($data['chart']))
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <div id="report-chart" style="height: 400px;"></div>
        </div>
    @endif

    <!-- Data Table -->
    <div class="bg-white rounded-lg shadow overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        @foreach($data['columns'] as $column)
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                {{ $column['label'] }}
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @foreach($data['data'] as $row)
                        <tr>
                            @foreach($data['columns'] as $column)
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                    {{ data_get($row, $column['field']) }}
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-6 py-4 bg-gray-50 text-sm text-gray-600">
            نمایش {{ $data['row_count'] }} ردیف
        </div>
    </div>
</div>

@if(isset($data['chart']))
<script src="https://cdn.jsdelivr.net/npm/echarts@5.4.3/dist/echarts.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const chart = echarts.init(document.getElementById('report-chart'));
    const chartData = @json($data['chart']);
    
    const option = {
        ...chartData.options,
        series: chartData.data.series.map(s => ({
            ...s,
            type: chartData.type,
            data: s.data
        })),
        xAxis: { ...chartData.options.xAxis, data: chartData.data.labels },
        grid: { left: '3%', right: '4%', bottom: '3%', containLabel: true }
    };
    
    chart.setOption(option);
    window.addEventListener('resize', () => chart.resize());
});
</script>
@endif
@endsection
