<?php

namespace App\Crm\ReportBuilder\Templates;

class SalesTrendTemplate extends ReportTemplate
{
    public function getName(): string { return 'روند فروش'; }
    public function getDescription(): string { return 'نمودار روند فروش در طول زمان'; }
    public function getDataSource(): string { return 'sales'; }
    public function getCategory(): string { return 'sales'; }

    public function getConfig(): array
    {
        return [
            'columns' => [
                ['field' => 'created_at', 'label' => 'تاریخ', 'visible' => true, 'format' => 'date'],
                ['field' => 'total_amount', 'label' => 'فروش', 'visible' => true, 'aggregation' => 'sum', 'format' => 'currency'],
            ],
            'grouping' => [['field' => 'DATE(created_at)']],
            'sorting' => [['field' => 'created_at', 'direction' => 'asc']],
            'chart' => ['type' => 'line', 'x_axis' => 'created_at', 'y_axis' => 'total_amount', 'smooth' => true],
        ];
    }
}
