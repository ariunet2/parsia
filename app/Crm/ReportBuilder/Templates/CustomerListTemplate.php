<?php

namespace App\Crm\ReportBuilder\Templates;

class CustomerListTemplate extends ReportTemplate
{
    public function getName(): string
    {
        return 'لیست مشتریان';
    }

    public function getDescription(): string
    {
        return 'لیست کامل مشتریان با اطلاعات تماس و خریدها';
    }

    public function getDataSource(): string
    {
        return 'customers';
    }

    public function getIcon(): string
    {
        return 'users';
    }

    public function getCategory(): string
    {
        return 'customers';
    }

    public function getConfig(): array
    {
        return [
            'columns' => [
                ['field' => 'name', 'label' => 'نام', 'visible' => true],
                ['field' => 'email', 'label' => 'ایمیل', 'visible' => true],
                ['field' => 'phone', 'label' => 'تلفن', 'visible' => true],
                ['field' => 'city', 'label' => 'شهر', 'visible' => true],
                [
                    'field' => 'total_purchases',
                    'label' => 'مجموع خرید',
                    'visible' => true,
                    'aggregation' => 'sum',
                    'format' => 'currency',
                ],
                [
                    'field' => 'last_purchase_date',
                    'label' => 'آخرین خرید',
                    'visible' => true,
                    'format' => 'date',
                ],
            ],
            'filters' => [],
            'grouping' => [],
            'sorting' => [
                ['field' => 'total_purchases', 'direction' => 'desc'],
            ],
            'chart' => [
                'type' => 'pie',
                'x_axis' => 'city',
                'y_axis' => 'total_purchases',
                'title' => 'توزیع مشتریان به تفکیک شهر',
            ],
        ];
    }
}
