<?php

namespace App\Http\Controllers\Crm;

use App\Crm\Campaigns\InactiveCampaigns;
use App\Models\CustomerCampaign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class CampaignController
{
    public function store(Request $request, InactiveCampaigns $campaigns): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $user = $this->authorized($request);

        if (! $request->expectsJson() && $request->filled('due_on')) {
            $jalali = \App\Crm\Activity\ActivityTime::parseDateString($request->input('due_on'));
            if ($jalali !== null) {
                $request->merge(['due_on' => $jalali]);
            }
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'customer_ids' => ['required', 'array', 'min:1'],
            'customer_ids.*' => ['required', 'integer', 'distinct'],
            'due_on' => ['required', 'date', 'after_or_equal:today'],
            'measure_days' => ['nullable', 'integer', 'between:7,365'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'priority' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(\App\Crm\Activity\ActivityLabels::PRIORITIES))],
            'assigned_user_id' => ['nullable', 'integer'],
            'due_time' => ['nullable', 'date_format:H:i'],
        ], [
            'title.required' => 'عنوان کمپین الزامی است.',
            'customer_ids.required' => 'فهرست مشتریان الزامی است.',
            'customer_ids.min' => 'حداقل یک مشتری را انتخاب کنید.',
            'customer_ids.*.distinct' => 'مشتریان نباید تکراری باشند.',
            'due_on.after_or_equal' => 'تاریخ تماس نمی‌تواند در گذشته باشد.',
        ]);

        $assigneeId = isset($data['assigned_user_id']) ? (int) $data['assigned_user_id'] : null;
        if ($assigneeId !== null) {
            abort_unless(\App\Crm\Activity\ActivityReport::eligibleSalesUsersQuery()->whereKey($assigneeId)->exists(), 422);
        }

        $campaign = $campaigns->create(
            $user,
            $data['title'],
            $data['customer_ids'],
            Carbon::parse($data['due_on']),
            (int) ($data['measure_days'] ?? 30),
            $data['notes'] ?? null,
            $data['priority'] ?? 'important',
            $assigneeId,
            $data['due_time'] ?? null,
        );

        if (! $request->expectsJson()) {
            return redirect()
                ->route('crm.bi.campaigns.view', $campaign)
                ->with('status', 'کمپین ساخته شد و وظایف تماس تخصیص یافت.');
        }

        return response()->json([
            'status' => 'created',
            'campaign_id' => $campaign->id,
            'target_count' => $campaign->targets()->count(),
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorized($request);

        $campaigns = CustomerCampaign::query()->withCount('targets')
            ->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();

        return response()->json(['campaigns' => $campaigns->map(fn (CustomerCampaign $campaign): array => [
            'id' => $campaign->id,
            'title' => $campaign->title,
            'created_at' => $campaign->created_at?->toIso8601String(),
            'due_on' => $campaign->due_on?->toDateString(),
            'measure_days' => (int) $campaign->measure_days,
            'target_count' => $campaign->targets_count,
        ])->all()]);
    }

    public function show(Request $request, CustomerCampaign $campaign, InactiveCampaigns $campaigns): JsonResponse
    {
        $this->authorized($request);

        return response()->json($campaigns->report($campaign));
    }

    private function authorized(Request $request): ?\App\Models\User
    {
        $user = $request->user();
        abort_unless($user !== null && $user->hasPermission('crm.access') && $user->hasPermission('crm.reports.view'), 403);
        abort_unless($user->hasPermission('crm.activity.assign'), 403);

        return $user;
    }
}
