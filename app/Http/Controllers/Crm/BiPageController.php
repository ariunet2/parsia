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

        return view('crm.bi.campaigns', [
            'campaigns' => CustomerCampaign::query()->withCount('targets')
                ->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get(),
            'canAssign' => $user->hasPermission('crm.activity.assign'),
        ]);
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
