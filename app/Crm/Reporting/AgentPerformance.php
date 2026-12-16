<?php

namespace App\Crm\Reporting;

use App\Crm\Activity\ActivityReport;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * عملکرد کارشناسان بر پایهٔ دادهٔ فروش فاز ۳ و رخدادهای فاز ۲:
 * فروش خالص و شمار فاکتور به تفکیک کارشناس مسئول فروش، شمار تماس‌های ثبت‌شده،
 * وظایف معوق و در صورت پیکربندی هدف فروش، درصد تحقق هدف.
 */
final class AgentPerformance
{
    public function __construct(private readonly User $viewer) {}

    /**
     * @param list<string> $agentIds
     * @return list<array<string, mixed>>
     */
    public function rows(ReportFilter $filter, array $agentIds = []): array
    {
        $isManager = $this->viewer->hasPermission('crm.activity.assign');
        $agents = ActivityReport::eligibleSalesUsersQuery()->orderBy('name')->orderBy('id')->get(['id', 'name']);
        if (! $isManager) {
            $agents = $agents->where('id', $this->viewer->id)->values();
        }
        if ($agentIds !== []) {
            $agents = $agents->whereIn('id', array_map('intval', $agentIds))->values();
        }

        $sales = ReportAccess::salesLines($filter, $this->viewer)
            ->selectRaw(ReportFilter::AGENT_EXPRESSION.' AS agent_id,
                COALESCE(SUM(l.net_amount), 0) AS net_sales,
                COUNT(DISTINCT CASE WHEN i.document_type = \'invoice\' THEN i.id END) AS invoice_count,
                COUNT(DISTINCT i.customer_id) AS customer_count')
            ->groupByRaw(ReportFilter::AGENT_EXPRESSION)
            ->get()
            ->keyBy('agent_id');

        $newCustomers = ReportAccess::restrictCustomers(
            DB::table('sales_invoices as i')
                ->join('customers as c', 'c.id', '=', 'i.customer_id')
                ->leftJoin('sales_invoices as earlier', function ($join): void {
                    $join->on('earlier.customer_id', '=', 'i.customer_id')
                        ->where('earlier.status', 'final')
                        ->whereColumn('earlier.invoiced_at', '<', 'i.invoiced_at');
                })
                ->where('i.status', 'final')
                ->where('i.invoiced_at', '>=', $filter->from->format('Y-m-d H:i:s'))
                ->where('i.invoiced_at', '<', $filter->to->format('Y-m-d H:i:s'))
                ->whereNull('earlier.id')
                ->selectRaw('COALESCE('.ReportFilter::AGENT_EXPRESSION.', c.assigned_user_id) AS agent_id, COUNT(DISTINCT i.customer_id) AS new_customers')
                ->groupByRaw('COALESCE('.ReportFilter::AGENT_EXPRESSION.', c.assigned_user_id)'),
            $this->viewer,
        )->get()->keyBy('agent_id');

        $calls = ActivityReport::interactionsVisibleTo($this->viewer)
            ->where('type', 'phone')
            ->selectRaw('user_id, COUNT(*) AS call_count')->groupBy('user_id')
            ->pluck('call_count', 'user_id');

        $overdue = ActivityReport::applyStatus(ActivityReport::followUpsVisibleTo($this->viewer), 'overdue')
            ->selectRaw('assigned_user_id, COUNT(*) AS overdue_count')->groupBy('assigned_user_id')
            ->pluck('overdue_count', 'assigned_user_id');

        $targets = config('crm.suggested_targets', []);
        $targets = is_array($targets) ? $targets : [];

        return $agents->map(function (User $agent) use ($sales, $newCustomers, $calls, $overdue, $targets): array {
            $row = $sales->get($agent->id);
            $netSales = round((float) ($row?->net_sales ?? 0), 2);
            $configured = is_array($targets[$agent->id] ?? null) ? $targets[$agent->id] : [];

            return [
                'id' => $agent->id,
                'name' => $agent->name,
                'net_sales' => $netSales,
                'invoice_count' => (int) ($row?->invoice_count ?? 0),
                'customer_count' => (int) ($row?->customer_count ?? 0),
                'new_customers' => (int) ($newCustomers->get($agent->id)?->new_customers ?? 0),
                'call_count' => (int) ($calls[$agent->id] ?? 0),
                'overdue_count' => (int) ($overdue[$agent->id] ?? 0),
                'sales_target' => isset($configured['sales_amount']) ? (float) $configured['sales_amount'] : null,
                'target_attainment_percent' => isset($configured['sales_amount']) && (float) $configured['sales_amount'] > 0
                    ? round($netSales / (float) $configured['sales_amount'] * 100, 1)
                    : null,
            ];
        })->values()->all();
    }
}
