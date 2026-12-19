<?php

namespace App\Crm\Reporting;

use App\Crm\Activity\ActivityReport;
use App\Models\SalesAlert;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Data set of the main CRM dashboard. Every query is scoped by the permissions of the
 * given user; callers decide which parts to request.
 */
final class DashboardData
{
    public const FOLLOW_UP_PREVIEW_LIMIT = 6;

    public const INTERACTION_LIMIT = 6;

    public const TOP_CUSTOMER_LIMIT = 5;

    public const ALERT_LIMIT = 5;

    /** Open alerts, most severe first. */
    public const SEVERITY_ORDER = ['critical', 'important', 'info'];

    private const SEVERITY_LABELS = ['critical' => 'فوری', 'important' => 'مهم', 'info' => 'اطلاع‌رسانی'];

    public function __construct(private readonly User $user) {}

    public static function severityLabel(string $severity): string
    {
        return self::SEVERITY_LABELS[$severity] ?? $severity;
    }

    /**
     * Follow-ups due today and overdue, each ordered by due time.
     *
     * @return array{today: Collection, overdue: Collection}
     */
    public function followUpPreviews(): array
    {
        $previews = [];
        $now = now('UTC');

        foreach (['today', 'overdue'] as $status) {
            $previews[$status] = ActivityReport::applyStatus(ActivityReport::followUpsVisibleTo($this->user), $status, $now)
                ->with(['customer:id,display_name', 'assignedUser:id,name'])
                ->orderBy('due_at')->orderBy('id')
                ->limit(self::FOLLOW_UP_PREVIEW_LIMIT)
                ->get();
        }

        return $previews;
    }

    /** Latest interactions of customers visible to the user, newest first. */
    public function recentInteractions(): Collection
    {
        return ActivityReport::interactionsVisibleTo($this->user)
            ->with(['customer:id,display_name', 'user:id,name'])
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->limit(self::INTERACTION_LIMIT)
            ->get();
    }

    /**
     * Customers with the highest net sales of the period.
     *
     * @return list<array{id: int, display_name: string, net_sales: float, is_returning: bool}>
     */
    public function topCustomers(ReportFilter $filter): array
    {
        $rows = (new CustomerReport($this->user))->rows($filter, 'net_sales', 500);

        $top = [];
        foreach ($rows as $row) {
            $netSales = (float) $row['net_sales'];
            if ($netSales <= 0.0) {
                continue;
            }
            $top[] = [
                'id' => (int) $row['key'],
                'display_name' => (string) $row['label'],
                'net_sales' => $netSales,
                'is_returning' => (bool) $row['is_returning'],
            ];
            if (count($top) >= self::TOP_CUSTOMER_LIMIT) {
                break;
            }
        }

        return $top;
    }

    /** Open alerts of customers visible to the user: critical, important, info; newest first. */
    public function openAlerts(): Collection
    {
        if (! class_exists(SalesAlert::class)) {
            return collect();
        }

        $alerts = collect();
        foreach (self::SEVERITY_ORDER as $severity) {
            $remaining = self::ALERT_LIMIT - $alerts->count();
            if ($remaining <= 0) {
                break;
            }

            $alerts = $alerts->concat(
                SalesAlert::query()
                    ->where('status', 'open')->where('severity', $severity)
                    ->whereHas('customer', fn ($customers) => $customers->visibleTo($this->user))
                    ->with(['customer:id,display_name'])
                    ->orderByDesc('generated_at')->orderByDesc('id')
                    ->limit($remaining)
                    ->get(),
            );
        }

        return $alerts->values();
    }
}
