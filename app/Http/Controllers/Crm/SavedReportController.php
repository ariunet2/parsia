<?php

namespace App\Http\Controllers\Crm;

use App\Crm\Activity\ActivityReport;
use App\Crm\Activity\PerformanceSnapshot;
use App\Models\CustomerFollowUp;
use App\Models\SavedReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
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
            'snapshot' => PerformanceSnapshot::build($request->user(), $userId !== null ? (int) $userId : null),
            'snapshot_at' => now(),
        ]);

        return redirect()->route('crm.bi.index')->with('status', 'گزارش ذخیره شد.');
    }

    public function open(Request $request, SavedReport $savedReport): RedirectResponse
    {
        Gate::authorize('viewAny', [CustomerFollowUp::class]);
        abort_unless((int) $savedReport->user_id === (int) $request->user()->id, 404);
        abort_unless($savedReport->report_type === 'performance', 404);
        abort_unless($this->validStoredFilters($request, $savedReport), 404);

        if ($savedReport->snapshot !== null) {
            return redirect()->route('crm.saved-reports.show', $savedReport);
        }

        return redirect()->route('crm.bi.index', ['saved_report' => $savedReport->id]);
    }

    public function show(Request $request, SavedReport $savedReport): View
    {
        Gate::authorize('viewAny', [CustomerFollowUp::class]);
        abort_unless($this->canView($request, $savedReport) && $savedReport->snapshot !== null, 404);

        return $this->render($request, $savedReport, false);
    }

    public function showShared(Request $request, string $token): View
    {
        Gate::authorize('viewAny', [CustomerFollowUp::class]);
        $savedReport = SavedReport::query()->where('share_token', $token)->whereNotNull('snapshot')->firstOrFail();

        return $this->render($request, $savedReport, true);
    }

    public function export(Request $request, SavedReport $savedReport): StreamedResponse
    {
        Gate::authorize('viewAny', [CustomerFollowUp::class]);
        abort_unless($this->canView($request, $savedReport) && $savedReport->snapshot !== null, 404);
        $rows = $savedReport->snapshot['experts'] ?? [];

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['کارشناس', 'تماس ثبت‌شده', 'هدف تماس', 'پیگیری معوق', 'هدف معوق']);
            foreach ($rows as $row) {
                fputcsv($out, [$this->csvSafe($row['name']), $row['call_count'], $row['call_target'], $row['overdue_count'], $row['overdue_target']]);
            }
            fclose($out);
        }, 'performance-report-'.$savedReport->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function share(Request $request, SavedReport $savedReport): RedirectResponse
    {
        Gate::authorize('viewAny', [CustomerFollowUp::class]);
        abort_unless((int) $savedReport->user_id === (int) $request->user()->id && $savedReport->snapshot !== null, 404);
        $validated = $request->validate([
            'user_ids' => ['sometimes', 'array', 'max:100'],
            'user_ids.*' => ['integer'],
        ]);

        $ids = $this->recipients($request)->whereIn('id', $validated['user_ids'] ?? [])->pluck('id')->all();
        $savedReport->sharedWith()->sync($ids);

        return redirect()->route('crm.saved-reports.show', $savedReport)->with('status', 'اشتراک‌گذاری به‌روزرسانی شد.');
    }

    public function createLink(Request $request, SavedReport $savedReport): RedirectResponse
    {
        Gate::authorize('viewAny', [CustomerFollowUp::class]);
        abort_unless((int) $savedReport->user_id === (int) $request->user()->id && $savedReport->snapshot !== null, 404);
        $savedReport->update(['share_token' => Str::random(48)]);

        return redirect()->route('crm.saved-reports.show', $savedReport)->with('status', 'پیوند اشتراک ساخته شد.');
    }

    public function revokeLink(Request $request, SavedReport $savedReport): RedirectResponse
    {
        Gate::authorize('viewAny', [CustomerFollowUp::class]);
        abort_unless((int) $savedReport->user_id === (int) $request->user()->id, 404);
        $savedReport->update(['share_token' => null]);

        return redirect()->route('crm.saved-reports.show', $savedReport)->with('status', 'پیوند اشتراک لغو شد.');
    }

    private function render(Request $request, SavedReport $savedReport, bool $viaLink): View
    {
        $isOwner = (int) $savedReport->user_id === (int) $request->user()->id;
        $savedReport->loadMissing('user:id,name');

        return view('crm.saved-report', [
            'report' => $savedReport,
            'snapshot' => $savedReport->snapshot,
            'isOwner' => $isOwner,
            'viaLink' => $viaLink,
            'recipients' => $isOwner ? $this->recipients($request)->orderBy('name')->get(['id', 'name']) : collect(),
            'sharedIds' => $isOwner ? $savedReport->sharedWith()->pluck('users.id')->all() : [],
        ]);
    }

    private function canView(Request $request, SavedReport $savedReport): bool
    {
        return (int) $savedReport->user_id === (int) $request->user()->id
            || $savedReport->sharedWith()->whereKey($request->user()->id)->exists();
    }

    private function recipients(Request $request)
    {
        return ActivityReport::eligibleSalesUsersQuery()->whereKeyNot($request->user()->id);
    }

    private function csvSafe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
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
