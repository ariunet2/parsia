<?php

namespace App\Http\Controllers\Crm;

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
