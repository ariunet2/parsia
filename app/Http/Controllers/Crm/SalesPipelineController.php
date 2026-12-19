<?php

namespace App\Http\Controllers\Crm;

use App\Crm\Activity\ActivityTime;
use App\Models\Customer;
use App\Models\SalesOpportunity;
use App\Models\SalesPipeline;
use App\Models\SalesStage;
use App\Models\SalesStageVisit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SalesPipelineController
{
    public function index(Request $request): View
    {
        $this->authorizeWork($request->user());
        $pipelines = SalesPipeline::query()->withCount('stages')->orderBy('id')->get();
        if ($pipelines->isEmpty()) {
            abort_unless($request->user()->hasPermission('crm.pipeline.manage'), 404);

            return view('crm.sales.board', [
                'showAll' => false,
                'boards' => collect(),
                'pipelines' => $pipelines,
                'pipeline' => null,
                'stages' => collect(),
                'customers' => Customer::query()->visibleTo($request->user())->orderBy('display_name')->get(['id', 'display_name']),
                'metrics' => [
                    'open_count' => 0,
                    'open_value' => 0,
                    'weighted_forecast' => 0,
                    'won_value' => 0,
                    'overdue_count' => 0,
                ],
                'stage_metrics' => [],
                'assignees' => $request->user()->hasPermission('crm.activity.assign')
                    ? $this->eligibleSalesUsers()->get(['id', 'name'])
                    : collect(),
                'filters' => ['assigned_user_id' => null, 'status' => 'open'],
                'canManage' => true,
            ]);
        }

        $pipelineId = $request->query('pipeline_id');
        $showAll = $pipelineId === 'all';
        if (! $showAll && $pipelineId !== null && (! is_string($pipelineId) || ! ctype_digit($pipelineId))) {
            throw ValidationException::withMessages(['pipeline_id' => 'لطفاً قیف فروش معتبری انتخاب کنید.']);
        }
        $pipeline = ($pipelineId === null || $showAll)
            ? $pipelines->first()
            : $pipelines->firstWhere('id', (int) $pipelineId);
        abort_if($pipeline === null, 404);

        $filters = $this->boardFilters($request);
        $visibleCustomerIds = Customer::query()->visibleTo($request->user())->select('id');
        $base = SalesOpportunity::query()
            ->when(! $showAll, fn (Builder $query) => $query->whereHas('stage', fn (Builder $stages) => $stages->where('sales_pipeline_id', $pipeline->id)))
            ->whereIn('customer_id', $visibleCustomerIds);
        if ($filters['assigned_user_id'] !== null) {
            $base->where('assigned_to', $filters['assigned_user_id']);
        }

        $metricsQuery = clone $base;
        $metrics = [
            'open_count' => (clone $metricsQuery)->where('status', 'open')->count(),
            'open_value' => (clone $metricsQuery)->where('status', 'open')->sum('value'),
            'weighted_forecast' => (clone $metricsQuery)->where('status', 'open')->selectRaw('COALESCE(SUM(value * probability / 100.0), 0) AS total')->value('total'),
            'won_value' => (clone $metricsQuery)->where('status', 'won')->sum('value'),
            'overdue_count' => (clone $metricsQuery)->where('status', 'open')->whereNotNull('follow_up_at')->where('follow_up_at', '<=', now('UTC'))->count(),
        ];

        $stageMetrics = $this->stageMetrics($pipeline, $visibleCustomerIds, $filters['assigned_user_id']);

        $boardQuery = clone $base;
        if ($filters['status'] !== 'all') {
            $boardQuery->where('status', $filters['status']);
        }
        $opportunitiesByStage = $boardQuery->with(['customer:id,display_name,assigned_user_id', 'assignee:id,name', 'stage:id,name,sales_pipeline_id'])
            ->orderBy('updated_at')->orderBy('id')->get()->groupBy('sales_stage_id');
        $stages = $pipeline->stages()->get()->each(function (SalesStage $stage) use ($opportunitiesByStage): void {
            $stage->setRelation('opportunities', $opportunitiesByStage->get($stage->id, collect()));
        });

        $boards = $showAll
            ? $pipelines->map(fn (SalesPipeline $each) => [
                'pipeline' => $each,
                'stages' => $each->stages()->get()->each(function (SalesStage $stage) use ($opportunitiesByStage): void {
                    $stage->setRelation('opportunities', $opportunitiesByStage->get($stage->id, collect()));
                }),
            ])
            : collect();

        $assignees = $request->user()->hasPermission('crm.activity.assign')
            ? $this->eligibleSalesUsers()->get(['id', 'name'])
            : collect();
        $customers = Customer::query()->visibleTo($request->user())->orderBy('display_name')->get(['id', 'display_name']);

        return view('crm.sales.board', [
            'showAll' => $showAll,
            'boards' => $boards,
            'pipelines' => $pipelines,
            'pipeline' => $pipeline,
            'stages' => $stages,
            'customers' => $customers,
            'metrics' => $metrics,
            'stage_metrics' => $stageMetrics,
            'assignees' => $assignees,
            'filters' => $filters,
            'canManage' => $request->user()->hasPermission('crm.pipeline.manage'),
        ]);
    }

    public function opportunities(Request $request): View
    {
        $this->authorizeWork($request->user());
        $status = $request->query('status', 'open');
        if (! is_string($status) || ! in_array($status, ['open', 'won', 'lost', 'all'], true)) {
            throw ValidationException::withMessages(['status' => 'لطفاً وضعیت معتبری انتخاب کنید.']);
        }
        $queryText = $request->query('q', '');
        if (! is_string($queryText)) {
            throw ValidationException::withMessages(['q' => 'عبارت جستجو باید متن باشد.']);
        }
        $customerId = $request->query('customer_id');
        if ($customerId !== null && (! is_string($customerId) || ! ctype_digit($customerId))) {
            throw ValidationException::withMessages(['customer_id' => 'لطفاً مشتری معتبری انتخاب کنید.']);
        }
        $visibleCustomers = Customer::query()->visibleTo($request->user())->select('id');
        $opportunities = SalesOpportunity::query()
            ->whereIn('customer_id', $visibleCustomers)
            ->when($status !== 'all', fn (Builder $query) => $query->where('status', $status))
            ->when($customerId !== null, fn (Builder $query) => $query->where('customer_id', (int) $customerId))
            ->when(trim($queryText) !== '', fn (Builder $query) => $query->where(function (Builder $search) use ($queryText): void {
                $search->whereHas('customer', fn (Builder $customers) => $customers->whereLike('display_name', '%'.trim($queryText).'%'))
                    ->orWhereLike('notes', '%'.trim($queryText).'%');
            }))
            ->with(['customer:id,display_name,assigned_user_id', 'stage:id,name,sales_pipeline_id', 'stage.pipeline:id,name', 'assignee:id,name'])
            ->orderByDesc('updated_at')->orderByDesc('id')->simplePaginate(20)->withQueryString();

        return view('crm.sales.index', [
            'opportunities' => $opportunities,
            'query' => trim($queryText),
            'status' => $status,
            'customerId' => $customerId === null ? null : (int) $customerId,
        ]);
    }

    public function showOpportunity(Request $request, SalesOpportunity $opportunity): View
    {
        $this->authorizeOpportunity($request->user(), $opportunity);
        $opportunity->load(['customer', 'stage.pipeline', 'assignee', 'visits.changedBy', 'visits.stage']);

        $pipelines = SalesPipeline::query()->with('stages')->orderBy('id')->get();
        return view('crm.sales.show', [
            'opportunity' => $opportunity,
            'assignees' => $this->eligibleAssignees($opportunity->customer, $request->user()),
            'stages' => SalesStage::query()->whereHas('pipeline', fn (Builder $pipelines) => $pipelines->whereKey($opportunity->stage->sales_pipeline_id))
                ->orderBy('position')->get(),
            'customers' => Customer::query()->visibleTo($request->user())->orderBy('display_name')->get(['id', 'display_name']),
            'pipelines' => $pipelines,
            'canAssign' => $request->user()->hasPermission('crm.activity.assign'),
        ]);
    }

    public function storePipeline(Request $request): RedirectResponse
    {
        $this->authorizeManage($request->user());
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $pipeline = SalesPipeline::create(['name' => trim($data['name'])]);

        return redirect()->route('crm.pipeline.index', ['pipeline_id' => $pipeline->id])->with('status', 'pipeline-created');
    }

    public function storeStage(Request $request): RedirectResponse
    {
        $this->authorizeManage($request->user());
        $data = $request->validate([
            'pipeline_id' => ['required', 'integer', 'exists:sales_pipelines,id'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($data): void {
            $pipeline = SalesPipeline::query()->whereKey($data['pipeline_id'])->lockForUpdate()->firstOrFail();
            $position = ((int) $pipeline->stages()->max('position')) + 1;
            SalesStage::create(['sales_pipeline_id' => $pipeline->id, 'name' => trim($data['name']), 'position' => $position]);
        });

        return redirect()->route('crm.pipeline.index', ['pipeline_id' => $data['pipeline_id']])->with('status', 'stage-created');
    }

    public function updateStage(Request $request, SalesStage $stage): RedirectResponse
    {
        $this->authorizeManage($request->user());
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $stage->update(['name' => trim($data['name'])]);

        return redirect()->route('crm.pipeline.index', ['pipeline_id' => $stage->sales_pipeline_id])->with('status', 'stage-updated');
    }

    public function orderStages(Request $request): RedirectResponse
    {
        $this->authorizeManage($request->user());
        $data = $request->validate([
            'pipeline_id' => ['required', 'integer', 'exists:sales_pipelines,id'],
            'stages' => ['required', 'array', 'min:1'],
            'stages.*' => ['required', 'integer', 'distinct', 'exists:sales_stages,id'],
        ]);

        DB::transaction(function () use ($data): void {
            $pipeline = SalesPipeline::query()->whereKey($data['pipeline_id'])->lockForUpdate()->firstOrFail();
            $stages = $pipeline->stages()->lockForUpdate()->get();
            $submittedIds = array_map('intval', $data['stages']);
            $existingIds = $stages->pluck('id')->map(fn ($id) => (int) $id)->all();
            sort($submittedIds);
            sort($existingIds);
            if ($submittedIds !== $existingIds) {
                throw ValidationException::withMessages(['stages' => 'ترتیب باید همهٔ مراحل این قیف را دقیقاً یک‌بار داشته باشد.']);
            }

            $offset = (int) $stages->max('position') + $stages->count() + 1;
            foreach ($stages as $index => $stage) {
                $stage->update(['position' => $offset + $index]);
            }
            foreach ($data['stages'] as $position => $stageId) {
                SalesStage::query()->whereKey($stageId)->update(['position' => $position + 1]);
            }
        });

        return redirect()->route('crm.pipeline.index', ['pipeline_id' => $data['pipeline_id']])->with('status', 'stages-reordered');
    }

    public function destroyStage(Request $request, SalesStage $stage): RedirectResponse
    {
        $this->authorizeManage($request->user());
        $data = $request->validate([
            'destination_stage_id' => ['nullable', 'integer', 'exists:sales_stages,id'],
        ]);
        $pipelineId = $stage->sales_pipeline_id;

        DB::transaction(function () use ($stage, $data, $request, $pipelineId): void {
            $locked = SalesStage::query()->whereKey($stage->id)->lockForUpdate()->firstOrFail();
            $opportunities = SalesOpportunity::query()->where('sales_stage_id', $locked->id)->lockForUpdate()->get();
            $destinationId = $data['destination_stage_id'] ?? null;
            if ($opportunities->isNotEmpty() && $destinationId === null) {
                throw ValidationException::withMessages(['destination_stage_id' => 'برای حذف مرحلهٔ دارای فرصت، یک مرحلهٔ مقصد انتخاب کنید.']);
            }
            if ($destinationId !== null) {
                $destination = SalesStage::query()->whereKey($destinationId)->where('sales_pipeline_id', $locked->sales_pipeline_id)->first();
                if ($destination === null || (int) $destination->id === (int) $locked->id) {
                    throw ValidationException::withMessages(['destination_stage_id' => 'مرحلهٔ دیگری از همین قیف را به‌عنوان مقصد انتخاب کنید.']);
                }
                foreach ($opportunities as $opportunity) {
                    $this->recordStageTransition($opportunity, $destination, $request->user());
                }
            }
            $locked->delete();
        });

        return redirect()->route('crm.pipeline.index', ['pipeline_id' => $pipelineId])->with('status', 'stage-deleted');
    }

    public function storeOpportunity(Request $request): RedirectResponse
    {
        $this->authorizeWork($request->user());
        $data = $this->validateOpportunity($request, true);
        $customer = Customer::query()->visibleTo($request->user())->whereKey($data['customer_id'])->firstOrFail();
        Gate::authorize('view', $customer);
        $stage = $this->stageForInput($data['sales_stage_id'], $data['pipeline_id']);
        $assignee = $this->resolveAssignee($data['assigned_to'] ?? $request->user()->id, $customer, $request->user());

        $opportunity = DB::transaction(function () use ($data, $customer, $stage, $assignee, $request): SalesOpportunity {
            $opportunity = SalesOpportunity::create([
                'customer_id' => $customer->id,
                'assigned_to' => $assignee->id,
                'sales_stage_id' => $stage->id,
                'products' => $data['products'],
                'value' => $data['value'] ?? null,
                'probability' => $data['probability'] ?? null,
                'follow_up_at' => $data['follow_up_at'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => $data['status'] ?? 'open',
            ]);
            SalesStageVisit::create([
                'sales_opportunity_id' => $opportunity->id,
                'sales_stage_id' => $stage->id,
                'stage_name' => $stage->name,
                'entered_at' => now('UTC'),
                'changed_by' => $request->user()->id,
            ]);

            return $opportunity;
        });

        return redirect()->route('crm.opportunities.show', $opportunity)->with('status', 'opportunity-created');
    }

    public function updateOpportunity(Request $request, SalesOpportunity $opportunity): RedirectResponse
    {
        $this->authorizeOpportunity($request->user(), $opportunity);
        $data = $this->validateOpportunity($request, false);
        $customer = $opportunity->customer;
        if (isset($data['customer_id']) && (int) $data['customer_id'] !== (int) $customer->id) {
            abort(403);
        }
        if (isset($data['assigned_to']) && (int) $data['assigned_to'] !== (int) $opportunity->assigned_to && ! $request->user()->hasPermission('crm.activity.assign')) {
            abort(403);
        }
        if (isset($data['assigned_to'])) {
            $this->resolveAssignee($data['assigned_to'], $customer, $request->user());
        }

        DB::transaction(function () use ($opportunity, $data, $request): void {
            $locked = SalesOpportunity::query()->whereKey($opportunity->id)->lockForUpdate()->firstOrFail();
            $changes = [];
            foreach (['products', 'value', 'probability', 'follow_up_at', 'notes', 'assigned_to'] as $field) {
                if (array_key_exists($field, $data)) {
                    $changes[$field] = $data[$field];
                }
            }
            if (isset($data['sales_stage_id'])) {
                $pipelineId = $data['pipeline_id'] ?? $locked->stage()->value('sales_pipeline_id');
                $newStage = $this->stageForInput($data['sales_stage_id'], $pipelineId);
                if ((int) $newStage->id !== (int) $locked->sales_stage_id) {
                    $this->recordStageTransition($locked, $newStage, $request->user());
                }
            }
            if (isset($data['status'])) {
                if ($locked->status === 'open' && in_array($data['status'], ['won', 'lost'], true)) {
                    $this->closeCurrentVisit($locked);
                } elseif ($locked->status !== 'open' && $data['status'] === 'open') {
                    $this->startCurrentVisit($locked, $request->user());
                }
                $changes['status'] = $data['status'];
                $changes['result'] = array_key_exists('result', $data)
                    ? $data['result']
                    : ($data['status'] === 'open' ? null : $locked->result);
                $changes['loss_reason'] = $data['status'] === 'lost' ? $data['loss_reason'] : null;
            } elseif (array_key_exists('result', $data)) {
                $changes['result'] = $data['result'];
            }
            $locked->fill($changes)->save();
        });

        return redirect()->route('crm.opportunities.show', $opportunity)->with('status', 'opportunity-updated');
    }

    public function moveOpportunity(Request $request, SalesOpportunity $opportunity): RedirectResponse
    {
        $this->authorizeOpportunity($request->user(), $opportunity);
        abort_unless($opportunity->status === 'open', 422);
        $data = $request->validate(['sales_stage_id' => ['required', 'integer', 'exists:sales_stages,id']]);
        $destination = SalesStage::query()->whereKey($data['sales_stage_id'])->where('sales_pipeline_id', $opportunity->stage()->value('sales_pipeline_id'))->firstOrFail();

        DB::transaction(function () use ($opportunity, $destination, $request): void {
            $locked = SalesOpportunity::query()->whereKey($opportunity->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'open', 422);
            $this->recordStageTransition($locked, $destination, $request->user());
        });

        $previous = url()->previous();
        if (str_starts_with($previous, route('crm.pipeline.index'))) {
            return redirect()->to($previous)->with('status', 'opportunity-moved');
        }

        return redirect()->route('crm.opportunities.show', $opportunity)->with('status', 'opportunity-moved');
    }

    private function validateOpportunity(Request $request, bool $creating): array
    {
        $rules = [
            'pipeline_id' => [$creating ? 'required' : 'sometimes', 'integer', 'exists:sales_pipelines,id'],
            'customer_id' => [$creating ? 'required' : 'sometimes', 'integer', 'exists:customers,id'],
            'assigned_to' => ['sometimes', 'integer', 'exists:users,id'],
            'sales_stage_id' => [$creating ? 'required' : 'sometimes', 'integer', 'exists:sales_stages,id'],
            'products' => [$creating ? 'required' : 'sometimes', 'array', 'min:1', 'max:100'],
            'products.*' => ['required', 'string', 'max:255'],
            'value' => ['sometimes', 'nullable', 'regex:/^\d{1,17}(?:\.\d{1,2})?$/D'],
            'value_currency' => ['sometimes', Rule::in(['toman', 'rial'])],
            'probability' => ['sometimes', 'nullable', 'integer', 'between:0,100'],
            'follow_up_at' => ['sometimes', 'nullable', 'string', 'max:32'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'status' => [$creating ? 'sometimes' : 'sometimes', Rule::in($creating ? ['open'] : ['open', 'won', 'lost'])],
            'result' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'loss_reason' => ['required_if:status,lost', 'nullable', 'string', 'max:10000'],
        ];

        $data = $request->validate($rules, [
            'pipeline_id.required' => 'انتخاب قیف فروش الزامی است.',
            'pipeline_id.exists' => 'قیف فروش انتخاب‌شده معتبر نیست.',
            'customer_id.required' => 'انتخاب مشتری الزامی است.',
            'customer_id.exists' => 'مشتری انتخاب‌شده معتبر نیست.',
            'sales_stage_id.required' => 'انتخاب مرحله الزامی است.',
            'sales_stage_id.exists' => 'مرحلهٔ انتخاب‌شده معتبر نیست.',
            'products.required' => 'دست‌کم یک محصول وارد کنید.',
            'products.min' => 'دست‌کم یک محصول وارد کنید.',
            'products.*.required' => 'نام محصول را وارد کنید.',
            'status.in' => 'وضعیت انتخاب‌شده معتبر نیست.',
            'value.regex' => 'مبلغ را با حداکثر دو رقم اعشار وارد کنید.',
            'loss_reason.required_if' => 'برای بستن فرصت به‌عنوان ازدست‌رفته، دلیل وارد کنید.',
        ]);
        if (isset($data['value'])) {
            $amount = \Brick\Math\BigDecimal::of((string) $data['value']);
            if (($data['value_currency'] ?? 'toman') === 'rial') {
                $amount = $amount->withPointMovedLeft(1);
            }
            $plain = (string) $amount;
            $decimals = str_contains($plain, '.') ? strlen(rtrim(explode('.', $plain, 2)[1], '0')) : 0;
            if ($decimals > 2 || $amount->isGreaterThan('9999999999999999.99')) {
                throw ValidationException::withMessages(['value' => 'مبلغ خارج از محدوده یا دقت قابل ثبت است.']);
            }
            $data['value'] = (string) $amount;
        }
        unset($data['value_currency']);

        if (isset($data['follow_up_at'])) {
            $input = $data['follow_up_at'];
            if (str_contains($input, '/')) {
                [$date, $time] = array_pad(explode(' ', $input, 2), 2, '');
                $due = ActivityTime::parse($date, $time);
            } else {
                $due = validator(['date' => $input], ['date' => 'date'])->passes()
                    ? CarbonImmutable::parse($input, ActivityTime::TIMEZONE)->utc()
                    : null;
            }
            $data['follow_up_at'] = $due
                ?? throw ValidationException::withMessages(['follow_up_at' => 'تاریخ و ساعت پیگیری معتبر نیست.']);
        }
        if (($data['status'] ?? null) === 'lost' && trim((string) ($data['loss_reason'] ?? '')) === '') {
            throw ValidationException::withMessages(['loss_reason' => 'برای بستن فرصت به‌عنوان ازدست‌رفته، دلیل وارد کنید.']);
        }
        if (($data['status'] ?? null) === 'won' && isset($data['loss_reason'])) {
            $data['loss_reason'] = null;
        }

        return $data;
    }

    private function boardFilters(Request $request): array
    {
        $status = $request->query('status', 'open');
        if (! is_string($status) || ! in_array($status, ['open', 'won', 'lost', 'all'], true)) {
            throw ValidationException::withMessages(['status' => 'لطفاً وضعیت معتبری انتخاب کنید.']);
        }
        $assignedUserId = $request->query('assigned_user_id');
        if ($assignedUserId !== null && $assignedUserId !== '') {
            if (! $request->user()->hasPermission('crm.activity.assign')) {
                abort(403);
            }
            if (! is_string($assignedUserId) || ! ctype_digit($assignedUserId) || ! $this->eligibleSalesUsers()->whereKey((int) $assignedUserId)->exists()) {
            throw ValidationException::withMessages(['assigned_user_id' => 'لطفاً کارشناس فروش معتبری انتخاب کنید.']);
            }
            $assignedUserId = (int) $assignedUserId;
        } else {
            $assignedUserId = null;
        }

        return ['assigned_user_id' => $assignedUserId, 'status' => $status];
    }

    private function authorizeWork(User $user): void
    {
        abort_unless($user->hasPermission('crm.opportunities.work'), 403);
        Gate::forUser($user)->authorize('viewAny', Customer::class);
    }

    private function authorizeManage(User $user): void
    {
        abort_unless($user->hasPermission('crm.pipeline.manage'), 403);
        Gate::forUser($user)->authorize('viewAny', Customer::class);
    }

    private function authorizeOpportunity(User $user, SalesOpportunity $opportunity): void
    {
        $this->authorizeWork($user);
        Gate::forUser($user)->authorize('view', $opportunity->customer);
    }

    private function stageForInput(int|string $stageId, int|string $pipelineId): SalesStage
    {
        return SalesStage::query()->whereKey($stageId)->where('sales_pipeline_id', $pipelineId)->firstOrFail();
    }

    private function recordStageTransition(SalesOpportunity $opportunity, SalesStage $destination, User $actor): void
    {
        if ((int) $destination->id === (int) $opportunity->sales_stage_id) {
            return;
        }
        $now = now('UTC');
        $this->closeCurrentVisit($opportunity);
        $opportunity->update(['sales_stage_id' => $destination->id]);
        SalesStageVisit::create([
            'sales_opportunity_id' => $opportunity->id,
            'sales_stage_id' => $destination->id,
            'stage_name' => $destination->name,
            'entered_at' => $now,
            'left_at' => $opportunity->status === 'open' ? null : $now,
            'changed_by' => $actor->id,
        ]);
    }

    private function closeCurrentVisit(SalesOpportunity $opportunity): void
    {
        SalesStageVisit::query()
            ->where('sales_opportunity_id', $opportunity->id)
            ->whereNull('left_at')
            ->lockForUpdate()
            ->update(['left_at' => now('UTC')]);
    }

    private function startCurrentVisit(SalesOpportunity $opportunity, User $actor): void
    {
        if (SalesStageVisit::query()->where('sales_opportunity_id', $opportunity->id)->whereNull('left_at')->exists()) {
            return;
        }
        $stage = $opportunity->stage()->firstOrFail();
        SalesStageVisit::create([
            'sales_opportunity_id' => $opportunity->id,
            'sales_stage_id' => $stage->id,
            'stage_name' => $stage->name,
            'entered_at' => now('UTC'),
            'changed_by' => $actor->id,
        ]);
    }

    private function stageMetrics(SalesPipeline $pipeline, $visibleCustomerIds, ?int $assignedUserId): array
    {
        // Conversion is a distinct opportunity's direct move to a higher-position stage;
        // dwell averages every visit, using now for an active visit.
        $stages = $pipeline->stages()->orderBy('position')->orderBy('id')->get();
        $positions = $stages->mapWithKeys(fn (SalesStage $stage) => [(int) $stage->id => (int) $stage->position]);
        $result = [];
        foreach ($stages as $stage) {
            $result[$stage->id] = [
                'entered_count' => 0,
                'converted_count' => 0,
                'conversion_rate' => 0,
                'average_dwell_seconds' => 0,
            ];
        }

        $opportunityQuery = SalesOpportunity::query()
            ->whereHas('stage', fn (Builder $query) => $query->where('sales_pipeline_id', $pipeline->id))
            ->whereIn('customer_id', $visibleCustomerIds);
        if ($assignedUserId !== null) {
            $opportunityQuery->where('assigned_to', $assignedUserId);
        }
        $opportunityIds = $opportunityQuery->select('id');
        $visits = SalesStageVisit::query()
            ->whereNotNull('sales_stage_id')
            ->whereIn('sales_opportunity_id', $opportunityIds)
            ->orderBy('sales_opportunity_id')->orderBy('entered_at')->orderBy('id')
            ->cursor();
        $now = now('UTC');
        $entered = [];
        $converted = [];
        $durationTotals = [];
        $durationCounts = [];
        $previousByOpportunity = [];

        foreach ($visits as $visit) {
            $opportunityId = (int) $visit->sales_opportunity_id;
            $stageId = (int) $visit->sales_stage_id;
            if (! isset($result[$stageId])) {
                continue;
            }

            if (! isset($entered[$stageId][$opportunityId])) {
                $entered[$stageId][$opportunityId] = true;
                $result[$stageId]['entered_count']++;
            }

            $end = $visit->left_at ?? $now;
            $durationTotals[$stageId] = ($durationTotals[$stageId] ?? 0) + max(0, $visit->entered_at->diffInSeconds($end, false));
            $durationCounts[$stageId] = ($durationCounts[$stageId] ?? 0) + 1;

            $previous = $previousByOpportunity[$opportunityId] ?? null;
            if ($previous !== null
                && $previous['stage_id'] !== $stageId
                && $positions->has($previous['stage_id'])
                && $positions[$stageId] > $positions[$previous['stage_id']]
                && ! isset($converted[$previous['stage_id']][$opportunityId])) {
                $converted[$previous['stage_id']][$opportunityId] = true;
                $result[$previous['stage_id']]['converted_count']++;
            }

            $previousByOpportunity[$opportunityId] = ['stage_id' => $stageId];
        }

        foreach ($stages as $stage) {
            $stageId = (int) $stage->id;
            $enteredCount = $result[$stageId]['entered_count'];
            $result[$stageId]['conversion_rate'] = $enteredCount === 0
                ? 0
                : round($result[$stageId]['converted_count'] * 100 / $enteredCount, 1);
            $result[$stageId]['average_dwell_seconds'] = ($durationCounts[$stageId] ?? 0) === 0
                ? 0
                : (int) round($durationTotals[$stageId] / $durationCounts[$stageId]);
        }

        return $result;
    }

    private function eligibleSalesUsers(): Builder
    {
        return User::query()->whereHas('roles.permissions', fn (Builder $permissions) => $permissions->where('key', 'crm.opportunities.work'));
    }

    private function eligibleAssignees(Customer $customer, User $actor)
    {
        $users = $this->eligibleSalesUsers()->whereNull('disabled_at')->orderBy('name')->orderBy('id')->get(['id', 'name']);
        if (! $actor->hasPermission('crm.activity.assign')) {
            return $users->filter(fn (User $user) => (int) $user->id === (int) $actor->id)->values();
        }

        return $users->filter(fn (User $user) => Gate::forUser($user)->allows('view', $customer))->values();
    }

    private function resolveAssignee(int|string $id, Customer $customer, User $actor): User
    {
        if ((int) $id !== (int) $actor->id && ! $actor->hasPermission('crm.activity.assign')) {
            abort(403);
        }
        $assignee = $this->eligibleAssignees($customer, $actor)->first(fn (User $user) => (int) $user->id === (int) $id);
        if ($assignee === null) {
            throw ValidationException::withMessages(['assigned_to' => 'لطفاً یک کارشناس فروش مجاز انتخاب کنید.']);
        }

        return $assignee;
    }
}
