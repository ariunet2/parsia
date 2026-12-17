<?php

namespace App\Crm\ReportBuilder\Templates;

class SalesByProductTemplate extends ReportTemplate
{
    public function getName(): string
    {
        return 'فروش به تفکیک محصول';
    }

    public function getDescription(): string
    {
        return 'گزارش فروش هر محصول با جمع مبلغ و تعداد';
    }

    public function getDataSource(): string
    {
        return 'sales';
    }

    public function getCategory(): string
    {
        return 'sales';
    }

    public function getConfig(): array
    {
        return [
            'columns' => [
                ['field' => 'product_name', 'label' => 'محصول', 'visible' => true],
                ['field' => 'quantity', 'label' => 'تعداد', 'visible' => true, 'aggregation' => 'sum'],
                ['field' => 'total_amount', 'label' => 'فروش', 'visible' => true, 'aggregation' => 'sum', 'format' => 'currency'],
            ],
            'grouping' => [['field' => 'product_name']],
            'sorting' => [['field' => 'total_amount', 'direction' => 'desc']],
            'chart' => ['type' => 'bar', 'x_axis' => 'product_name', 'y_axis' => 'total_amount'],
        ];
    }
}
