<?php

namespace App\Crm\ReportBuilder\Templates;

class RevenueForecastTemplate extends ReportTemplate
{
    public function getName(): string { return 'پیش‌بینی درآمد'; }
    public function getDescription(): string { return 'روند و پیش‌بینی درآمد'; }
    public function getDataSource(): string { return 'sales'; }
    public function getCategory(): string { return 'finance'; }

    public function getConfig(): array
    {
        return [
            'columns' => [
                ['field' => 'created_at', 'label' => 'تاریخ', 'visible' => true, 'format' => 'date'],
                ['field' => 'total_amount', 'label' => 'درآمد', 'visible' => true, 'aggregation' => 'sum', 'format' => 'currency'],
            ],
            'grouping' => [['field' => 'DATE(created_at)']],
            'sorting' => [['field' => 'created_at', 'direction' => 'asc']],
            'chart' => ['type' => 'area', 'x_axis' => 'created_at', 'y_axis' => 'total_amount'],
        ];
    }
}
