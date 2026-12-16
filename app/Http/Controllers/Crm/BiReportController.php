<?php

namespace App\Http\Controllers\Crm;

use App\Crm\Reporting\AgentPerformance;
use App\Crm\Reporting\BiDashboard;
use App\Crm\Reporting\CustomerReport;
use App\Crm\Reporting\PurchaseReport;
use App\Crm\Reporting\RfmReport;
use App\Crm\Reporting\SeasonalAnalysis;
use App\Crm\Reporting\ReportAccess;
use App\Crm\Reporting\ReportFilter;
use App\Crm\Reporting\SalesReport;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API گزارش‌های BI (بدون رابط کاربری). همهٔ پاسخ‌ها JSON هستند و
 * دسترسی و محدودهٔ دید هر کاربر با ReportAccess اعمال می‌شود.
 */
class BiReportController
{
    public function sales(Request $request): JsonResponse
    {
        $user = $this->authorized();
        $data = $this->validated($request, [
            'view' => ['nullable', 'string', Rule::in(['summary', 'series', 'breakdown'])],
            'granularity' => ['nullable', 'string', Rule::in(SalesReport::GRANULARITIES)],
            'dimension' => ['nullable', 'string', Rule::in(SalesReport::DIMENSIONS)],
            'limit' => ['nullable', 'integer', 'between:1,500'],
            'compare' => ['nullable', 'boolean'],
        ]);
        $filter = ReportFilter::fromArray($request->all());
        $report = new SalesReport($user);
        $view = $data['view'] ?? 'summary';

        return match ($view) {
            'series' => response()->json([
                'view' => 'series',
                'granularity' => $data['granularity'] ?? 'day',
                'range' => $this->range($filter),
                'rows' => $report->series($filter, $data['granularity'] ?? 'day'),
            ]),
            'breakdown' => response()->json([
                'view' => 'breakdown',
                'dimension' => $data['dimension'] ?? 'customer',
                'range' => $this->range($filter),
                'rows' => $report->breakdown(
                    $filter,
                    $data['dimension'] ?? 'customer',
                    (int) ($data['limit'] ?? 100),
                    (bool) ($data['compare'] ?? false),
                ),
            ]),
            default => response()->json(['view' => 'summary', 'range' => $this->range($filter)] + $report->summary($filter)),
        };
    }

    public function purchase(Request $request): JsonResponse
    {
        $user = $this->authorized();
        abort_unless(ReportAccess::canViewPurchases($user), 403);
        $data = $this->validated($request, [
            'view' => ['nullable', 'string', Rule::in(['summary', 'breakdown', 'price-trend', 'product-price-trends', 'versus-sales', 'profitability'])],
            'granularity' => ['nullable', 'string', Rule::in(PurchaseReport::GRANULARITIES)],
            'dimension' => ['nullable', 'string', Rule::in([...PurchaseReport::DIMENSIONS, 'customer'])],
            'limit' => ['nullable', 'integer', 'between:1,500'],
            'compare' => ['nullable', 'boolean'],
        ]);
        $filter = ReportFilter::fromArray($request->all());
        $report = new PurchaseReport($user);
        $view = $data['view'] ?? 'summary';
        $dimension = $data['dimension'] ?? 'product';

        abort_if($view === 'breakdown' && ! in_array($dimension, PurchaseReport::DIMENSIONS, true), 422);
        abort_if($view === 'profitability' && ! in_array($dimension, ['product', 'customer', 'product_group'], true), 422);
        abort_if($view === 'profitability' && ! ReportAccess::canViewProfit($user), 403);

        return match ($view) {
            'breakdown' => response()->json([
                'view' => 'breakdown',
                'dimension' => $dimension,
                'range' => $this->range($filter),
                'rows' => $report->breakdown(
                    $filter,
                    $dimension,
                    (int) ($data['limit'] ?? 100),
                    (bool) ($data['compare'] ?? false),
                ),
            ]),
            'price-trend' => response()->json([
                'view' => 'price-trend',
                'granularity' => $data['granularity'] ?? 'month',
                'range' => $this->range($filter),
                'rows' => $report->priceTrend($filter, $data['granularity'] ?? 'month'),
            ]),
            'product-price-trends' => response()->json([
                'view' => 'product-price-trends',
                'range' => $this->range($filter),
                'rows' => $report->productPriceTrends($filter, (int) ($data['limit'] ?? 20)),
            ]),
            'versus-sales' => response()->json([
                'view' => 'versus-sales',
                'range' => $this->range($filter),
                'rows' => $report->versusSales($filter, (int) ($data['limit'] ?? 20)),
            ]),
            'profitability' => response()->json([
                'view' => 'profitability',
                'dimension' => $dimension,
                'range' => $this->range($filter),
                'rows' => $report->profitability($filter, $dimension, (int) ($data['limit'] ?? 100), (bool) ($data['compare'] ?? false)),
            ]),
            default => response()->json(['view' => 'summary', 'range' => $this->range($filter)] + $report->summary($filter)),
        };
    }

    public function customers(Request $request): JsonResponse
    {
        $user = $this->authorized();
        $data = $this->validated($request, [
            'view' => ['nullable', 'string', Rule::in(['rows', 'top', 'no-purchase', 'movement', 'pareto'])],
            'metric' => ['nullable', 'string', Rule::in(CustomerReport::METRICS)],
            'direction' => ['nullable', 'string', Rule::in(['increasing', 'decreasing'])],
            'limit' => ['nullable', 'integer', 'between:1,500'],
        ]);
        $filter = ReportFilter::fromArray($request->all());
        $report = new CustomerReport($user);
        $limit = (int) ($data['limit'] ?? 100);

        $view = $data['view'] ?? 'rows';
        $rows = match ($view) {
            'top' => $report->top($filter, $data['metric'] ?? 'net_sales', $limit),
            'no-purchase' => $report->noPurchase($filter, $limit),
            'movement' => $report->movement($filter, $data['direction'] ?? 'increasing', $limit),
            'pareto' => $report->pareto($filter, $limit),
            default => $report->rows($filter, $data['metric'] ?? 'net_sales', $limit),
        };

        return response()->json([
            'view' => $view,
            'metric' => $data['metric'] ?? 'net_sales',
            'range' => $this->range($filter),
            'rows' => $rows,
        ]);
    }

    public function rfm(Request $request): JsonResponse
    {
        $user = $this->authorized();
        $data = $this->validated($request, [
            'view' => ['nullable', 'string', Rule::in(['segments', 'counts', 'seasonal', 'occasions'])],
            'limit' => ['nullable', 'integer', 'between:1,500'],
        ]);
        $filter = ReportFilter::fromArray($request->all());
        $limit = (int) ($data['limit'] ?? 100);
        $view = $data['view'] ?? 'segments';
        $seasonal = new SeasonalAnalysis($user);

        $payload = match ($view) {
            'counts' => ['counts' => (new RfmReport($user))->segmentCounts($filter)],
            'seasonal' => ['rows' => $seasonal->rows($filter, $limit)],
            'occasions' => ['occasions' => $seasonal->occasions()],
            default => ['segments' => RfmReport::SEGMENTS, 'rows' => (new RfmReport($user))->segments($filter, $limit)],
        };

        return response()->json(['view' => $view, 'range' => $this->range($filter)] + $payload);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $user = $this->authorized();
        $filter = ReportFilter::fromArray($request->all());

        return response()->json((new BiDashboard($user))->build($filter));
    }

    public function agents(Request $request): JsonResponse
    {
        $user = $this->authorized();
        $data = $this->validated($request, [
            'agent_ids' => ['nullable', 'array'],
            'agent_ids.*' => ['integer'],
        ]);
        $filter = ReportFilter::fromArray($request->all());

        return response()->json([
            'range' => $this->range($filter),
            'agents' => (new AgentPerformance($user))->rows($filter, $data['agent_ids'] ?? []),
        ]);
    }

    protected function authorized(): User
    {
        $user = request()->user();
        abort_unless($user !== null && ReportAccess::canView($user), 403);

        return $user;
    }

    /** @param array<string, mixed> $rules @return array<string, mixed> */
    protected function validated(Request $request, array $rules): array
    {
        return $request->validate($rules);
    }

    /** @return array{from: string, to: string} */
    protected function range(ReportFilter $filter): array
    {
        return ['from' => $filter->from->toIso8601String(), 'to' => $filter->to->toIso8601String()];
    }
}
