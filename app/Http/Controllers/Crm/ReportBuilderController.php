<?php

namespace App\Http\Controllers\Crm;

use App\Crm\ReportBuilder\FieldCatalog;
use App\Crm\ReportBuilder\ReportDefinition;
use App\Crm\ReportBuilder\ReportEngine;
use App\Crm\ReportBuilder\ReportExporter;
use App\Crm\ReportBuilder\Templates\TemplateRegistry;
use App\Crm\Reporting\ReportAccess;
use App\Http\Controllers\Controller;
use App\Models\CustomReport;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use JsonException;

class ReportBuilderController extends Controller
{
    private const PRIVATE_RESPONSE = ['Cache-Control' => 'private, no-store'];

    public function __construct(
        private ReportEngine $engine,
        private TemplateRegistry $templates,
        private FieldCatalog $catalog,
    ) {}

    public function index(Request $request)
    {
        $viewer = $this->viewer($request);
        $reports = CustomReport::query()
            ->where(function ($query) use ($viewer) {
                $query->where('user_id', $viewer->id)
                    ->orWhereHas('shares', fn ($shares) => $shares->where('user_id', $viewer->id)
                        ->whereIn('permission', ['view', 'edit']));
            })
            ->latest()
            ->get()
            ->filter(fn (CustomReport $report) => (int) $report->user_id === (int) $viewer->id
                || $this->canNormalize($report->data_source, $report->config ?? [], $viewer));

        return response()->view('crm.reports.index', compact('reports'), 200, self::PRIVATE_RESPONSE);
    }

    public function create(Request $request)
    {
        $viewer = $this->viewer($request);
        $templates = $this->availableTemplates($viewer);
        $dataSources = $this->catalog->sources($viewer);

        return response()->view('crm.reports.create', compact('templates', 'dataSources'), 200, self::PRIVATE_RESPONSE);
    }

    public function store(Request $request)
    {
        $viewer = $this->viewer($request);
        $report = CustomReport::create([
            ...$this->validatedDefinition($request, $viewer),
            'user_id' => $viewer->id,
        ]);

        return response()->json(['success' => true, 'report' => $report, 'message' => 'گزارش ذخیره شد.'], 200, self::PRIVATE_RESPONSE);
    }

    public function show(Request $request, CustomReport $report)
    {
        $viewer = $this->viewer($request);
        Gate::authorize('view', $report);

        $print = $request->boolean('print');
        $pagination = $print ? [] : $request->validate(['page' => ['sometimes', 'required', 'integer', 'between:1,1000000']]);
        $data = $this->engine->execute(
            $this->storedReport($report, $viewer),
            $viewer,
            $print ? 5000 : 100,
            $this->runtimeSort($request),
            $print ? null : (int) ($pagination['page'] ?? 1),
        );
        $canShare = ! $print && Gate::allows('share', $report);
        $shareRecipients = $canShare ? $this->eligibleRecipients($viewer)
            ->filter(fn (User $recipient) => $this->canNormalize($report->data_source, $report->config ?? [], $recipient))
            ->values() : collect();

        if ($canShare) {
            $report->load('shares.user:id,name');
        }

        return response()->view('crm.reports.show', compact('report', 'data', 'print', 'canShare', 'shareRecipients'), 200, self::PRIVATE_RESPONSE);
    }

    public function edit(Request $request, CustomReport $report)
    {
        $viewer = $this->viewer($request);
        Gate::authorize('update', $report);

        $definitionUnavailable = false;
        try {
            $report = $this->normalizedReport($report, $viewer);
        } catch (ValidationException|AuthorizationException) {
            if ((int) $report->user_id !== (int) $viewer->id) {
                abort(404);
            }

            $definitionUnavailable = true;
            $report = clone $report;
            $report->config = [];
        }

        $templates = $this->availableTemplates($viewer);
        $dataSources = $this->catalog->sources($viewer);

        return response()->view('crm.reports.edit', compact('report', 'templates', 'dataSources', 'definitionUnavailable'), 200, self::PRIVATE_RESPONSE);
    }

    public function update(Request $request, CustomReport $report)
    {
        $viewer = $this->viewer($request);
        Gate::authorize('update', $report);
        if ((int) $report->user_id !== (int) $viewer->id) {
            $this->storedReport($report, $viewer);
        }

        $report->update($this->validatedDefinition($request, $viewer));

        return response()->json(['success' => true, 'report' => $report, 'message' => 'گزارش به‌روزرسانی شد.'], 200, self::PRIVATE_RESPONSE);
    }

    public function destroy(Request $request, CustomReport $report)
    {
        $this->viewer($request);
        Gate::authorize('delete', $report);
        $report->delete();

        return response()->json(['success' => true, 'message' => 'گزارش حذف شد.']);
    }

    public function preview(Request $request)
    {
        $viewer = $this->viewer($request);
        $definition = $request->validate([
            'data_source' => ['required', 'string', 'max:64'],
            'config' => ['required', 'array'],
        ]);
        $report = $this->normalizedReport(new CustomReport($definition), $viewer);
        $data = $this->engine->execute($report, $viewer);

        return response()->json(['success' => true, 'data' => $data], 200, self::PRIVATE_RESPONSE);
    }

    public function templates(Request $request)
    {
        return response()->json(['templates' => $this->availableTemplates($this->viewer($request))], 200, self::PRIVATE_RESPONSE);
    }

    public function loadTemplate(Request $request, string $key)
    {
        $templates = $this->availableTemplates($this->viewer($request));
        abort_unless(isset($templates[$key]), 404);

        return response()->json(['success' => true, 'template' => $templates[$key]], 200, self::PRIVATE_RESPONSE);
    }

    public function drilldown(Request $request, CustomReport $report)
    {
        $viewer = $this->viewer($request);
        Gate::authorize('view', $report);
        $report = $this->storedReport($report, $viewer);

        $locator = $request->input('locator');
        if (is_string($locator) && strlen($locator) <= 8192) {
            try {
                $locator = json_decode($locator, true, 16, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $locator = null;
            }
        }

        if (! is_array($locator) || $locator === []) {
            throw ValidationException::withMessages(['locator' => 'شناسهٔ ردیف گزارش معتبر نیست.']);
        }

        return response()->json([
            'success' => true,
            'data' => $this->engine->drilldown($report, $viewer, $locator),
        ], 200, self::PRIVATE_RESPONSE);
    }

    public function export(Request $request, CustomReport $report, ReportExporter $exporter)
    {
        $viewer = $this->viewer($request);
        Gate::authorize('view', $report);
        $report = $this->storedReport($report, $viewer);

        $validated = $request->validate(['format' => ['sometimes', 'required', 'in:excel,xlsx,csv,pdf']]);
        $format = $validated['format'] ?? 'xlsx';
        $sort = $this->runtimeSort($request);
        if ($format === 'pdf') {
            $query = $sort === null ? [] : ['sort' => $sort['field'], 'direction' => $sort['direction']];

            return redirect()->route('crm.reports.show', ['report' => $report, 'print' => 1, 'pdf' => 1, ...$query]);
        }

        $data = $this->engine->execute($report, $viewer, 5000, $sort);

        return $exporter->download($report, $data, $format === 'excel' ? 'xlsx' : $format);
    }

    public function share(Request $request, CustomReport $report)
    {
        $viewer = $this->viewer($request);
        Gate::authorize('share', $report);
        $this->normalizedReport($report, $viewer);

        $validated = $request->validate([
            'users' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'users.*' => ['required', 'integer', 'distinct', 'min:1'],
            'permission' => ['required', 'in:view,edit'],
        ]);

        $recipients = $this->eligibleRecipients($viewer, $validated['users']);
        if ($recipients->count() !== count($validated['users'])
            || $recipients->contains(fn (User $recipient) => ! $this->canNormalize($report->data_source, $report->config ?? [], $recipient))) {
            throw ValidationException::withMessages(['users' => 'یک یا چند کاربر اجازهٔ مشاهدهٔ این گزارش را ندارند.']);
        }

        $report->shares()->upsert(
            $recipients->map(fn (User $recipient) => [
                'report_id' => $report->id,
                'user_id' => $recipient->id,
                'permission' => $validated['permission'],
            ])->all(),
            ['report_id', 'user_id'],
            ['permission'],
        );

        return $this->shareResponse($request, $report, 'گزارش به اشتراک گذاشته شد.');
    }

    public function revokeShare(Request $request, CustomReport $report, User $user)
    {
        $this->viewer($request);
        Gate::authorize('share', $report);
        $report->shares()->where('user_id', $user->id)->delete();

        return $this->shareResponse($request, $report, 'دسترسی به گزارش لغو شد.');
    }

    public function createPublicLink()
    {
        abort(404);
    }

    public function viewPublic()
    {
        abort(404);
    }

    public function getFields(Request $request, string $dataSource)
    {
        return response()->json(['fields' => $this->catalog->fields($dataSource, $this->viewer($request))], 200, self::PRIVATE_RESPONSE);
    }

    private function viewer(Request $request): User
    {
        Gate::authorize('viewAny', CustomReport::class);

        return $request->user();
    }

    private function shareResponse(Request $request, CustomReport $report, string $message)
    {
        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $message])
            : redirect()->route('crm.reports.show', $report)->with('status', $message);
    }

    private function validatedDefinition(Request $request, User $viewer): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'data_source' => ['required', 'string', 'max:64'],
            'config' => ['required', 'array'],
        ]);
        $validated['config'] = ReportDefinition::normalize($validated['data_source'], $validated['config'], $viewer);

        return $validated;
    }

    private function normalizedReport(CustomReport $report, User $viewer): CustomReport
    {
        $normalized = clone $report;
        $normalized->config = ReportDefinition::normalize($report->data_source, $report->config ?? [], $viewer);

        return $normalized;
    }

    private function storedReport(CustomReport $report, User $viewer): CustomReport
    {
        try {
            return $this->normalizedReport($report, $viewer);
        } catch (ValidationException|AuthorizationException $exception) {
            if ((int) $report->user_id !== (int) $viewer->id) {
                abort(404);
            }

            throw $exception;
        }
    }

    private function runtimeSort(Request $request): ?array
    {
        $validated = $request->validate([
            'sort' => ['sometimes', 'required', 'string', 'max:128'],
            'direction' => ['sometimes', 'required_with:sort', 'in:asc,desc'],
        ]);

        return isset($validated['sort'])
            ? ['field' => $validated['sort'], 'direction' => $validated['direction'] ?? 'asc']
            : null;
    }

    private function canNormalize(string $source, array $config, User $viewer): bool
    {
        try {
            ReportDefinition::normalize($source, $config, $viewer);

            return true;
        } catch (ValidationException|AuthorizationException) {
            return false;
        }
    }

    private function availableTemplates(User $viewer): array
    {
        $available = [];
        foreach ($this->templates->all() as $key => $template) {
            try {
                $template['config'] = ReportDefinition::normalize($template['data_source'], $template['config'], $viewer);
                $available[$key] = $template;
            } catch (ValidationException|AuthorizationException) {
                continue;
            }
        }

        return $available;
    }

    private function eligibleRecipients(User $owner, ?array $ids = null): Collection
    {
        $query = User::query()->whereKeyNot($owner->id)->whereNull('disabled_at')
            ->with('roles.permissions')->orderBy('name')->orderBy('id');
        if ($ids !== null) {
            $query->whereKey($ids);
        }

        return $query->get(['id', 'name'])->filter(fn (User $user) => ReportAccess::canView($user));
    }
}
