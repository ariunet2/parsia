<?php

namespace App\Http\Controllers\Crm;

use App\Crm\Activity\ActivityLabels;
use App\Crm\Activity\ActivityReport;
use App\Crm\Activity\ActivityTime;
use App\Http\Requests\Crm\CompleteFollowUpRequest;
use App\Http\Requests\Crm\StoreFollowUpRequest;
use App\Http\Requests\Crm\StoreInteractionRequest;
use App\Models\Customer;
use App\Models\CustomerFollowUp;
use App\Models\CustomerInteraction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerActivityController
{
    public function interactions(Request $request): View
    {
        Gate::authorize('viewAny', [CustomerInteraction::class]);
        $query = $this->queryText($request);
        $rawType = $request->query('type');
        $type = $rawType === '' ? null : $rawType;
        if ($type !== null && (! is_string($type) || ! array_key_exists($type, ActivityLabels::TYPES))) {
            throw ValidationException::withMessages(['type' => 'نوع ارتباط معتبر نیست.']);
        }

        $rawOutcome = $request->query('outcome');
        $outcome = $rawOutcome === '' ? null : $rawOutcome;
        if ($outcome !== null && (! is_string($outcome) || ! array_key_exists($outcome, ActivityLabels::OUTCOMES))) {
            throw ValidationException::withMessages(['outcome' => 'نتیجهٔ ارتباط معتبر نیست.']);
        }

        $user = $request->user();
        $interactions = ActivityReport::interactionsVisibleTo($user)
            ->with(['customer:id,display_name,assigned_user_id', 'user:id,name', 'followUp.assignedUser:id,name'])
            ->when($type !== null, fn (Builder $activities) => $activities->where('type', $type))
            ->when($outcome !== null, fn (Builder $activities) => $activities->where('outcome', $outcome))
            ->when($query !== '', fn (Builder $activities) => $activities->where(function (Builder $search) use ($query): void {
                $search->whereHas('customer', fn (Builder $customers) => $customers->whereLike('display_name', '%'.$query.'%'))
                    ->orWhereLike('subject', '%'.$query.'%');
            }))
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        $now = CarbonImmutable::now(ActivityTime::TIMEZONE);
        $todayStart = $now->startOfDay()->utc();
        $weekStart = $now->subDays(6)->startOfDay()->utc();
        $stats = [
            'today' => ActivityReport::interactionsVisibleTo($user)->where('occurred_at', '>=', $todayStart)->count(),
            'week' => ActivityReport::interactionsVisibleTo($user)->where('occurred_at', '>=', $weekStart)->count(),
            'no_answer' => ActivityReport::interactionsVisibleTo($user)->where('occurred_at', '>=', $weekStart)->where('outcome', 'no_answer')->count(),
            'needs_follow_up' => ActivityReport::interactionsVisibleTo($user)->where('occurred_at', '>=', $weekStart)->where('outcome', 'needs_follow_up')->count(),
        ];

        $loggableCustomers = Customer::query()->visibleTo($user)
            ->orderBy('display_name')->limit(1500)
            ->get(['id', 'display_name', 'mobile', 'assigned_user_id'])
            ->filter(fn (Customer $customer) => Gate::allows('crm.activity.create', $customer))
            ->values();

        $quick = [
            'customers' => $loggableCustomers,
            'preselect' => (int) $request->query('customer', 0),
            'nowTime' => $now->format('H:i'),
            'presets' => [
                'tomorrow' => ActivityTime::toJalaliInput($now->addDay()),
                'three_days' => ActivityTime::toJalaliInput($now->addDays(3)),
                'next_week' => ActivityTime::toJalaliInput($now->addDays(7)),
            ],
        ];

        return view('crm.interactions', compact('interactions', 'query', 'type', 'outcome', 'stats', 'quick'));
    }

    public function followUps(Request $request): View
    {
        Gate::authorize('viewAny', [CustomerFollowUp::class]);
        $rawStatus = $request->query('status', 'open');
        if (! is_string($rawStatus)) {
            throw ValidationException::withMessages(['status' => 'وضعیت پیگیری معتبر نیست.']);
        }
        $status = $rawStatus;
        if (! in_array($status, ['today', 'overdue', 'planned', 'scheduled', 'completed', 'open', 'all'], true)) {
            throw ValidationException::withMessages(['status' => 'وضعیت پیگیری معتبر نیست.']);
        }

        $query = $this->queryText($request);
        $isManager = $request->user()->hasPermission('crm.activity.assign');
        $rawAssignee = $request->query('assigned_user_id');
        if (! $isManager && $rawAssignee !== null && $rawAssignee !== '') {
            abort(403);
        }

        $assignees = $isManager
            ? ActivityReport::eligibleSalesUsersQuery()->orderBy('name')->orderBy('id')->get(['id', 'name'])
            : collect();
        $assigneeId = null;
        if ($isManager && $rawAssignee !== null && $rawAssignee !== '') {
            if (! is_string($rawAssignee) || ! ctype_digit($rawAssignee)) {
                throw ValidationException::withMessages(['assigned_user_id' => 'کارشناس فروش معتبر نیست.']);
            }
            $assigneeId = (int) $rawAssignee;
            if (! $assignees->contains(fn (User $assignee): bool => (int) $assignee->id === $assigneeId)) {
                throw ValidationException::withMessages(['assigned_user_id' => 'کارشناس فروش معتبر نیست.']);
            }
        }

        $rawKind = $request->query('kind');
        $kind = $rawKind === '' ? null : $rawKind;
        if ($kind !== null && (! is_string($kind) || ! array_key_exists($kind, ActivityLabels::FOLLOW_UP_KINDS))) {
            throw ValidationException::withMessages(['kind' => 'نوع پیگیری معتبر نیست.']);
        }

        $followUpId = $request->validate([
            'follow_up_id' => ['sometimes', 'required', 'integer', 'min:1'],
        ], [
            'follow_up_id.*' => 'شناسهٔ پیگیری معتبر نیست.',
        ])['follow_up_id'] ?? null;

        $followUpsQuery = ActivityReport::followUpsVisibleTo($request->user())
            ->with(['customer:id,display_name,assigned_user_id', 'assignedUser:id,name']);
        ActivityReport::applyStatus($followUpsQuery, $status);
        if ($followUpId !== null) {
            $followUpsQuery->whereKey($followUpId);
        }
        if ($assigneeId !== null) {
            $followUpsQuery->where('assigned_user_id', $assigneeId);
        }
        if ($kind !== null) {
            $followUpsQuery->where('kind', $kind);
        }
        if ($query !== '') {
            $followUpsQuery->where(function (Builder $search) use ($query): void {
                $search->whereHas('customer', fn (Builder $customers) => $customers->whereLike('display_name', '%'.$query.'%'))
                    ->orWhereLike('title', '%'.$query.'%');
            });
        }

        $followUps = $followUpsQuery->orderByRaw('CASE WHEN completed_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('due_at')->orderBy('id')->paginate(20)->withQueryString();
        $followUps->getCollection()->each(fn (CustomerFollowUp $item) => $item->setAttribute('can_complete', Gate::allows('complete', $item)));

        $visible = fn (): Builder => ActivityReport::followUpsVisibleTo($request->user());
        $weekStart = CarbonImmutable::now(ActivityTime::TIMEZONE)->subDays(6)->startOfDay()->utc();
        $stats = [
            'overdue' => ActivityReport::applyStatus($visible(), 'overdue')->count(),
            'today' => ActivityReport::applyStatus($visible(), 'today')->count(),
            'open' => ActivityReport::applyStatus($visible(), 'open')->count(),
            'done_week' => ActivityReport::applyStatus($visible(), 'completed')->where('completed_at', '>=', $weekStart)->count(),
        ];

        return view('crm.follow-ups', compact('followUps', 'status', 'query', 'assignees', 'assigneeId', 'kind', 'stats'));
    }

    public function storeInteraction(StoreInteractionRequest $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('crm.activity.create', $customer);
        $data = $request->validated();
        $actorId = $data['user_id'] ?? $request->user()->id;
        if ((int) $actorId !== (int) $request->user()->id) {
            Gate::authorize('crm.activity.assign', $customer);
        }
        $actor = $this->eligibleUser($actorId, $customer, $request->user(), 'user_id');
        $assignee = null;
        if (isset($data['next_action'])) {
            $assigneeId = $data['assigned_user_id'] ?? $actor->id;
            if ((int) $assigneeId !== (int) $actor->id) {
                Gate::authorize('crm.activity.assign', $customer);
            }
            $assignee = $this->eligibleUser($assigneeId, $customer, $request->user(), 'assigned_user_id');
        }
        $occurredAt = ActivityTime::parse($data['date'], $data['time']);
        if ($occurredAt === null) {
            throw ValidationException::withMessages(['date' => 'تاریخ و ساعت معتبر نیست.']);
        }

        DB::transaction(function () use ($customer, $data, $actor, $assignee, $occurredAt): void {
            $interaction = CustomerInteraction::create([
                'customer_id' => $customer->id,
                'user_id' => $actor->id,
                'type' => $data['type'],
                'occurred_at' => $occurredAt,
                'subject' => filled($data['subject'] ?? null) ? $data['subject'] : (ActivityLabels::TYPES[$data['type']] ?? $data['type']),
                'notes' => $data['notes'] ?? null,
                'outcome' => $data['outcome'],
            ]);

            if (isset($data['next_action'])) {
                $dueAt = ActivityTime::parse($data['next_date'], $data['next_time']);
                if ($dueAt === null) {
                    throw ValidationException::withMessages(['next_date' => 'تاریخ و ساعت پیگیری معتبر نیست.']);
                }

                CustomerFollowUp::create([
                    'customer_id' => $customer->id,
                    'customer_interaction_id' => $interaction->id,
                    'assigned_user_id' => $assignee->id,
                    'title' => $data['next_action'],
                    'kind' => $data['next_kind'] ?? 'action',
                    'due_at' => $dueAt,
                    'priority' => $data['priority'],
                ]);
            }
        });

        if ($request->input('_return') === 'interactions') {
            return redirect()->route('crm.interactions.index')->with('status', 'تماس '.$customer->display_name.' ثبت شد.');
        }

        return redirect()->route('crm.customers.show', $customer)->with('status', 'interaction-recorded');
    }

    public function storeFollowUp(StoreFollowUpRequest $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('crm.activity.create', $customer);
        $data = $request->validated();
        $assigneeId = $data['assigned_user_id'] ?? $request->user()->id;
        if ((int) $assigneeId !== (int) $request->user()->id) {
            Gate::authorize('crm.activity.assign', $customer);
        }
        $assignee = $this->eligibleUser($assigneeId, $customer, $request->user(), 'assigned_user_id');
        $dueAt = ActivityTime::parse($data['date'], $data['time']);
        if ($dueAt === null) {
            throw ValidationException::withMessages(['date' => 'تاریخ و ساعت معتبر نیست.']);
        }

        CustomerFollowUp::create([
            'customer_id' => $customer->id,
            'assigned_user_id' => $assignee->id,
            'title' => $data['title'],
            'kind' => $data['kind'] ?? 'action',
            'due_at' => $dueAt,
            'priority' => $data['priority'],
        ]);

        return redirect()->route('crm.customers.show', $customer)->with('status', 'follow-up-created');
    }

    public function completeFollowUp(CompleteFollowUpRequest $request, Customer $customer, CustomerFollowUp $followUp): RedirectResponse
    {
        if ((int) $followUp->customer_id !== (int) $customer->id) {
            abort(404);
        }
        Gate::authorize('complete', $followUp);

        DB::transaction(function () use ($followUp, $request): void {
            $locked = CustomerFollowUp::query()->whereKey($followUp->id)->lockForUpdate()->firstOrFail();
            if ($locked->completed_at !== null) {
                return;
            }

            $locked->forceFill([
                'completed_at' => now('UTC'),
                'completed_by' => $request->user()->id,
                'result' => $request->validated('result'),
            ])->save();
        });

        return $this->safeReturn($request, $customer)->with('status', 'follow-up-completed');
    }

    public function eligibleAssignees(Customer $customer): Collection
    {
        return User::query()->with('roles.permissions')
            ->whereNull('disabled_at')
            ->whereHas('roles.permissions', fn (Builder $permissions) => $permissions->whereIn('key', ['crm.activity.create.all', 'crm.activity.create.assigned']))
            ->orderBy('name')->orderBy('id')->get(['id', 'name'])->filter(function (User $candidate) use ($customer): bool {
                return Gate::forUser($candidate)->allows('view', $customer)
                    && Gate::forUser($candidate)->allows('crm.activity.create', $customer);
            })->values();
    }

    private function eligibleUser(int|string $id, Customer $customer, User $actor, string $field): User
    {
        $target = $this->eligibleAssignees($customer)->first(fn (User $candidate) => (int) $candidate->id === (int) $id);
        if ($target === null) {
            throw ValidationException::withMessages([$field => 'کاربر واجد شرایط انتخاب کنید.']);
        }

        if ((int) $target->id !== (int) $actor->id && ! Gate::allows('crm.activity.assign', $customer)) {
            throw ValidationException::withMessages([$field => 'اجازه انتخاب کاربر دیگر را ندارید.']);
        }

        return $target;
    }

    private function queryText(Request $request): string
    {
        $query = $request->query('q') ?? '';
        if (! is_string($query)) {
            throw ValidationException::withMessages(['q' => 'جست‌وجو باید متن باشد.']);
        }

        return trim($query);
    }

    private function safeReturn(Request $request, Customer $customer): RedirectResponse
    {
        $referer = $request->headers->get('referer');
        $refererParts = is_string($referer) ? parse_url($referer) : false;
        $requestOrigin = parse_url($request->getSchemeAndHttpHost());
        $refererPort = is_array($refererParts) ? ($refererParts['port'] ?? (($refererParts['scheme'] ?? '') === 'https' ? 443 : 80)) : null;
        $requestPort = is_array($requestOrigin) ? ($requestOrigin['port'] ?? (($requestOrigin['scheme'] ?? '') === 'https' ? 443 : 80)) : null;
        $allowedPaths = [
            parse_url(route('crm.customers.show', $customer, false), PHP_URL_PATH),
            parse_url(route('crm.follow-ups.index', [], false), PHP_URL_PATH),
        ];

        if (is_array($refererParts)
            && ($refererParts['host'] ?? null) === ($requestOrigin['host'] ?? null)
            && $refererPort === $requestPort
            && ($refererParts['scheme'] ?? null) === ($requestOrigin['scheme'] ?? null)
            && in_array($refererParts['path'] ?? null, $allowedPaths, true)) {
            return redirect()->to($referer);
        }

        return redirect()->route('crm.customers.show', $customer);
    }
}
