<?php

namespace App\Crm\ReportBuilder\Templates;

class ProductPerformanceTemplate extends ReportTemplate
{
    public function getName(): string { return 'عملکرد محصولات'; }
    public function getDescription(): string { return 'آمار فروش و موجودی محصولات'; }
    public function getDataSource(): string { return 'products'; }
    public function getCategory(): string { return 'products'; }

    public function getConfig(): array
    {
        return [
            'columns' => [
                ['field' => 'name', 'label' => 'محصول', 'visible' => true],
                ['field' => 'net_sales', 'label' => 'فروش خالص', 'visible' => true, 'format' => 'currency'],
                ['field' => 'stock', 'label' => 'موجودی', 'visible' => true],
            ],
            'sorting' => [['field' => 'stock', 'direction' => 'desc']],
            'chart' => ['type' => 'bar', 'x_axis' => 'name', 'y_axis' => 'stock'],
        ];
    }
}
