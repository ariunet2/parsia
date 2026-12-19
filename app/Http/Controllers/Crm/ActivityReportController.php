<?php

namespace App\Http\Controllers\Crm;

use App\Crm\Activity\ActivityReport;
use App\Crm\Reporting\BiDashboard;
use App\Crm\Reporting\DashboardData;
use App\Crm\Reporting\ReportFilter;
use App\Models\CustomerFollowUp;
use App\Models\SavedReport;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ActivityReportController
{
    public function dashboard(Request $request): View
    {
        abort_unless($request->user()->hasPermission('crm.access'), 403);

        $user = $request->user();
        $canViewActivity = Gate::allows('viewAny', [CustomerFollowUp::class]);
        $canViewReports = $user->hasPermission('crm.reports.view');
        $isManager = $user->hasPermission('crm.activity.assign');
        $dashboard = new DashboardData($user);

        $metrics = [];
        $followUpPreviews = ['today' => collect(), 'overdue' => collect()];
        $recentInteractions = collect();
        $biSummary = null;
        $topCustomers = [];
        $openAlerts = collect();

        if ($canViewActivity) {
            $now = Carbon::now('UTC');
            $followUps = ActivityReport::followUpsVisibleTo($user);

            $metrics = [
                'completedCalls' => ActivityReport::interactionsVisibleTo($user)
                    ->where('type', 'phone')->count(),
                'totalInteractions' => ActivityReport::interactionsVisibleTo($user)->count(),
                'plannedCalls' => ActivityReport::applyStatus(clone $followUps, 'scheduled', $now)
                    ->where('kind', 'phone')->count(),
                'plannedActions' => ActivityReport::applyStatus(clone $followUps, 'scheduled', $now)
                    ->where('kind', 'action')->count(),
                'completedActions' => ActivityReport::applyStatus(clone $followUps, 'completed', $now)
                    ->where('kind', 'action')->count(),
                'today' => ActivityReport::applyStatus(clone $followUps, 'today', $now)->count(),
                'overdue' => ActivityReport::applyStatus(clone $followUps, 'overdue', $now)->count(),
            ];

            $followUpPreviews = $dashboard->followUpPreviews();
            $recentInteractions = $dashboard->recentInteractions();
        }

        if ($canViewReports) {
            $filter = ReportFilter::fromArray($request->all());
            $biSummary = (new BiDashboard($user))->build($filter);
            $topCustomers = $dashboard->topCustomers($filter);
            $openAlerts = $dashboard->openAlerts();
        }

        return view('crm.dashboard', compact(
            'canViewActivity', 'canViewReports', 'isManager', 'metrics', 'followUpPreviews',
            'biSummary', 'recentInteractions', 'topCustomers', 'openAlerts',
        ));
    }

    public function performance(Request $request): View
    {
        Gate::authorize('viewAny', [CustomerFollowUp::class]);
        $user = $request->user();
        $isManager = $user->hasPermission('crm.activity.assign');

        $savedReport = null;
        if ($request->filled('saved_report')) {
            $savedReport = SavedReport::query()
                ->where('user_id', $user->id)
                ->whereKey($request->integer('saved_report'))
                ->firstOrFail();
            abort_unless($savedReport->report_type === 'performance', 404);
            $filters = $savedReport->filters;
            abort_unless(is_array($filters) && array_diff(array_keys($filters), ['user_id']) === [], 404);
        } else {
            $validated = $request->validate([
                'filters' => ['sometimes', 'array:user_id'],
                'filters.user_id' => ['nullable', 'integer'],
            ]);
            $filters = $validated['filters'] ?? [];
        }

        $selectedUserId = $filters['user_id'] ?? null;

        $filterExpertsQuery = ActivityReport::eligibleSalesUsersQuery()->orderBy('name')->orderBy('id');
        if (! $isManager) {
            $filterExpertsQuery->whereKey($user->id);
        }
        $filterExperts = $filterExpertsQuery->get(['id', 'name']);

        $expertsQuery = ActivityReport::eligibleSalesUsersQuery()->orderBy('name')->orderBy('id');
        if (! $isManager) {
            $expertsQuery->whereKey($user->id);
        }
        if ($selectedUserId !== null) {
            $expertsQuery->whereKey($selectedUserId);
        }
        $experts = $expertsQuery->get(['id', 'name']);
        if ($selectedUserId !== null && $experts->isEmpty()) {
            abort(404);
        }
        $visibleInteractions = ActivityReport::interactionsVisibleTo($user);
        if ($selectedUserId !== null) {
            $visibleInteractions->where('user_id', $selectedUserId);
        }
        $callCounts = (clone $visibleInteractions)->where('type', 'phone')
            ->selectRaw('user_id, COUNT(*) as aggregate_count')->groupBy('user_id')
            ->pluck('aggregate_count', 'user_id');

        $visibleFollowUps = ActivityReport::followUpsVisibleTo($user);
        if ($selectedUserId !== null) {
            $visibleFollowUps->where('assigned_user_id', $selectedUserId);
        }
        $overdueCounts = ActivityReport::applyStatus($visibleFollowUps, 'overdue')
            ->selectRaw('assigned_user_id, COUNT(*) as aggregate_count')->groupBy('assigned_user_id')
            ->pluck('aggregate_count', 'assigned_user_id');

        $configuredTargets = config('crm.suggested_targets', []);
        $suggestedTargets = [];
        $experts = $experts->map(function (User $expert) use ($callCounts, $overdueCounts, $configuredTargets, &$suggestedTargets): object {
            $targets = is_array($configuredTargets) ? ($configuredTargets[$expert->id] ?? []) : [];
            $targets = is_array($targets) ? array_intersect_key($targets, ['call_count' => true, 'overdue_count' => true]) : [];
            if ($targets !== []) {
                $suggestedTargets[$expert->id] = $targets;
            }

            return (object) [
                'id' => $expert->id,
                'name' => $expert->name,
                'call_count' => (int) ($callCounts[$expert->id] ?? 0),
                'overdue_count' => (int) ($overdueCounts[$expert->id] ?? 0),
            ];
        });

        $sorting = $request->validate([
            'sort' => ['sometimes', 'nullable', 'in:name,call_count,overdue_count'],
            'dir' => ['sometimes', 'nullable', 'in:asc,desc'],
        ]);
        $sort = $sorting['sort'] ?? 'call_count';
        $dir = $sorting['dir'] ?? ($sort === 'name' ? 'asc' : 'desc');
        $experts = $experts->sortBy(
            fn (object $expert) => $sort === 'name' ? $expert->name : $expert->{$sort},
            SORT_NATURAL | SORT_FLAG_CASE,
            $dir === 'desc'
        )->values();
        $totals = (object) [
            'experts' => $experts->count(),
            'call_count' => $experts->sum('call_count'),
            'overdue_count' => $experts->sum('overdue_count'),
        ];

        $savedReports = SavedReport::query()->where('user_id', $user->id)->latest('updated_at')->get();
        $sharedReports = SavedReport::query()->whereNotNull('snapshot')
            ->whereHas('sharedWith', fn ($q) => $q->whereKey($user->id))
            ->with('user:id,name')->latest('snapshot_at')->get();
        return view('crm.performance', compact('sharedReports', 'experts', 'suggestedTargets', 'isManager', 'savedReports', 'filters', 'savedReport', 'filterExperts', 'sort', 'dir', 'totals'));
    }
}
