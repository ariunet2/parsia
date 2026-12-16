<?php

namespace App\Crm\Reporting;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * داشبورد مدیریتی BI: شاخص‌های دوره با تغییر دوره‌ای، روند ماهانهٔ سال شمسی
 * جاری و قبل، سهم گروه‌های کالا و فروش منطقه‌ای و وضعیت مشتریان و هشدارها.
 */
final class BiDashboard
{
    public function __construct(private readonly User $user) {}

    /** @return array<string, mixed> */
    public function build(ReportFilter $filter): array
    {
        $sales = new SalesReport($this->user);
        $summary = $sales->summary($filter);

        return [
            'range' => [
                'from' => $filter->from->toIso8601String(),
                'to' => $filter->to->toIso8601String(),
            ],
            'totals' => $summary['current'],
            'previous_totals' => $summary['previous'],
            'changes' => $summary['change'],
            'monthly_trend' => $this->monthlyTrend($filter),
            'product_groups' => $sales->breakdown($filter, 'product_group', 8, true),
            'regions' => $sales->breakdown($filter, 'region', 8, false),
            'customers' => $this->customerSummary($filter),
            'alerts' => $this->alertSummary(),
        ];
    }

    /**
     * روند فروش ماهانهٔ سال شمسی جاری و سال قبل به وقت تهران.
     * @return array{current_year: int, previous_year: int, months: list<array<string, mixed>>}
     */
    private function monthlyTrend(ReportFilter $filter): array
    {
        $now = CarbonImmutable::now('UTC');
        [$currentYear] = JalaliCalendar::parts($now);
        $previousYear = $currentYear - 1;
        $from = JalaliCalendar::yearStart($previousYear);
        $to = JalaliCalendar::yearStart($currentYear + 1);
        $trendFilter = $filter->withRange($from, $to);

        $rows = ReportAccess::salesLines($trendFilter, $this->user)
            ->selectRaw('i.jalali_year AS year, i.jalali_month AS month, COALESCE(SUM(l.net_amount), 0) AS net_sales')
            ->groupByRaw('i.jalali_year, i.jalali_month')
            ->orderByRaw('i.jalali_year')->orderByRaw('i.jalali_month')
            ->get();

        $months = [];
        foreach (range(1, 12) as $month) {
            $months[$month] = [
                'month' => $month,
                'label' => JalaliCalendar::MONTHS[$month - 1],
                'current_net_sales' => 0.0,
                'previous_net_sales' => 0.0,
            ];
        }
        foreach ($rows as $row) {
            $key = (int) $row->month;
            if (! isset($months[$key])) {
                continue;
            }
            if ((int) $row->year === $currentYear) {
                $months[$key]['current_net_sales'] = round((float) $row->net_sales, 2);
            } elseif ((int) $row->year === $previousYear) {
                $months[$key]['previous_net_sales'] = round((float) $row->net_sales, 2);
            }
        }

        return [
            'current_year' => $currentYear,
            'previous_year' => $previousYear,
            'months' => array_values($months),
        ];
    }

    /** مشتریان فعال/غیرفعال نسبت به ۹۰ روز پایانی بازه و بازگشتی دوره. @return array<string, int> */
    private function customerSummary(ReportFilter $filter): array
    {
        $recentFrom = $filter->to->subDays(90);
        $active = ReportAccess::restrictCustomers(
            DB::table('sales_invoices as i')->join('customers as c', 'c.id', '=', 'i.customer_id')->where('i.status', 'final')
                ->where('i.invoiced_at', '>=', $recentFrom->format('Y-m-d H:i:s'))
                ->where('i.invoiced_at', '<', $filter->to->format('Y-m-d H:i:s')),
            $this->user,
        )->distinct()->count('c.id');

        $visible = ReportAccess::restrictCustomers(DB::table('customers as c'), $this->user)->count();

        $returning = (new CustomerReport($this->user))->rows($filter, 'net_sales', 500);
        $returningCount = count(array_filter($returning, fn (array $row): bool => $row['is_returning']));

        return [
            'visible' => $visible,
            'active_last_90_days' => $active,
            'inactive' => max(0, $visible - $active),
            'returning' => $returningCount,
        ];
    }

    /** شمار هشدارهای باز به درجهٔ اهمیت؛ کاربر فقط هشدار مشتریان خودش را می‌بیند. */
    private function alertSummary(): array
    {
        if (! class_exists(\App\Models\SalesAlert::class)) {
            return ['open' => 0, 'critical' => 0, 'important' => 0, 'info' => 0];
        }

        $query = \App\Models\SalesAlert::query()->where('status', 'open')
            ->whereHas('customer', fn ($customers) => $customers->visibleTo($this->user));

        return [
            'open' => (clone $query)->count(),
            'critical' => (clone $query)->where('severity', 'critical')->count(),
            'important' => (clone $query)->where('severity', 'important')->count(),
            'info' => (clone $query)->where('severity', 'info')->count(),
        ];
    }
}
