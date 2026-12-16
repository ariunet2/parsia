<?php

namespace App\Crm\Reporting;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * مدل RFM بر پایهٔ بازهٔ گزارش: تازگی (روز از آخرین خرید نسبت به پایان بازه)،
 * تکرار (شمار فاکتور) و ارزش (فروش خالص). امتیازها ۱ تا ۵ با جایگاه نسبی مقدارها
 * و گروه‌بندی رفتاری با اقدام پیشنهادی انجام می‌شود؛ مشتریان بدون خرید در گروه
 * «ازدست‌رفته» می‌مانند.
 */
final class RfmReport
{
    /** @var array<string, array{label: string, action: string}> */
    public const SEGMENTS = [
        'valuable' => ['label' => 'ارزشمند', 'action' => 'خدمات ویژه و افزایش تنوع سبد'],
        'loyal' => ['label' => 'وفادار', 'action' => 'معرفی محصول مکمل'],
        'new' => ['label' => 'جدید', 'action' => 'پیگیری خرید دوم'],
        'growth' => ['label' => 'مستعد رشد', 'action' => 'بررسی افزایش تنوع سبد و محصول مکمل'],
        'at_risk' => ['label' => 'در معرض ریزش', 'action' => 'بررسی کاهش خرید و تماس نگهدارنده'],
        'lost' => ['label' => 'ازدست‌رفته', 'action' => 'تماس برای بازگشت مشتری'],
        'seasonal' => ['label' => 'فصلی', 'action' => 'تماس پیش از فصل خرید'],
        'regular' => ['label' => 'پایدار', 'action' => 'حفظ ارتباط دوره‌ای'],
    ];

    public function __construct(private readonly User $user) {}

    /**
     * امتیاز RFM، گروه رفتاری و اقدام پیشنهادی هر مشتری قابل‌دیدن.
     * @return list<array<string, mixed>>
     */
    public function segments(ReportFilter $filter, int $limit = 100): array
    {
        $current = ReportAccess::salesLines($filter, $this->user)
            ->selectRaw('c.id AS customer_id, MAX(c.display_name) AS display_name,
                COUNT(DISTINCT i.id) AS invoice_count, COALESCE(SUM(l.net_amount), 0) AS net_sales,
                MAX(i.invoiced_at) AS last_at')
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

        $seasonal = [];
        foreach ((new SeasonalAnalysis($this->user))->rows($filter, 500) as $row) {
            $seasonal[$row['key']] = $row;
        }

        $visible = ReportAccess::restrictCustomers(DB::table('customers as c'), $this->user)
            ->selectRaw('c.id AS customer_id, c.display_name')
            ->get();

        $rows = [];
        foreach ($visible as $customer) {
            $id = (int) $customer->customer_id;
            $now = $current->get($id);
            $ever = $lifetime->get($id);
            $invoiceCount = (int) ($now?->invoice_count ?? 0);
            $netSales = round((float) ($now?->net_sales ?? 0), 2);
            $recencyDays = $now?->last_at !== null
                ? abs((int) Carbon::parse((string) $filter->to)->diffInDays(Carbon::parse((string) $now->last_at)))
                : ($ever?->last_ever !== null ? abs((int) Carbon::parse((string) $filter->to)->diffInDays(Carbon::parse((string) $ever->last_ever))) : null);
            $firstEver = $ever?->first_ever ?? null;
            $isNew = $firstEver !== null && Carbon::parse((string) $firstEver)->gte($filter->from);
            $month = $seasonal[$id] ?? null;

            $rows[$id] = [
                'key' => $id,
                'label' => $customer->display_name,
                'recency_days' => $recencyDays,
                'frequency' => $invoiceCount,
                'monetary' => $netSales,
                'is_new' => $isNew,
                'seasonal' => $month !== null && $month['is_seasonal'] ? $month : null,
            ];
        }

        $purchasers = array_filter($rows, fn (array $row): bool => $row['frequency'] > 0);
        $r = $this->scoreList(array_column($purchasers, 'recency_days', 'key'), false);
        $f = $this->scoreList(array_column($purchasers, 'frequency', 'key'), true);
        $m = $this->scoreList(array_column($purchasers, 'monetary', 'key'), true);

        foreach ($rows as $id => $row) {
            $row['r'] = $r[$id] ?? 1;
            $row['f'] = $f[$id] ?? 1;
            $row['m'] = $m[$id] ?? 1;
            $row['rfm'] = sprintf('%d%d%d', $row['r'], $row['f'], $row['m']);
            $segment = $this->segmentOf($row);
            $row['segment'] = $segment;
            $row['segment_label'] = self::SEGMENTS[$segment]['label'];
            $row['suggested_action'] = self::SEGMENTS[$segment]['action'];
            $rows[$id] = $row;
        }

        usort($rows, fn (array $a, array $b): int => [$b['monetary'], $b['key']] <=> [$a['monetary'], $a['key']]);

        return array_slice($rows, 0, max(1, min(500, $limit)));
    }

    /** خلاصهٔ شمار مشتریان هر گروه رفتاری. @return array<string, int> */
    public function segmentCounts(ReportFilter $filter): array
    {
        $counts = [];
        foreach ($this->segments($filter, 500) as $row) {
            $counts[$row['segment']] = ($counts[$row['segment']] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * گروه رفتاری بر پایهٔ امتیازها؛ ترتیب اهمیت: ارزشمند، وفادار، جدید،
     * مستعد رشد، در معرض ریزش، ازدست‌رفته، فصلی و در پایان پایدار.
     */
    private function segmentOf(array $row): string
    {
        if ($row['frequency'] === 0) {
            return 'lost';
        }
        if ($row['r'] >= 4 && $row['f'] >= 4 && $row['m'] >= 4) {
            return 'valuable';
        }
        if ($row['r'] >= 3 && $row['f'] >= 4) {
            return 'loyal';
        }
        if ($row['is_new'] || ($row['r'] >= 4 && $row['f'] <= 2)) {
            return 'new';
        }
        if ($row['r'] >= 3 && $row['m'] >= 3 && $row['f'] >= 2) {
            return 'growth';
        }
        if ($row['r'] <= 2 && $row['f'] >= 3) {
            return 'at_risk';
        }
        if ($row['r'] == 1 && $row['f'] <= 2) {
            return 'lost';
        }
        if ($row['seasonal'] !== null && $row['seasonal']['is_seasonal']) {
            return 'seasonal';
        }

        return 'regular';
    }

    /**
     * امتیاز ۱ تا ۵ بر پایهٔ جایگاه نسبی مقدارها با هم‌ارزی تای‌ها.
     *
     * @param array<int, int|float|null> $values
     * @return array<int, int>
     */
    private function scoreList(array $values, bool $higherBetter): array
    {
        $entries = array_filter($values, fn ($val): bool => $val !== null);
        if ($entries === []) {
            return [];
        }
        $unique = array_values(array_unique($entries));
        sort($unique);
        $count = count($unique);

        $scores = [];
        foreach ($entries as $id => $val) {
            $index = array_search($val, $unique, true);
            $index = $index === false ? 0 : $index;
            if ($count === 1) {
                $percentile = 0.5;
            } else {
                $percentile = $index / ($count - 1);
            }
            if (! $higherBetter) {
                $percentile = 1 - $percentile;
            }
            $scores[$id] = max(1, min(5, (int) round($percentile * 4) + 1));
        }

        return $scores;
    }
}
