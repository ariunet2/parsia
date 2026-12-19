<?php

namespace App\Crm\Campaigns;

use App\Models\Customer;
use App\Models\CustomerCampaign;
use App\Models\CustomerCampaignTarget;
use App\Models\CustomerFollowUp;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * کمپین پیگیری مشتریان غیرفعال: مدیر از گزارش مشتریان بدون خرید افراد را
 * انتخاب می‌کند و برای هرکدام یک وظیفهٔ تماس گروهی ساخته می‌شود. پس از
 * ثبت نتیجهٔ تماس توسط کارشناس، خرید مجدد و ارزش فروش حاصل در پنجرهٔ
 * سنجش کمپین دیده می‌شود.
 */
final class InactiveCampaigns
{
    /**
     * ساخت کمپین با وظیفهٔ تماس برای هر مشتری انتخاب‌شده.
     *
     * @param list<int> $customerIds
     */
    public function create(User $creator, string $title, array $customerIds, Carbon $dueOn, int $measureDays, ?string $notes = null, string $priority = 'important', ?int $assigneeId = null, ?string $dueTime = null): CustomerCampaign
    {
        $customerIds = array_values(array_unique(array_map('intval', $customerIds)));
        if ($customerIds === []) {
            throw new RuntimeException('فهرست مشتریان کمپین نمی‌تواند خالی باشد.');
        }
        $customers = Customer::query()->visibleTo($creator)->whereIn('id', $customerIds)->get();
        if ($customers->count() !== count($customerIds)) {
            throw new RuntimeException('یکی از مشتریان انتخاب‌شده در محدودهٔ دسترس شما نیست.');
        }

        [$hour, $minute] = $dueTime !== null && preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $dueTime, $m) ? [(int) $m[1], (int) $m[2]] : [9, 0];
        $dueAt = $dueOn->copy()->setTime($hour, $minute)->utc();

        return DB::transaction(function () use ($creator, $title, $customerIds, $measureDays, $notes, $customers, $dueAt, $priority, $assigneeId): CustomerCampaign {
            $campaign = CustomerCampaign::create([
                'title' => $title,
                'created_by' => $creator->id,
                'due_on' => $dueAt->toDateString(),
                'measure_days' => $measureDays,
                'notes' => $notes,
            ]);

            foreach ($customers as $customer) {
                $followUp = CustomerFollowUp::create([
                    'customer_id' => $customer->id,
                    'assigned_user_id' => $assigneeId ?? $customer->assigned_user_id ?? $creator->id,
                    'title' => $title,
                    'kind' => 'phone',
                    'due_at' => $dueAt,
                    'priority' => $priority,
                ]);
                CustomerCampaignTarget::create([
                    'customer_campaign_id' => $campaign->id,
                    'customer_id' => $customer->id,
                    'follow_up_id' => $followUp->id,
                ]);
            }

            return $campaign;
        });
    }

    /**
     * گزارش کمپین: وضعیت تماس هر هدف و خرید مجدد و ارزش فروش حاصل
     * در پنجرهٔ سنجش پس از ایجاد کمپین.
     * @return array<string, mixed>
     */
    public function report(CustomerCampaign $campaign): array
    {
        $campaign->load(['targets.customer', 'targets.followUp.assignedUser:id,name']);

        $from = Carbon::parse($campaign->created_at)->utc();
        $to = $from->copy()->addDays((int) $campaign->measure_days);

        $sales = DB::table('sales_invoices as i')
            ->join('sales_invoice_lines as l', 'l.sales_invoice_id', '=', 'i.id')
            ->where('i.status', 'final')
            ->where('i.invoiced_at', '>=', $from->format('Y-m-d H:i:s'))
            ->where('i.invoiced_at', '<', $to->format('Y-m-d H:i:s'))
            ->selectRaw('i.customer_id, COUNT(DISTINCT i.id) AS invoice_count, COALESCE(SUM(l.net_amount), 0) AS net_amount')
            ->groupByRaw('i.customer_id')
            ->get()
            ->keyBy('customer_id');

        $targets = [];
        $repurchaseCustomers = 0;
        $repurchaseSales = 0.0;
        $completedCalls = 0;
        foreach ($campaign->targets as $target) {
            $row = $sales->get($target->customer_id);
            $repurchaseAmount = round((float) ($row?->net_amount ?? 0), 2);
            $repurchaseCount = (int) ($row?->invoice_count ?? 0);
            $followUp = $target->followUp;

            $targets[] = [
                'customer_id' => $target->customer_id,
                'customer_name' => $target->customer?->display_name,
                'assigned_user' => $followUp?->assignedUser?->name,
                'call_status' => $followUp === null ? 'missing' : $followUp->status(),
                'call_completed_at' => $followUp?->completed_at?->toIso8601String(),
                'call_result' => $followUp?->result,
                'repurchase_invoice_count' => $repurchaseCount,
                'repurchase_net_sales' => $repurchaseAmount,
            ];
            if ($repurchaseCount > 0) {
                $repurchaseCustomers++;
                $repurchaseSales += $repurchaseAmount;
            }
            if ($followUp !== null && $followUp->completed_at !== null) {
                $completedCalls++;
            }
        }

        return [
            'campaign' => [
                'id' => $campaign->id,
                'title' => $campaign->title,
                'created_at' => $campaign->created_at?->toIso8601String(),
                'due_on' => $campaign->due_on?->toDateString(),
                'measure_days' => (int) $campaign->measure_days,
                'notes' => $campaign->notes,
                'created_by' => $campaign->creator?->name,
            ],
            'summary' => [
                'target_count' => count($targets),
                'completed_calls' => $completedCalls,
                'repurchase_customers' => $repurchaseCustomers,
                'repurchase_net_sales' => round($repurchaseSales, 2),
            ],
            'targets' => $targets,
        ];
    }
}
