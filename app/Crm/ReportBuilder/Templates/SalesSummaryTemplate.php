<?php

namespace App\Crm\ReportBuilder\Templates;

class SalesSummaryTemplate extends ReportTemplate
{
    public function getName(): string
    {
        return 'خلاصه فروش';
    }

    public function getDescription(): string
    {
        return 'گزارش کامل فروش با جمع مبالغ، تعداد فروش و میانگین';
    }

    public function getDataSource(): string
    {
        return 'sales';
    }

    public function getIcon(): string
    {
        return 'chart-line';
    }

    public function getCategory(): string
    {
        return 'sales';
    }

    public function getConfig(): array
    {
        return [
            'columns' => [
                [
                    'field' => 'customer_name',
                    'label' => 'نام مشتری',
                    'visible' => true,
                    'aggregation' => 'none',
                ],
                [
                    'field' => 'product_name',
                    'label' => 'نام محصول',
                    'visible' => true,
                    'aggregation' => 'none',
                ],
                [
                    'field' => 'quantity',
                    'label' => 'تعداد',
                    'visible' => true,
                    'aggregation' => 'sum',
                    'format' => 'number',
                ],
                [
                    'field' => 'unit_price',
                    'label' => 'قیمت واحد',
                    'visible' => true,
                    'aggregation' => 'avg',
                    'format' => 'currency',
                ],
                [
                    'field' => 'total_amount',
                    'label' => 'مبلغ کل',
                    'visible' => true,
                    'aggregation' => 'sum',
                    'format' => 'currency',
                ],
                [
                    'field' => 'discount',
                    'label' => 'تخفیف',
                    'visible' => true,
                    'aggregation' => 'sum',
                    'format' => 'currency',
                ],
                [
                    'field' => 'created_at',
                    'label' => 'تاریخ',
                    'visible' => true,
                    'aggregation' => 'none',
                    'format' => 'date',
                ],
            ],
            'filters' => [
                [
                    'field' => 'created_at',
                    'operator' => 'greater_or_equal',
                    'value' => date('Y-m-01'), // Start of current month
                ],
            ],
            'grouping' => [
                ['field' => 'customer_name'],
                ['field' => 'product_name'],
                ['field' => 'created_at'],
            ],
            'sorting' => [
                [
                    'field' => 'created_at',
                    'direction' => 'desc',
                ],
            ],
            'chart' => [
                'type' => 'bar',
                'x_axis' => 'product_name',
                'y_axis' => 'total_amount',
                'title' => 'فروش به تفکیک محصول',
            ],
        ];
    }
}
