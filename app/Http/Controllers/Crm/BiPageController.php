<?php

namespace App\Http\Controllers\Crm;

use App\Crm\Activity\ActivityTime;
use App\Crm\Campaigns\InactiveCampaigns;
use App\Crm\Reporting\AgentPerformance;
use App\Crm\Reporting\BiDashboard;
use App\Crm\Reporting\CustomerReport;
use App\Crm\Reporting\PurchaseReport;
use App\Crm\Reporting\ReportAccess;
use App\Crm\Reporting\ReportFilter;
use App\Crm\Reporting\RfmReport;
use App\Crm\Reporting\SeasonalAnalysis;
use App\Crm\Reporting\SalesReport;
use App\Models\CustomerCampaign;
use App\Models\SalesAlert;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Web pages for the phase 4 BI suite. Data comes from the same reporting
 * services that power the JSON APIs, so numbers stay consistent everywhere.
 */
class BiPageController
{
    public function overview(Request $request): View
    {
        $user = $this->authorized($request);
        $filter = ReportFilter::fromArray($request->all());

        return view('crm.bi.overview', [
            'dashboard' => (new BiDashboard($user))->build($filter),
        ]);
    }

    public function sales(Request $request): View
    {
        $user = $this->authorized($request);
        $filter = ReportFilter::fromArray($request->all());
        $report = new SalesReport($user);

        return view('crm.bi.sales', [
            'summary' => $report->summary($filter),
            'series' => $report->series($filter, 'month'),
            'products' => $report->breakdown($filter, 'product', 10, false),
            'agents' => $report->breakdown($filter, 'agent', 10, false),
            'regions' => $report->breakdown($filter, 'region', 10, false),
        ]);
    }

    public function purchase(Request $request): View
    {
        $user = $this->authorized($request);
        abort_unless(ReportAccess::canViewPurchases($user), 403);
        $filter = ReportFilter::fromArray($request->all());
        $report = new PurchaseReport($user);

        return view('crm.bi.purchase', [
            'summary' => $report->summary($filter),
            'trend' => $report->priceTrend($filter, 'month'),
            'versus' => $report->versusSales($filter, 15),
            'profit' => ReportAccess::canViewProfit($user)
                ? $report->profitability($filter, 'product', 15, false)
                : null,
        ]);
    }

    public function customers(Request $request): View
    {
        $user = $this->authorized($request);
        $filter = ReportFilter::fromArray($request->all());
        $report = new CustomerReport($user);

        return view('crm.bi.customers', [
            'top' => $report->top($filter, 'net_sales', 20),
            'increasing' => $report->movement($filter, 'increasing', 10),
            'decreasing' => $report->movement($filter, 'decreasing', 10),
            'noPurchase' => $report->noPurchase($filter, 10),
            'pareto' => $report->pareto($filter, 20),
        ]);
    }

    public function rfm(Request $request): View
    {
        $user = $this->authorized($request);
        $filter = ReportFilter::fromArray($request->all());

        return view('crm.bi.rfm', [
            'segments' => RfmReport::SEGMENTS,
            'counts' => (new RfmReport($user))->segmentCounts($filter),
            'rows' => (new RfmReport($user))->segments($filter, 20),
            'seasonalRows' => (new SeasonalAnalysis($user))->rows($filter, 10),
            'occasions' => (new SeasonalAnalysis($user))->occasions(),
        ]);
    }

    public function alerts(Request $request): View
    {
        $user = $this->authorized($request);

        $filters = $request->validate([
            'status' => ['sometimes', 'nullable', 'in:open,dismissed,converted,all'],
            'severity' => ['sometimes', 'nullable', 'in:critical,important,info'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'per_page' => ['sometimes', 'nullable', 'in:10,25,50,100'],
        ]);
        $status = $filters['status'] ?? 'open';
        $severity = $filters['severity'] ?? null;
        $search = trim((string) ($filters['q'] ?? ''));
        $perPage = (int) ($filters['per_page'] ?? 25);

        $base = SalesAlert::query()->whereHas('customer', fn ($customers) => $customers->visibleTo($user));
        if ($status !== 'all') {
            $base->where('status', $status);
        }
        if ($search !== '') {
            $like = '%'.addcslashes($search, '\\%_').'%';
            $base->where(fn ($w) => $w->where('title', 'like', $like)
                ->orWhereHas('customer', fn ($c) => $c->where('display_name', 'like', $like)));
        }

        // Severity totals ignore the severity filter so the stat cards stay clickable.
        $counts = (clone $base)->reorder()->selectRaw('severity, COUNT(*) as total')->groupBy('severity')->pluck('total', 'severity');

        $query = (clone $base)->with(['customer:id,display_name', 'assignedUser:id,name'])
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'important' THEN 2 ELSE 3 END")
            ->orderByDesc('generated_at')
            ->orderByDesc('id');
        if ($severity !== null) {
            $query->where('severity', $severity);
        }

        return view('crm.bi.alerts', [
            'alerts' => $query->paginate($perPage)->withQueryString(),
            'counts' => $counts,
            'status' => $status,
            'severity' => $severity,
            'search' => $search,
            'perPage' => $perPage,
            'canAssign' => $user->hasPermission('crm.activity.assign'),
        ]);
    }

    public function campaigns(Request $request): View
    {
        $user = $this->authorized($request);

        $filters = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'when' => ['sometimes', 'nullable', 'in:all,upcoming,past'],
            'per_page' => ['sometimes', 'nullable', 'in:10,25,50'],
        ]);
        $search = trim((string) ($filters['q'] ?? ''));
        $when = $filters['when'] ?? 'all';
        $perPage = (int) ($filters['per_page'] ?? 10);
        $today = now()->toDateString();

        $base = CustomerCampaign::query();
        if ($search !== '') {
            $base->where('title', 'like', '%'.addcslashes($search, '\\%_').'%');
        }
        $stats = [
            'total' => (clone $base)->count(),
            'upcoming' => (clone $base)->whereDate('due_on', '>=', $today)->count(),
            'targets' => (int) \App\Models\CustomerCampaignTarget::query()
                ->whereIn('customer_campaign_id', (clone $base)->select('id'))->count(),
        ];
        if ($when === 'upcoming') {
            $base->whereDate('due_on', '>=', $today);
        } elseif ($when === 'past') {
            $base->whereDate('due_on', '<', $today);
        }

        $canAssign = $user->hasPermission('crm.activity.assign');

        return view('crm.bi.campaigns', [
            'campaigns' => $base->withCount('targets')->with('creator:id,name')
                ->orderByDesc('due_on')->orderByDesc('id')->paginate($perPage)->withQueryString(),
            'stats' => $stats,
            'search' => $search,
            'when' => $when,
            'perPage' => $perPage,
            'today' => $today,
            'canAssign' => $canAssign,
            'agents' => $canAssign ? \App\Crm\Activity\ActivityReport::eligibleSalesUsersQuery()->orderBy('name')->get(['id', 'name']) : collect(),
            'provinces' => $canAssign
                ? \App\Models\Customer::query()->visibleTo($user)->whereNotNull('province')->where('province', '!=', '')
                    ->distinct()->orderBy('province')->pluck('province')
                : collect(),
        ]);
    }

    public function campaignAudience(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $this->authorized($request);
        abort_unless($user->hasPermission('crm.activity.assign'), 403);

        $criteria = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'province' => ['sometimes', 'nullable', 'string', 'max:255'],
            'assigned_user_id' => ['sometimes', 'nullable', 'integer'],
            'purchase' => ['sometimes', 'nullable', 'in:any,has,never'],
            'inactive_days' => ['sometimes', 'nullable', 'integer', 'between:1,3650'],
            'min_sales' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'max_sales' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'min_invoices' => ['sometimes', 'nullable', 'integer', 'between:1,100000'],
            'exclude_campaign_days' => ['sometimes', 'nullable', 'integer', 'between:1,365'],
            'no_open_followup' => ['sometimes', 'nullable', 'boolean'],
        ]);

        return response()->json((new \App\Crm\Campaigns\AudienceBuilder)->find($user, $criteria));
    }

    public function campaignShow(Request $request, CustomerCampaign $campaign): View
    {
        $this->authorized($request);

        return view('crm.bi.campaign-show', [
            'report' => (new InactiveCampaigns)->report($campaign),
        ]);
    }

    private function authorized(Request $request): User
    {
        $user = $request->user();
        abort_unless($user !== null && ReportAccess::canView($user), 403);

        return $user;
    }
}
