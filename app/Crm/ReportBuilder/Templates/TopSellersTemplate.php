<?php

namespace App\Crm\ReportBuilder\Templates;

class TopSellersTemplate extends ReportTemplate
{
    public function getName(): string { return 'پرفروش‌ترین‌ها'; }
    public function getDescription(): string { return 'محصولات با بیشترین فروش'; }
    public function getDataSource(): string { return 'sales'; }
    public function getCategory(): string { return 'sales'; }

    public function getConfig(): array
    {
        return [
            'columns' => [
                ['field' => 'product_name', 'label' => 'محصول', 'visible' => true],
                ['field' => 'quantity', 'label' => 'تعداد', 'visible' => true, 'aggregation' => 'sum'],
                ['field' => 'total_amount', 'label' => 'فروش', 'visible' => true, 'aggregation' => 'sum', 'format' => 'currency'],
            ],
            'grouping' => [['field' => 'product_name']],
            'sorting' => [['field' => 'quantity', 'direction' => 'desc']],
            'filters' => [],
            'chart' => ['type' => 'bar', 'x_axis' => 'product_name', 'y_axis' => 'quantity'],
        ];
    }
}
