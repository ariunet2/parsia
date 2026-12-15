<?php

namespace App\Http\Controllers\Crm;

use App\Crm\Activity\ActivityReport;
use App\Models\CustomerFollowUp;
use App\Models\SavedReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Gate;

class SavedReportController
{
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', [CustomerFollowUp::class]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'report_type' => ['required', Rule::in(['performance'])],
            'filters' => ['sometimes', 'array:user_id'],
            'filters.user_id' => ['nullable', 'integer'],
        ]);

        $filters = $validated['filters'] ?? [];
        $userId = $filters['user_id'] ?? null;
        if ($userId !== null) {
            abort_unless($this->availableUsers($request)->whereKey($userId)->exists(), 404);
        }

        SavedReport::query()->create([
            'user_id' => $request->user()->id,
            'name' => $validated['name'],
            'report_type' => $validated['report_type'],
            'filters' => $filters,
        ]);

        return redirect()->route('crm.bi.index')->with('status', 'گزارش ذخیره شد.');
    }

    public function open(Request $request, SavedReport $savedReport): RedirectResponse
    {
        Gate::authorize('viewAny', [CustomerFollowUp::class]);
        abort_unless((int) $savedReport->user_id === (int) $request->user()->id, 404);
        abort_unless($savedReport->report_type === 'performance', 404);
        abort_unless($this->validStoredFilters($request, $savedReport), 404);

        return redirect()->route('crm.bi.index', ['saved_report' => $savedReport->id]);
    }

    public function destroy(Request $request, SavedReport $savedReport): RedirectResponse
    {
        Gate::authorize('viewAny', [CustomerFollowUp::class]);
        abort_unless((int) $savedReport->user_id === (int) $request->user()->id, 404);
        $savedReport->delete();

        return redirect()->route('crm.bi.index')->with('status', 'گزارش حذف شد.');
    }

    private function validStoredFilters(Request $request, SavedReport $savedReport): bool
    {
        $filters = $savedReport->filters;
        if (! is_array($filters) || array_diff(array_keys($filters), ['user_id']) !== []) {
            return false;
        }

        $userId = $filters['user_id'] ?? null;

        return $userId === null || (is_numeric($userId)
            && $this->availableUsers($request)->whereKey((int) $userId)->exists());
    }

    private function availableUsers(Request $request)
    {
        $users = ActivityReport::eligibleSalesUsersQuery();
        if (! $request->user()->hasPermission('crm.activity.assign')) {
            $users->whereKey($request->user()->id);
        }

        return $users;
    }
}
