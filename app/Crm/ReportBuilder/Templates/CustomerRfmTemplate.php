<?php

namespace App\Crm\ReportBuilder\Templates;

class CustomerRfmTemplate extends ReportTemplate
{
    public function getName(): string { return 'تحلیل RFM مشتریان'; }
    public function getDescription(): string { return 'دسته‌بندی مشتریان بر اساس RFM'; }
    public function getDataSource(): string { return 'customers'; }
    public function getCategory(): string { return 'customers'; }

    public function getConfig(): array
    {
        return [
            'columns' => [
                ['field' => 'name', 'label' => 'مشتری', 'visible' => true],
                ['field' => 'total_purchases', 'label' => 'خرید', 'visible' => true, 'format' => 'currency'],
                ['field' => 'last_purchase_date', 'label' => 'آخرین خرید', 'visible' => true, 'format' => 'date'],
            ],
            'sorting' => [['field' => 'total_purchases', 'direction' => 'desc']],
            'chart' => ['type' => 'scatter', 'x_axis' => 'last_purchase_date', 'y_axis' => 'total_purchases'],
        ];
    }
}
