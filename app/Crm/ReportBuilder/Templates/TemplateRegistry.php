<?php

namespace App\Crm\ReportBuilder\Templates;

class TemplateRegistry
{
    private array $templates = [];

    public function __construct()
    {
        $this->register();
    }

    private function register(): void
    {
        $this->templates = [
            'sales-summary' => new SalesSummaryTemplate(),
            'sales-by-product' => new SalesByProductTemplate(),
            'sales-by-customer' => new SalesByCustomerTemplate(),
            'sales-trend' => new SalesTrendTemplate(),
            'customer-list' => new CustomerListTemplate(),
            'customer-rfm' => new CustomerRfmTemplate(),
            'customer-city' => new CustomerByCityTemplate(),
            'product-performance' => new ProductPerformanceTemplate(),
            'inventory-status' => new InventoryStatusTemplate(),
            'profit-analysis' => new ProfitAnalysisTemplate(),
            'top-sellers' => new TopSellersTemplate(),
            'revenue-forecast' => new RevenueForecastTemplate(),
        ];
    }

    public function all(): array
    {
        return array_map(fn($template) => $template->toArray(), $this->templates);
    }

    public function get(string $key): ?ReportTemplate
    {
        return $this->templates[$key] ?? null;
    }

    public function exists(string $key): bool
    {
        return isset($this->templates[$key]);
    }
}
