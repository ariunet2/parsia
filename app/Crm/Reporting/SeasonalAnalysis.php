<?php

namespace App\Crm\Reporting;

use App\Models\User;

/**
 * تحلیل مناسبتی و فصلی: سهم هر ماه شمسی و هر پنجرهٔ مناسبتی (یلدا، نوروز، رمضان)
 * از خرید هر مشتری. کاربر NULL یعنی موتور سیستمی بدون محدودیت دید.
 */
final class SeasonalAnalysis
{
    public const MONTHS = JalaliCalendar::MONTHS;

    /** پنجرهٔ تحلیل فصلی مستقل از بازهٔ گزارش: ۲۴ ماه پایانی تا پایان بازه. */
    public const ANALYSIS_MONTHS = 24;

    public function __construct(private readonly ?User $user = null) {}

    /**
     * پرچم فصلی و سهم مناسبتی هر مشتری؛ سبد و فاصلهٔ خریدها در پنجرهٔ تحلیل.
     * @return list<array<string, mixed>>
     */
    public function rows(ReportFilter $filter, int $limit = 100): array
    {
        $analysisFilter = $filter->withRange($filter->to->subMonths(self::ANALYSIS_MONTHS), $filter->to);

        $monthly = $this->salesLines($analysisFilter)
            ->selectRaw('c.id AS customer_id, MAX(c.display_name) AS display_name, i.jalali_month AS month,
                COALESCE(SUM(l.net_amount), 0) AS net_sales, COALESCE(SUM(l.quantity), 0) AS quantity,
                COUNT(DISTINCT i.id) AS invoice_count, COUNT(DISTINCT l.product_id) AS distinct_products')
            ->groupByRaw('c.id, i.jalali_month')
            ->get();

        $dates = $this->salesLines($analysisFilter)
            ->selectRaw('DISTINCT c.id AS customer_id, i.local_date')
            ->get();

        $intervals = [];
        foreach ($dates->groupBy('customer_id') as $customerId => $rows) {
            $rows = $rows->sortBy('local_date')->values();
            $days = [];
            for ($index = 1; $index < $rows->count(); $index++) {
                $days[] = \Illuminate\Support\Carbon::parse($rows[$index - 1]->local_date)
                    ->diffInDays(\Illuminate\Support\Carbon::parse($rows[$index]->local_date));
            }
            $intervals[(int) $customerId] = $days === [] ? null : round(abs(array_sum($days) / count($days)), 1);
        }

        $peakShare = (float) config('crm.bi.seasonal_peak_share', 0.5);
        $result = [];
        foreach ($monthly->groupBy('customer_id') as $customerId => $monthRows) {
            $customerId = (int) $customerId;
            $total = (float) $monthRows->sum('net_sales');
            if ($total <= 0.0) {
                continue;
            }
            $shares = [];
            foreach ($monthRows as $row) {
                $shares[(int) $row->month] = round((float) $row->net_sales / $total, 3);
            }
            arsort($shares);
            $peakMonth = array_key_first($shares);
            $peakShareValue = (float) $shares[$peakMonth];

            $result[] = [
                'key' => $customerId,
                'label' => $monthRows->first()->display_name,
                'net_sales' => round($total, 2),
                'invoice_count' => (int) $monthRows->sum('invoice_count'),
                'distinct_products' => (int) $monthRows->max('distinct_products'),
                'interval_days' => $intervals[$customerId] ?? null,
                'month_shares' => array_map(
                    fn (int $month, float $share): array => ['month' => $month, 'label' => self::MONTHS[$month - 1], 'share' => $share],
                    array_keys($shares),
                    $shares,
                ),
                'peak_month' => $peakMonth,
                'peak_month_label' => self::MONTHS[$peakMonth - 1],
                'peak_share' => round($peakShareValue, 3),
                'is_seasonal' => $peakShareValue >= $peakShare,
                'occasions' => array_map(
                    fn (array $occasion): array => $this->occasionShare($occasion, $shares, $total),
                    $this->occasions(),
                ),
            ];
        }

        usort($result, fn (array $a, array $b): int => [$b['net_sales'], $b['key']] <=> [$a['net_sales'], $a['key']]);

        return array_slice($result, 0, max(1, min(500, $limit)));
    }

    /** کوئری ردیف‌های فروش با محدودیت کاربر یا بدون آن برای موتور سیستمی. */
    private function salesLines(ReportFilter $filter): \Illuminate\Database\Query\Builder
    {
        return $this->user !== null ? ReportAccess::salesLines($filter, $this->user) : ReportAccess::salesLinesUnscoped($filter);
    }

    /** پنجره‌های مناسبتی پیکربندی‌شده با ماه‌های شمسی مربوطه. @return list<array{key: string, name: string, months: list<int>}> */
    public function occasions(): array
    {
        $occasions = config('crm.bi.occasions', []);
        $result = [];
        foreach ($occasions as $occasion) {
            if (! is_array($occasion) || ! isset($occasion['key'], $occasion['name'], $occasion['months']) || ! is_array($occasion['months'])) {
                continue;
            }
            $months = array_values(array_filter($occasion['months'], fn ($month): bool => is_int($month) && $month >= 1 && $month <= 12));
            if ($months === []) {
                continue;
            }
            $result[] = ['key' => (string) $occasion['key'], 'name' => (string) $occasion['name'], 'months' => $months];
        }

        return $result;
    }

    /** سهم پنجرهٔ مناسبتی از کل خرید مشتری با جمع ماه‌های همان پنجره. */
    private function occasionShare(array $occasion, array $shares, float $total): array
    {
        $amount = 0.0;
        foreach ($occasion['months'] as $month) {
            if ($month >= 1 && $month <= 12) {
                $amount += (float) ($shares[$month] ?? 0.0) * $total;
            }
        }

        return [
            'key' => $occasion['key'],
            'name' => $occasion['name'],
            'months' => $occasion['months'],
            'share' => round($amount / $total, 3),
        ];
    }
}
