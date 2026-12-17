<?php

namespace App\Http\Controllers\Crm;

use App\Crm\Activity\ActivityLabels;
use App\Models\CustomerFollowUp;
use App\Models\SalesAlert;
use App\Models\SalesOpportunity;
use App\Models\SalesStage;
use App\Models\SalesStageVisit;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SalesAlertController
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->hasPermission('crm.access') && $user->hasPermission('crm.reports.view'), 403);

        $data = $request->validate([
            'status' => ['nullable', 'string', Rule::in(['open', 'dismissed', 'converted', 'all'])],
            'severity' => ['nullable', 'string', Rule::in(['info', 'important', 'critical'])],
            'rule' => ['nullable', 'string', 'max:64'],
        ]);

        $alerts = $this->visibleTo($user)->with(['customer:id,display_name', 'assignedUser:id,name'])
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'important' THEN 2 ELSE 3 END")
            ->orderByDesc('generated_at')
            ->limit(200)
            ->get();
        if (($data['status'] ?? 'open') !== 'all') {
            $alerts = $alerts->where('status', $data['status'] ?? 'open')->values();
        }
        if (isset($data['severity'])) {
            $alerts = $alerts->where('severity', $data['severity'])->values();
        }
        if (isset($data['rule'])) {
            $alerts = $alerts->where('rule_key', $data['rule'])->values();
        }

        return response()->json(['alerts' => $alerts->map(fn (SalesAlert $alert): array => [
            'id' => $alert->id,
            'customer' => ['id' => $alert->customer_id, 'name' => $alert->customer?->display_name],
            'rule_key' => $alert->rule_key,
            'severity' => $alert->severity,
            'status' => $alert->status,
            'title' => $alert->title,
            'reason' => $alert->reason,
            'supporting_data' => $alert->supporting_data,
            'assigned_user' => $alert->assignedUser?->name,
            'generated_at' => $alert->generated_at?->toIso8601String(),
            'converted_follow_up_id' => $alert->converted_follow_up_id,
            'converted_opportunity_id' => $alert->converted_opportunity_id,
        ])->all()]);
    }

    public function convert(Request $request, SalesAlert $alert): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->hasPermission('crm.access') && $user->hasPermission('crm.reports.view'), 403);
        abort_unless($user->hasPermission('crm.activity.assign'), 403);
        abort_unless($this->visibleTo($user)->whereKey($alert->id)->exists(), 404);
        abort_unless($alert->status === 'open', 422);

        $data = $request->validate([
            'target' => ['required', Rule::in(['follow_up', 'opportunity'])],
            'due_on' => ['nullable', 'date', 'after_or_equal:today'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'probability' => ['nullable', 'integer', 'between:0,100'],
        ]);

        $converted = DB::transaction(function () use ($alert, $data, $user): array {
            $assignee = $alert->assigned_user_id ?? $alert->customer?->assigned_user_id ?? $user->id;

            if ($data['target'] === 'follow_up') {
                $followUp = CustomerFollowUp::create([
                    'customer_id' => $alert->customer_id,
                    'assigned_user_id' => $assignee,
                    'title' => $alert->title,
                    'kind' => 'phone',
                    'due_at' => isset($data['due_on'])
                        ? Carbon::parse($data['due_on'])->setTime(9, 0)->utc()
                        : now('UTC')->addDays(3),
                    'priority' => match ($alert->severity) {
                        'critical' => 'urgent',
                        'important' => 'important',
                        default => 'normal',
                    },
                ]);
                $alert->forceFill(['status' => 'converted', 'converted_follow_up_id' => $followUp->id])->save();

                return ['follow_up_id' => $followUp->id];
            }

            $stage = SalesStage::query()->whereHas('pipeline', fn ($pipeline) => $pipeline->where('name', 'فروش مجدد'))->orderBy('position')->first()
                ?? SalesStage::query()->orderBy('id')->first();
            $opportunity = SalesOpportunity::create([
                'customer_id' => $alert->customer_id,
                'assigned_to' => $assignee,
                'sales_stage_id' => $stage->id,
                'products' => [],
                'value' => $data['value'] ?? null,
                'probability' => $data['probability'] ?? null,
                'follow_up_at' => isset($data['due_on']) ? Carbon::parse($data['due_on'])->setTime(9, 0)->utc() : now('UTC')->addDays(7),
                'notes' => $alert->reason,
                'status' => 'open',
            ]);
            SalesStageVisit::create([
                'sales_opportunity_id' => $opportunity->id,
                'sales_stage_id' => $stage->id,
                'stage_name' => $stage->name,
                'entered_at' => now('UTC'),
                'changed_by' => $user->id,
            ]);
            $alert->forceFill(['status' => 'converted', 'converted_opportunity_id' => $opportunity->id])->save();

            return ['opportunity_id' => $opportunity->id];
        });

        if (! $request->expectsJson()) {
            $message = $data['target'] === 'follow_up'
                ? 'هشدار به وظیفهٔ پیگیری تبدیل شد.'
                : 'هشدار به فرصت فروش تبدیل شد.';

            return redirect()->route('crm.bi.alerts')->with('status', $message);
        }

        return response()->json(['status' => 'converted'] + $converted);
    }

    public function dismiss(Request $request, SalesAlert $alert): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->hasPermission('crm.access') && $user->hasPermission('crm.reports.view'), 403);
        abort_unless($this->visibleTo($user)->whereKey($alert->id)->exists(), 404);
        abort_unless($alert->status === 'open', 422);

        $alert->forceFill(['status' => 'dismissed', 'dismissed_at' => now('UTC'), 'dismissed_by' => $user->id])->save();

        if (! $request->expectsJson()) {
            return redirect()->route('crm.bi.alerts')->with('status', 'هشدار کنار گذاشته شد.');
        }

        return response()->json(['status' => 'dismissed']);
    }

    private function visibleTo(User $user): \Illuminate\Database\Eloquent\Builder
    {
        return SalesAlert::query()->whereHas('customer', fn ($customers) => $customers->visibleTo($user));
    }
}
