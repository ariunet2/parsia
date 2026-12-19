<?php

namespace App\Crm\ReportBuilder;

use App\Crm\Reporting\ReportAccess;
use App\Models\User;

final class FieldCatalog
{
    private const SOURCES = [
        'sales' => ['فروش', 'chart-line'],
        'purchases' => ['خرید', 'shopping-cart'],
        'customers' => ['مشتریان', 'users'],
        'products' => ['محصولات', 'box'],
        'profitability' => ['سودآوری', 'chart-pie'],
    ];

    public function sources(User $viewer): array
    {
        $sources = [];
        foreach (self::SOURCES as $key => [$label, $icon]) {
            if ($this->allows($key, $viewer)) {
                $sources[] = compact('key', 'label', 'icon');
            }
        }

        return $sources;
    }

    public function allows(string $source, User $viewer): bool
    {
        return ReportAccess::canView($viewer) && match ($source) {
            'sales', 'customers', 'products' => true,
            'purchases' => ReportAccess::canViewPurchases($viewer),
            'profitability' => ReportAccess::canViewProfit($viewer),
            default => false,
        };
    }

    public function fields(string $source, User $viewer): array
    {
        return array_values(array_map(
            static fn (array $definition) => array_diff_key($definition, ['expression' => true]),
            array_filter($this->definitions($source, $viewer), static fn (array $definition) => ! ($definition['legacy'] ?? false)),
        ));
    }

    public function field(string $source, User $viewer, string $key): ?array
    {
        return $this->definitions($source, $viewer)[$key] ?? null;
    }

    public function definitions(string $source, User $viewer): array
    {
        if (! $this->allows($source, $viewer)) {
            return [];
        }

        $sales = [
            'id' => ['شناسه ردیف', 'number', 'l.id'],
            'invoice_id' => ['شناسه سند', 'number', 'i.id'],
            'invoice_number' => ['شماره سند', 'string', 'i.number'],
            'customer_id' => ['شناسه مشتری', 'number', 'c.id'],
            'customer_name' => ['مشتری', 'string', 'c.display_name'],
            'product_id' => ['شناسه محصول', 'number', 'p.id'],
            'product_name' => ['محصول', 'string', 'p.name'],
            'product_group' => ['گروه محصول', 'string', 'p.group_name'],
            'quantity' => ['تعداد', 'number', 'l.quantity'],
            'unit_price' => ['قیمت واحد', 'number', 'l.unit_price'],
            'total_amount' => ['مبلغ خالص فروش', 'number', 'l.net_amount'],
            'discount' => ['تخفیف', 'number', 'l.discount_amount'],
            'weight_kg' => ['وزن خالص (کیلوگرم)', 'number', 'l.quantity * p.weight_kg'],
            'invoice_count' => ['تعداد فاکتور متمایز', 'number', "CASE WHEN i.document_type = 'invoice' THEN i.id END"],
            'status' => ['وضعیت', 'string', 'i.status'],
            'document_type' => ['نوع سند', 'string', 'i.document_type'],
            'invoiced_at' => ['تاریخ سند', 'date', 'i.local_date'],
            'created_at' => ['تاریخ سند', 'date', 'i.local_date'],
        ];

        $fields = match ($source) {
            'sales' => $sales,
            'purchases' => [
                'id' => ['شناسه ردیف', 'number', 'l.id'],
                'invoice_id' => ['شناسه سند', 'number', 'pi.id'],
                'invoice_number' => ['شماره سند', 'string', 'pi.number'],
                'supplier_id' => ['شناسه تأمین‌کننده', 'number', 's.id'],
                'supplier_name' => ['تأمین‌کننده', 'string', 's.name'],
                'product_id' => ['شناسه محصول', 'number', 'p.id'],
                'product_name' => ['محصول', 'string', 'p.name'],
                'product_group' => ['گروه محصول', 'string', 'p.group_name'],
                'quantity' => ['تعداد', 'number', 'l.quantity'],
                'unit_price' => ['قیمت واحد', 'number', 'l.unit_price'],
                'total_amount' => ['مبلغ خالص خرید', 'number', 'l.net_amount'],
                'discount' => ['تخفیف', 'number', 'l.discount_amount'],
                'weight_kg' => ['وزن خالص (کیلوگرم)', 'number', 'l.quantity * p.weight_kg'],
                'invoice_count' => ['تعداد فاکتور متمایز', 'number', "CASE WHEN pi.document_type = 'invoice' THEN pi.id END"],
                'document_type' => ['نوع سند', 'string', 'pi.document_type'],
                'invoiced_at' => ['تاریخ سند', 'date', 'pi.local_date'],
            ],
            'customers' => [
                'id' => ['شناسه مشتری', 'number', 'c.id'],
                'name' => ['نام', 'string', 'c.display_name'],
                'phone' => ['تلفن', 'string', 'c.phone'],
                'email' => ['ایمیل', 'string', 'NULL', true],
                'city' => ['شهر', 'string', 'c.city'],
                'province' => ['استان', 'string', 'c.province'],
                'created_at' => ['تاریخ ثبت', 'date', 'DATE(c.created_at)'],
                'total_purchases' => ['خرید خالص مشتری از ما', 'number', 'COALESCE(facts.total, 0)'],
                'last_purchase_date' => ['آخرین خرید مشتری از ما', 'date', 'facts.last_purchase'],
            ],
            'products' => [
                'id' => ['شناسه محصول', 'number', 'p.id'],
                'name' => ['محصول', 'string', 'p.name'],
                'sku' => ['کد', 'string', 'p.code'],
                'category' => ['گروه', 'string', 'p.group_name'],
                'unit' => ['واحد', 'string', 'p.unit'],
                'stock' => ['موجودی فعلی', 'number', 'inventory.stock'],
                'price' => ['قیمت', 'number', 'NULL', true],
                'created_at' => ['تاریخ ثبت', 'date', 'DATE(p.created_at)'],
                'net_sales' => ['فروش خالص قابل مشاهده', 'number', 'COALESCE(facts.total, 0)'],
                'quantity_sold' => ['تعداد فروش قابل مشاهده', 'number', 'COALESCE(facts.quantity, 0)'],
            ],
            'profitability' => $sales + [
                'cost_amount' => ['بهای تمام‌شده', 'number', 'l.cost_amount'],
                'gross_profit' => ['سود ناخالص با بهای ثبت‌شده', 'number', 'l.net_amount - l.cost_amount'],
                'margin_percent' => ['حاشیه سود وزنی (درصد)', 'number', '100.0 * (l.net_amount - l.cost_amount) / NULLIF(l.net_amount, 0)'],
            ],
        };

        $aggregateProfitOnly = $source === 'profitability' && ! ReportAccess::canViewPurchases($viewer);
        if ($aggregateProfitOnly) {
            unset($fields['cost_amount']);
        }

        $definitions = [];
        foreach ($fields as $field => $spec) {
            [$label, $type, $expression] = $spec;
            $legacy = $spec[3] ?? false;
            $restrictedProfit = $aggregateProfitOnly && in_array($field, ['gross_profit', 'margin_percent'], true);
            $metric = $restrictedProfit || in_array($field, ['invoice_count', 'margin_percent'], true);
            $aggregations = match ($field) {
                'invoice_count' => ['count'],
                'margin_percent' => $restrictedProfit ? ['avg'] : ['none', 'avg'],
                'gross_profit' => $restrictedProfit ? ['sum'] : ['none', 'sum', 'avg', 'min', 'max', 'count'],
                default => $type === 'number' ? ['none', 'sum', 'avg', 'min', 'max', 'count'] : ['none', 'min', 'max', 'count'],
            };
            $definitions[$field] = compact('field', 'label', 'type', 'expression', 'legacy') + [
                'filterable' => ! $legacy && ! $metric,
                'groupable' => ! $legacy && ! $metric,
                'aggregations' => $aggregations,
            ];
        }

        return $definitions;
    }
}
