<?php

namespace App\Crm\ReportBuilder\Templates;

class CustomerByCityTemplate extends ReportTemplate
{
    public function getName(): string { return 'مشتریان به تفکیک شهر'; }
    public function getDescription(): string { return 'توزیع جغرافیایی مشتریان'; }
    public function getDataSource(): string { return 'customers'; }
    public function getCategory(): string { return 'customers'; }

    public function getConfig(): array
    {
        return [
            'columns' => [
                ['field' => 'city', 'label' => 'شهر', 'visible' => true],
                ['field' => 'id', 'label' => 'تعداد', 'visible' => true, 'aggregation' => 'count'],
            ],
            'grouping' => [['field' => 'city']],
            'sorting' => [['field' => 'id', 'direction' => 'desc']],
            'chart' => ['type' => 'pie', 'x_axis' => 'city', 'y_axis' => 'id'],
        ];
    }
}
