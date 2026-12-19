@php
    $resultOptions = [
        'print' => $print,
        'sort' => request()->query('sort') ?? ($report->getSorting()[0]['field'] ?? null),
        'direction' => request()->query('sort') === null
            ? ($report->getSorting()[0]['direction'] ?? 'asc')
            : request()->query('direction', 'asc'),
        'sortUrl' => $print ? null : route('crm.reports.show', $report),
        'pageUrl' => $print ? null : route('crm.reports.show', ['report' => $report, ...request()->only(['sort', 'direction'])]),
        'drilldownUrl' => !$print && Route::has('crm.reports.drilldown') ? route('crm.reports.drilldown', $report) : null,
    ];
    $resultPayload = ['result' => $result, 'options' => $resultOptions];
@endphp
<div class="report-results" dir="rtl" data-report-result>
    <div data-report-content>
        <section class="crm-card">
            <div class="crm-card-head"><h2 class="crm-card-title">نتایج گزارش</h2></div>
            @if(count($result['data'] ?? []))
                <div class="crm-table-wrap" tabindex="0" role="region" aria-label="نتایج گزارش">
                    <table class="crm-table">
                        <thead><tr>
                            @foreach($result['columns'] as $column)
                                <th scope="col">{{ $column['label'] }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            @foreach($result['data'] as $row)
                                <tr>
                                    @foreach($result['columns'] as $column)
                                        <td><bdi>{{ $row[$column['field']] ?? '—' }}</bdi></td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="crm-empty"><p class="crm-empty-title">ردیفی با این تنظیمات پیدا نشد.</p></div>
            @endif
        </section>
    </div>
    <script type="application/json" data-report-payload>@json($resultPayload)</script>
</div>
