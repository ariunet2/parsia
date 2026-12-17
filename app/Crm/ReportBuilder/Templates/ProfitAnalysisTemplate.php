<?php

namespace App\Crm\ReportBuilder\Templates;

class ProfitAnalysisTemplate extends ReportTemplate
{
    public function getName(): string { return 'تحلیل سودآوری'; }
    public function getDescription(): string { return 'گزارش سود و درآمد'; }
    public function getDataSource(): string { return 'sales'; }
    public function getCategory(): string { return 'finance'; }

    public function getConfig(): array
    {
        return [
            'columns' => [
                ['field' => 'product_name', 'label' => 'محصول', 'visible' => true],
                ['field' => 'total_amount', 'label' => 'فروش', 'visible' => true, 'aggregation' => 'sum', 'format' => 'currency'],
                ['field' => 'discount', 'label' => 'تخفیف', 'visible' => true, 'aggregation' => 'sum', 'format' => 'currency'],
            ],
            'grouping' => [['field' => 'product_name']],
            'sorting' => [['field' => 'total_amount', 'direction' => 'desc']],
            'chart' => ['type' => 'bar', 'x_axis' => 'product_name', 'y_axis' => 'total_amount'],
        ];
    }
}
