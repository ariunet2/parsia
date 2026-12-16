<?php

namespace App\Crm\Reporting;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * گزارش مشتریان بر پایهٔ فاکتورهای فروش با محدودهٔ دید کاربر:
 * شاخصهای هر مشتری، جنبش خرید نسبت به دورهٔ هم‌طول قبل، مشتریان جدید/بازگشتی،
 * فاصلهٔ خریدها، تنوع سبد و تحلیل پارتو.
 */
final class CustomerReport
{
    /** آستانهٔ نسبی برای تشخیص افزایش یا کاهش خرید. */
    public const MOVEMENT_THRESHOLD = 0.1;

    public const METRICS = ['net_sales', 'gross_profit'];

    public function __construct(private readonly User $user) {}

    /**
     * همهٔ مشتریان قابل‌دیدن با شاخص‌های دوره، جنبش، پرچم جدید/بازگشتی و سهم پارتو؛
     * مرتب بر پایهٔ متریک انتخابی. مشتریان بدون خرید مقدار صفر دارند.
     * @return list<array<string, mixed>>
     */
    public function rows(ReportFilter $filter, string $metric = 'net_sales', int $limit = 100): array
    {
        $metric = in_array($metric, self::METRICS, true) && $this->canProfit() ? $metric : 'net_sales';
        $rows = $this->aggregate($filter);
        usort($rows, fn (array $a, array $b): int => [$b[$metric], $b['key']] <=> [$a[$metric], $a['key']]);

        return array_slice($rows, 0, max(1, min(500, $limit)));
    }

    /** مشتریان برتر بر پایهٔ فروش یا سود؛ فقط خریداران دورهٔ جاری. @return list<array<string, mixed>> */
    public function top(ReportFilter $filter, string $metric = 'net_sales', int $limit = 100): array
    {
        $metric = in_array($metric, self::METRICS, true) && $this->canProfit() ? $metric : 'net_sales';
        $rows = array_values(array_filter($this->aggregate($filter), fn (array $row): bool => (float) $row[$metric] > 0.0));
        usort($rows, fn (array $a, array $b): int => [$b[$metric], $b['key']] <=> [$a[$metric], $a['key']]);

        return array_slice($rows, 0, max(1, min(500, $limit)));
    }

    /** مشتریان بدون خرید در دوره به‌همراه روزهای گذشته از آخرین خرید همیشگی. @return list<array<string, mixed>> */
    public function noPurchase(ReportFilter $filter, int $limit = 100): array
    {
        $rows = array_values(array_filter($this->aggregate($filter), fn (array $row): bool => $row['movement'] === 'no_purchase'));
        usort($rows, fn (array $a, array $b): int => [$b['days_since_last_purchase'] ?? PHP_INT_MAX, $b['key']] <=> [$a['days_since_last_purchase'] ?? PHP_INT_MAX, $a['key']]);

        return array_slice($rows, 0, max(1, min(500, $limit)));
    }

    /** مشتریان دارای افزایش یا کاهش خرید نسبت به دورهٔ قبل. @return list<array<string, mixed>> */
    public function movement(ReportFilter $filter, string $direction, int $limit = 100): array
    {
        $direction = $direction === 'increasing' ? 'increasing' : 'decreasing';
        $rows = array_values(array_filter($this->aggregate($filter), fn (array $row): bool => $row['movement'] === $direction));
        usort($rows, function (array $a, array $b) use ($direction): int {
            $change = fn (array $row): float => abs((float) ($row['change']['amount'] ?? 0));

            return [$change($b), $b['key']] <=> [$change($a), $a['key']];
        });

        return array_slice($rows, 0, max(1, min(500, $limit)));
    }

    /**
     * تحلیل پارتو: خریداران مرتب بر پایهٔ فروش با سهم تجمعی و پرچم «در ۸۰٪ اول».
     * @return list<array<string, mixed>>
     */
    public function pareto(ReportFilter $filter, int $limit = 100): array
    {
        $rows = array_values(array_filter($this->aggregate($filter), fn (array $row): bool => (float) $row['net_sales'] > 0.0));
        usort($rows, fn (array $a, array $b): int => [$b['net_sales'], $b['key']] <=> [$a['net_sales'], $a['key']]);

        $total = array_sum(array_map(fn (array $row): float => (float) $row['net_sales'], $rows));
        $cumulative = 0.0;
        $result = [];
        foreach ($rows as $index => $row) {
            $cumulative += (float) $row['net_sales'];
            $row['rank'] = $index + 1;
            $row['cumulative_share_percent'] = $total != 0.0 ? round($cumulative / $total * 100, 1) : null;
            $row['in_first_80_percent'] = $total != 0.0 && ($cumulative - (float) $row['net_sales']) / $total < 0.8;
            $result[] = $row;
        }

        return array_slice($result, 0, max(1, min(500, $limit)));
    }

    /** @return array<int, array<string, mixed>> */
    private function aggregate(ReportFilter $filter): array
    {
        $profitColumns = $this->canProfit()
            ? ', COALESCE(SUM(CASE WHEN l.cost_amount IS NOT NULL THEN l.net_amount - l.cost_amount END), 0) AS gross_profit,
                COALESCE(SUM(CASE WHEN l.cost_amount IS NOT NULL THEN l.net_amount END), 0) AS profit_base'
            : '';

        $current = ReportAccess::salesLines($filter, $this->user)
            ->selectRaw("c.id AS customer_id, MAX(c.display_name) AS display_name,
                COALESCE(SUM(l.net_amount), 0) AS net_sales,
                COUNT(DISTINCT i.id) AS invoice_count,
                COALESCE(SUM(l.quantity), 0) AS quantity,
                COUNT(DISTINCT l.product_id) AS distinct_products,
                MIN(i.invoiced_at) AS first_at, MAX(i.invoiced_at) AS last_at{$profitColumns}")
            ->groupByRaw('c.id')
            ->get()
            ->keyBy('customer_id');

        $previous = ReportAccess::salesLines($filter->previous(), $this->user)
            ->selectRaw('c.id AS customer_id, COALESCE(SUM(l.net_amount), 0) AS net_sales')
            ->groupByRaw('c.id')
            ->get()
            ->keyBy('customer_id');

        $lifetime = ReportAccess::restrictCustomers(
            DB::table('sales_invoices as i')->join('customers as c', 'c.id', '=', 'i.customer_id')->where('i.status', 'final'),
            $this->user,
        )->selectRaw('c.id AS customer_id, MIN(i.invoiced_at) AS first_ever, MAX(i.invoiced_at) AS last_ever')
            ->groupByRaw('c.id')
            ->get()
            ->keyBy('customer_id');

        $invoiceDates = ReportAccess::salesLines($filter, $this->user)
            ->selectRaw('DISTINCT c.id AS customer_id, i.local_date')
            ->orderByRaw('customer_id')->orderByRaw('i.local_date')
            ->get()
            ->groupBy('customer_id');
        $intervals = [];
        foreach ($invoiceDates as $customerId => $dates) {
            $days = [];
            $previousDay = null;
            foreach ($dates as $row) {
                if ($previousDay !== null && $row->local_date !== $previousDay) {
                    $days[] = Carbon::parse($previousDay)->diffInDays(Carbon::parse($row->local_date));
                }
                $previousDay = $row->local_date;
            }
            $intervals[(int) $customerId] = $days === [] ? null : round(array_sum($days) / count($days), 1);
        }

        $visible = ReportAccess::restrictCustomers(DB::table('customers as c'), $this->user)
            ->selectRaw('c.id AS customer_id, c.display_name')
            ->get();

        $rows = [];
        foreach ($visible as $customer) {
            $id = (int) $customer->customer_id;
            $now = $current->get($id);
            $before = $previous->get($id);
            $ever = $lifetime->get($id);
            $netSales = round((float) ($now?->net_sales ?? 0), 2);
            $previousSales = round((float) ($before?->net_sales ?? 0), 2);
            $invoiceCount = (int) ($now?->invoice_count ?? 0);
            $firstEver = $ever?->first_ever ?? null;
            $lastEver = $ever?->last_ever ?? null;

            $row = [
                'key' => $id,
                'label' => $customer->display_name,
                'net_sales' => $netSales,
                'invoice_count' => $invoiceCount,
                'quantity' => round((float) ($now?->quantity ?? 0), 3),
                'distinct_products' => (int) ($now?->distinct_products ?? 0),
                'average_order_value' => $invoiceCount > 0 ? round($netSales / $invoiceCount, 2) : null,
                'first_purchase_at' => $now?->first_at !== null ? (string) $now->first_at : null,
                'last_purchase_at' => $now?->last_at !== null ? (string) $now->last_at : ($lastEver !== null ? (string) $lastEver : null),
                'interval_days' => $intervals[$id] ?? null,
                'is_new' => $firstEver !== null && Carbon::parse((string) $firstEver)->gte($filter->from),
                'is_returning' => $invoiceCount > 0 && $previousSales == 0.0 && $firstEver !== null && Carbon::parse((string) $firstEver)->lt($filter->from),
                'previous_net_sales' => $previousSales,
                'change' => self::change($netSales, $previousSales),
                'movement' => $this->movementOf($netSales, $previousSales, $firstEver, $filter),
            ];
            if ($now !== null) {
                $row['days_since_last_purchase'] = $row['last_purchase_at'] !== null
                    ? abs((int) Carbon::parse((string) $filter->to)->diffInDays(Carbon::parse($row['last_purchase_at'])))
                    : null;
            } else {
                $row['days_since_last_purchase'] = $lastEver !== null
                    ? abs((int) Carbon::parse((string) $filter->to)->diffInDays(Carbon::parse((string) $lastEver)))
                    : null;
            }
            if ($this->canProfit()) {
                $profit = round((float) ($now?->gross_profit ?? 0), 2);
                $base = (float) ($now?->profit_base ?? 0);
                $row['gross_profit'] = $profit;
                $row['margin_percent'] = $base != 0.0 ? round($profit / $base * 100, 2) : null;
            }

            $rows[$id] = $row;
        }

        return array_values($rows);
    }

    private function canProfit(): bool
    {
        return ReportAccess::canViewProfit($this->user);
    }

    private function movementOf(float $netSales, float $previousSales, ?string $firstEver, ReportFilter $filter): string
    {
        if ($netSales == 0.0) {
            return 'no_purchase';
        }
        if ($previousSales == 0.0) {
            return $firstEver !== null && Carbon::parse($firstEver)->gte($filter->from) ? 'new' : 'returning';
        }
        $threshold = self::MOVEMENT_THRESHOLD;
        if ($netSales > $previousSales * (1 + $threshold)) {
            return 'increasing';
        }
        if ($netSales < $previousSales * (1 - $threshold)) {
            return 'decreasing';
        }

        return 'flat';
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
