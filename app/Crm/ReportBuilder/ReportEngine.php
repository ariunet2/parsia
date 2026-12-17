<?php

namespace App\Crm\ReportBuilder;

use App\Models\CustomReport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportEngine
{
    public function __construct(
        private QueryBuilder $queryBuilder,
        private ChartGenerator $chartGenerator
    ) {}

    public function execute(CustomReport $report, int $limit = 100): array
    {
        $query = $this->queryBuilder->build($report);
        
        $data = $query->limit($limit)->get();
        
        $summary = $this->calculateSummary($data, $report->getColumns());
        
        $chartData = null;
        if ($chartConfig = $report->getChartConfig()) {
            $chartData = $this->chartGenerator->generate($data, $chartConfig);
        }

        return [
            'data' => $data,
            'summary' => $summary,
            'chart' => $chartData,
            'row_count' => $data->count(),
            'columns' => $report->getColumns(),
        ];
    }

    public function preview(array $config, int $limit = 100): array
    {
        $tempReport = new CustomReport([
            'data_source' => $config['data_source'],
            'config' => $config,
        ]);

        return $this->execute($tempReport, $limit);
    }

    private function calculateSummary(Collection $data, array $columns): array
    {
        $summary = [];

        foreach ($columns as $column) {
            if (!isset($column['aggregation']) || $column['aggregation'] === 'none') {
                continue;
            }

            $field = $column['field'];
            $aggregation = $column['aggregation'];

            $summary[$field] = match ($aggregation) {
                'sum' => $data->sum($field),
                'avg' => $data->avg($field),
                'count' => $data->count(),
                'min' => $data->min($field),
                'max' => $data->max($field),
                default => null,
            };
        }

        return $summary;
    }

    public function export(CustomReport $report, string $format, int $limit = 50000): mixed
    {
        $query = $this->queryBuilder->build($report);
        $data = $query->limit($limit)->get();

        return match ($format) {
            'excel' => $this->exportExcel($data, $report),
            'pdf' => $this->exportPdf($data, $report),
            'csv' => $this->exportCsv($data, $report),
            default => throw new \InvalidArgumentException("فرمت نامعتبر: {$format}"),
        };
    }

    private function exportExcel(Collection $data, CustomReport $report): string
    {
        // Implementation using PhpSpreadsheet or Laravel Excel
        return 'excel_file_path.xlsx';
    }

    private function exportPdf(Collection $data, CustomReport $report): string
    {
        // Implementation using DomPDF or similar
        return 'pdf_file_path.pdf';
    }

    private function exportCsv(Collection $data, CustomReport $report): string
    {
        $filename = storage_path('app/exports/' . uniqid('report_') . '.csv');
        $file = fopen($filename, 'w');

        // Header
        $columns = array_column($report->getColumns(), 'label');
        fputcsv($file, $columns);

        // Data
        foreach ($data as $row) {
            $rowData = [];
            foreach ($report->getColumns() as $column) {
                $rowData[] = data_get($row, $column['field']);
            }
            fputcsv($file, $rowData);
        }

        fclose($file);
        return $filename;
    }
}
