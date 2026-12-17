<?php

namespace App\Crm\ReportBuilder\Templates;

class InventoryStatusTemplate extends ReportTemplate
{
    public function getName(): string { return 'وضعیت موجودی'; }
    public function getDescription(): string { return 'گزارش موجودی کالاها'; }
    public function getDataSource(): string { return 'products'; }
    public function getCategory(): string { return 'inventory'; }

    public function getConfig(): array
    {
        return [
            'columns' => [
                ['field' => 'name', 'label' => 'محصول', 'visible' => true],
                ['field' => 'sku', 'label' => 'کد', 'visible' => true],
                ['field' => 'stock', 'label' => 'موجودی', 'visible' => true],
                ['field' => 'category', 'label' => 'دسته', 'visible' => true],
            ],
            'filters' => [['field' => 'stock', 'operator' => 'greater_than', 'value' => 0]],
            'sorting' => [['field' => 'stock', 'direction' => 'asc']],
        ];
    }
}
