<?php

namespace App\Crm\ReportBuilder\Templates;

class SalesByCustomerTemplate extends ReportTemplate
{
    public function getName(): string { return 'فروش به تفکیک مشتری'; }
    public function getDescription(): string { return 'گزارش فروش هر مشتری'; }
    public function getDataSource(): string { return 'sales'; }
    public function getCategory(): string { return 'sales'; }

    public function getConfig(): array
    {
        return [
            'columns' => [
                ['field' => 'customer_name', 'label' => 'مشتری', 'visible' => true],
                ['field' => 'total_amount', 'label' => 'فروش', 'visible' => true, 'aggregation' => 'sum', 'format' => 'currency'],
            ],
            'grouping' => [['field' => 'customer_name']],
            'sorting' => [['field' => 'total_amount', 'direction' => 'desc']],
            'chart' => ['type' => 'pie', 'x_axis' => 'customer_name', 'y_axis' => 'total_amount'],
        ];
    }
}
