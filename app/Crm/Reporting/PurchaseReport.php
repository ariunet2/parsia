<?php

namespace App\Crm\Reporting;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * گزارش خرید و سودآوری بر پایهٔ ردیف‌های فاکتور خرید. مبلغ‌ها به تومان و برگشت خرید
 * با علامت منفی ذخیره شده است. دید بهای خرید با مجوز crm.sales.fields.purchase_cost.view
 * و شاخص‌های سود با مجوز crm.sales.fields.profit.view کنترل می‌شود.
 */
final class PurchaseReport
{
    public const DIMENSIONS = ['product', 'supplier', 'product_group'];

    public const GRANULARITIES = ['day', 'month', 'year'];

    private const COLUMNS = [
        'product' => ['p.id', 'p.name'],
        'supplier' => ['s.id', 's.name'],
        'product_group' => ['p.group_code', 'p.group_name'],
    ];

    private const CHANGE_METRICS = ['invoice_amount', 'return_amount', 'discount_amount', 'net_purchase', 'invoice_count', 'quantity', 'weight_kg', 'avg_unit_price'];

    public function __construct(private readonly User $user) {}

    /** @return array{current: array<string, mixed>, previous: array<string, mixed>, change: array<string, array<string, float|null>>} */
    public function summary(ReportFilter $filter): array
    {
        $current = $this->totals($filter);
        $previous = $this->totals($filter->previous());
        $change = [];
        foreach (self::CHANGE_METRICS as $metric) {
            if (array_key_exists($metric, $current)) {
                $change[$metric] = self::change((float) $current[$metric], (float) $previous[$metric]);
            }
        }

        return compact('current', 'previous', 'change');
    }

    /** خرید به تفکیک کالا، تأمین‌کننده یا گروه کالا با سهم از کل و مقایسهٔ دورهٔ اختیاری. @return list<array<string, mixed>> */
    public function breakdown(ReportFilter $filter, string $dimension, int $limit = 100, bool $compare = false): array
    {
        [$key, $label] = self::COLUMNS[$dimension] ?? throw new InvalidArgumentException('بُعد گزارش خرید معتبر نیست.');
        $total = (float) $this->totals($filter)['net_purchase'];
        $rows = $this->grouped($filter, $key, $label)
            ->orderByRaw('net_purchase DESC')
            ->orderByRaw('group_key')
            ->limit(max(1, min(500, $limit)))
            ->get();
        $previous = $compare
            ? $this->grouped($filter->previous(), $key, $label)->get()->keyBy(fn (object $row): string => (string) $row->group_key)
            : collect();

        return $rows->map(function (object $row) use ($dimension, $total, $previous, $compare): array {
            $item = [
                'key' => $row->group_key,
                'label' => $row->group_label ?? 'نامشخص',
            ] + $this->metrics($row);
            $item['share_percent'] = $total != 0.0 ? round($item['net_purchase'] / $total * 100, 1) : null;
            if ($compare) {
                $before = (float) ($previous->get((string) $row->group_key)->net_purchase ?? 0);
                $item['previous_net_purchase'] = round($before, 2);
                $item['change'] = self::change($item['net_purchase'], $before);
            }

            return $item;
        })->all();
    }

    /**
     * روند میانگین موزون قیمت خرید به گام روز، ماه یا سال شمسی.
     * @return list<array<string, mixed>>
     */
    public function priceTrend(ReportFilter $filter, string $granularity): array
    {
        $key = self::bucket($granularity);
        $rows = $this->grouped($filter, $key, null)
            ->whereNotNull('pi.local_date')
            ->orderByRaw('group_key')
            ->get();

        return $rows->map(fn (object $row): array => [
            'key' => (string) $row->group_key,
            'label' => self::bucketLabel($granularity, (string) $row->group_key),
            'avg_unit_price' => (float) $row->quantity != 0.0 ? round((float) $row->net_purchase / (float) $row->quantity, 2) : 0.0,
            'net_purchase' => round((float) $row->net_purchase, 2),
            'quantity' => round((float) $row->quantity, 3),
        ])->all();
    }

    /**
     * روند ماهانهٔ قیمت خرید کالاهای پر خرید.
     * @return list<array<string, mixed>>
     */
    public function productPriceTrends(ReportFilter $filter, int $limit = 20): array
    {
        $top = $this->grouped($filter, 'p.id', 'p.name')
            ->orderByRaw('net_purchase DESC')
            ->limit(max(1, min(100, $limit)))
            ->get();

        $rows = ReportAccess::purchaseLines($filter, $this->user)
            ->selectRaw('p.id AS product_id, p.name AS product_name, (pi.jalali_year * 100 + pi.jalali_month) AS month_key,
                COALESCE(SUM(l.net_amount), 0) AS net_amount, COALESCE(SUM(l.quantity), 0) AS quantity')
            ->groupByRaw('p.id, p.name, pi.jalali_year, pi.jalali_month')
            ->orderByRaw('product_id')->orderByRaw('month_key')
            ->get();

        $months = $rows->groupBy('product_id');
        $labels = [];
        foreach ($rows as $row) {
            $labels[$row->month_key] ??= SalesReport::monthLabel((int) $row->month_key);
        }

        return $top->map(function (object $product) use ($months, $labels): array {
            $series = collect($months->get($product->group_key) ?? [])->map(fn (object $month): array => [
                'key' => (string) $month->month_key,
                'label' => $labels[$month->month_key],
                'avg_unit_price' => (float) $month->quantity != 0.0 ? round((float) $month->net_amount / (float) $month->quantity, 2) : 0.0,
            ])->values();

            return [
                'key' => $product->group_key,
                'label' => $product->group_label,
                'net_purchase' => round((float) $product->net_purchase, 2),
                'quantity' => round((float) $product->quantity, 3),
                'months' => $series->all(),
            ];
        })->all();
    }

    /**
     * مقایسهٔ خرید و فروش به تفکیک کالا؛ فروش با محدودهٔ دید مشتری کاربر.
     * @return list<array<string, mixed>>
     */
    public function versusSales(ReportFilter $filter, int $limit = 20): array
    {
        $purchase = $this->grouped($filter, 'p.id', 'p.name')->get();
        $sales = DB::table('sales_invoice_lines as l')
            ->join('sales_invoices as i', 'i.id', '=', 'l.sales_invoice_id')
            ->join('customers as c', 'c.id', '=', 'i.customer_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('i.status', 'final')
            ->where('i.invoiced_at', '>=', $filter->from->format('Y-m-d H:i:s'))
            ->where('i.invoiced_at', '<', $filter->to->format('Y-m-d H:i:s'))
            ->selectRaw('p.id AS group_key, MAX(p.name) AS group_label, COALESCE(SUM(l.net_amount), 0) AS net_sales')
            ->groupByRaw('p.id');
        $sales = ReportAccess::restrictCustomers($sales, $this->user)->get()->keyBy(fn (object $row): string => (string) $row->group_key);

        $rows = $purchase->keyBy(fn (object $row): string => (string) $row->group_key);
        foreach ($sales as $productId => $saleRow) {
            if (! $rows->has($productId)) {
                $rows->put($productId, (object) ['group_key' => $saleRow->group_key, 'group_label' => $saleRow->group_label, 'net_purchase' => 0, 'quantity' => 0]);
            }
        }

        return $rows->sortByDesc(fn (object $row): float => max((float) $row->net_purchase, (float) ($sales->get((string) $row->group_key)->net_sales ?? 0)))
            ->take(max(1, min(100, $limit)))
            ->map(function (object $row) use ($sales): array {
                $netSales = (float) ($sales->get((string) $row->group_key)->net_sales ?? 0);

                return [
                    'key' => $row->group_key,
                    'label' => $row->group_label ?? 'نامشخص',
                    'net_purchase' => round((float) $row->net_purchase, 2),
                    'net_sales' => round($netSales, 2),
                    'sales_minus_purchase' => round($netSales - (float) $row->net_purchase, 2),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * سودآوری از سمت فروش (بهای تمام‌شده روی ردیف‌های فروش) به تفکیک کالا، مشتری یا گروه کالا.
     * @return list<array<string, mixed>>
     */
    public function profitability(ReportFilter $filter, string $dimension, int $limit = 100, bool $compare = false): array
    {
        if (! ReportAccess::canViewProfit($this->user)) {
            return [];
        }

        return (new SalesReport($this->user))->breakdown($filter, $dimension, $limit, $compare);
    }

    /** @return array<string, mixed> */
    public function totals(ReportFilter $filter): array
    {
        $row = ReportAccess::purchaseLines($filter, $this->user)
            ->selectRaw(implode(', ', $this->metricColumns()))
            ->first();

        return $this->metrics($row);
    }

    private function grouped(ReportFilter $filter, string $keyExpression, ?string $labelExpression): Builder
    {
        $select = "{$keyExpression} AS group_key".($labelExpression !== null ? ", MAX({$labelExpression}) AS group_label" : '');

        return ReportAccess::purchaseLines($filter, $this->user)
            ->selectRaw($select.', '.implode(', ', $this->metricColumns()))
            ->groupByRaw($keyExpression);
    }

    /** @return list<string> */
    private function metricColumns(): array
    {
        return [
            "COALESCE(SUM(CASE WHEN pi.document_type = 'invoice' THEN l.net_amount END), 0) AS invoice_amount",
            "COALESCE(-SUM(CASE WHEN pi.document_type = 'return' THEN l.net_amount END), 0) AS return_amount",
            "COALESCE(SUM(CASE WHEN pi.document_type = 'invoice' THEN l.discount_amount END), 0) AS discount_amount",
            'COALESCE(SUM(l.net_amount), 0) AS net_purchase',
            "COUNT(DISTINCT CASE WHEN pi.document_type = 'invoice' THEN pi.id END) AS invoice_count",
            'COALESCE(SUM(l.quantity), 0) AS quantity',
            'COALESCE(SUM(CASE WHEN p.weight_kg IS NOT NULL THEN l.quantity * p.weight_kg END), 0) AS weight_kg',
        ];
    }

    /** @param object{invoice_amount: mixed, return_amount: mixed, discount_amount: mixed, net_purchase: mixed, invoice_count: mixed, quantity: mixed, weight_kg: mixed} $row @return array<string, mixed> */
    private function metrics(object $row): array
    {
        $quantity = (float) $row->quantity;
        $netPurchase = (float) $row->net_purchase;

        return [
            'invoice_amount' => round((float) $row->invoice_amount, 2),
            'return_amount' => round((float) $row->return_amount, 2),
            'discount_amount' => round((float) $row->discount_amount, 2),
            'net_purchase' => round($netPurchase, 2),
            'invoice_count' => (int) $row->invoice_count,
            'quantity' => round($quantity, 3),
            'weight_kg' => round((float) $row->weight_kg, 3),
            'avg_unit_price' => $quantity != 0.0 ? round($netPurchase / $quantity, 2) : 0.0,
        ];
    }

    private static function bucket(string $granularity): string
    {
        return match ($granularity) {
            'day' => 'pi.local_date',
            'month' => '(pi.jalali_year * 100 + pi.jalali_month)',
            'year' => 'pi.jalali_year',
            default => throw new InvalidArgumentException('گام زمانی معتبر نیست.'),
        };
    }

    private static function bucketLabel(string $granularity, string $key): string
    {
        return match ($granularity) {
            'day' => $key,
            'month' => SalesReport::monthLabel((int) $key),
            default => $key,
        };
    }

    /** @return array{amount: float, percent: float|null} */
    private static function change(float $now, float $before): array
    {
        return [
            'amount' => round($now - $before, 2),
            'percent' => $before != 0.0 ? round(($now - $before) / abs($before) * 100, 1) : null,
        ];
    }
}
