<?php

namespace Database\Seeders;

use App\Crm\Activity\ActivityTime;
use App\Crm\Alerts\SalesAlertEngine;
use App\Crm\Campaigns\InactiveCampaigns;
use App\Models\Customer;
use App\Models\CustomerCampaign;
use App\Models\CustomerFollowUp;
use App\Models\SalesAlert;
use App\Models\SalesOpportunity;
use App\Models\SavedReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BiSeeder extends Seeder
{
    public const ORGANIZATION_NAME = 'پارسیا پرو';

    public function run(): void
    {
        $now = CarbonImmutable::now('UTC');
        $ceo = User::query()->where('phone', '09100100100')->first();
        $manager = User::query()->where('phone', '09100100300')->first();
        $agents = User::query()->whereIn('username', ['agent_1', 'agent_2', 'agent_3'])->orderBy('username')->get();

        $this->seedOrganization();
        (new SalesAlertEngine)->handle();
        $this->seedConvertedAndDismissedAlerts($ceo, $now);
        $this->seedCampaigns($ceo, $now);
        $this->seedSavedReports($ceo, $manager, $agents);
    }

    private function seedOrganization(): void
    {
        DB::table('organization_settings')->updateOrInsert(
            ['id' => 1],
            [
                'name' => self::ORGANIZATION_NAME,
                'description' => 'سامانه مدیریت ارتباط با مشتریان، فروش و تحلیل عملکرد پارسیا پرو',
                'currency' => 'toman',
                'logo' => null,
                'logo_type' => null,
            ],
        );
    }

    private function seedConvertedAndDismissedAlerts(?User $ceo, CarbonImmutable $now): void
    {
        $customers = Customer::query()->orderBy('id')->get()->values();
        if ($customers->isEmpty()) {
            return;
        }

        $followUp = CustomerFollowUp::query()->orderBy('id')->first();
        $assigned = $followUp !== null
            ? Customer::query()->find($followUp->customer_id)
            : $customers->first();
        $assigned ??= $customers->first();
        $followUp ??= CustomerFollowUp::query()->where('customer_id', $assigned->id)->orderBy('id')->first();
        $opportunity = SalesOpportunity::query()->where('customer_id', $assigned->id)->orderBy('id')->first();

        SalesAlert::query()->updateOrCreate(
            [
                'customer_id' => $assigned->id,
                'rule_key' => 'complementary_product',
                'status' => 'converted',
            ],
            [
                'severity' => 'info',
                'title' => 'فرصت فروش مکمل تبدیل به پیگیری شد',
                'reason' => 'پیشنهاد محصول مکمل برای مشتری ثبت و به کارشناس فروش واگذار شد.',
                'supporting_data' => [
                    'converted_from' => 'complementary_product',
                    'note' => 'تبدیل‌شده نمونه برای نمایش گردش کار هشدارها',
                ],
                'assigned_user_id' => $assigned->assigned_user_id,
                'generated_at' => $now->subDays(6),
                'converted_follow_up_id' => $followUp?->id,
                'converted_opportunity_id' => $opportunity?->id,
            ],
        );

        $dismissed = $customers->first(fn (Customer $customer): bool => (int) $customer->id === 20) ?? $customers->last();
        SalesAlert::query()->updateOrCreate(
            [
                'customer_id' => $dismissed->id,
                'rule_key' => 'sales_drop',
                'status' => 'dismissed',
            ],
            [
                'severity' => 'important',
                'title' => 'افت فروش بررسی و رد شد',
                'reason' => 'کاهش فروش به دلیل تعطیلی موقت فروشگاه مشتری بوده است.',
                'supporting_data' => [
                    'note' => 'هشدار نمونه رد‌شده برای نمایش تاریخچه',
                ],
                'assigned_user_id' => $dismissed->assigned_user_id,
                'generated_at' => $now->subDays(4),
                'dismissed_at' => $now->subDays(3),
                'dismissed_by' => $ceo?->id,
            ],
        );
    }

    private function seedCampaigns(?User $ceo, CarbonImmutable $now): void
    {
        if ($ceo === null) {
            return;
        }

        $customers = Customer::query()
            ->whereIn('mobile', ['09121000017', '09121000018', '09121000019'])
            ->orderBy('id')
            ->get();
        if ($customers->isEmpty()) {
            return;
        }

        $title = 'کمپین احیای مشتریان غیرفعال نمونه';
        $campaign = CustomerCampaign::query()
            ->where('title', $title)
            ->where('created_by', $ceo->id)
            ->first();

        if ($campaign === null) {
            $campaign = (new InactiveCampaigns)->create(
                $ceo,
                $title,
                $customers->pluck('id')->all(),
                Carbon::now(ActivityTime::TIMEZONE)->addDays(5),
                30,
                'پیگیری تلفنی مشتریان برای سنجش نرخ خرید مجدد و نتیجه کمپین.',
            );
        }

        $backdated = $now->subDays(10);
        DB::table('customer_campaigns')
            ->where('id', $campaign->id)
            ->update([
                'created_at' => $backdated->format('Y-m-d H:i:s'),
                'updated_at' => $backdated->format('Y-m-d H:i:s'),
            ]);

        $target = DB::table('customer_campaign_targets')
            ->where('customer_campaign_id', $campaign->id)
            ->orderBy('id')
            ->first();
        if ($target !== null && $target->follow_up_id !== null) {
            $followUp = CustomerFollowUp::query()->find($target->follow_up_id);
            if ($followUp !== null) {
                $followUp->forceFill([
                    'completed_at' => $now->subDays(1),
                    'completed_by' => $followUp->assigned_user_id,
                    'result' => 'تماس موفق بود؛ مشتری سفارش مجدد خود را ثبت کرد.',
                ])->save();
            }
        }
    }

    private function seedSavedReports(?User $ceo, ?User $manager, $agents): void
    {
        $owners = array_values(array_filter([$ceo, $manager]));
        if ($owners === []) {
            return;
        }

        foreach ($owners as $ownerIndex => $owner) {
            $agent = $agents->isNotEmpty()
                ? $agents->values()->get($ownerIndex % $agents->count())
                : null;
            $filters = $agent !== null ? ['user_id' => $agent->id] : [];
            SavedReport::query()->updateOrCreate(
                [
                    'user_id' => $owner->id,
                    'name' => 'گزارش عملکرد کارشناسان فروش - نمونه',
                ],
                [
                    'report_type' => 'performance',
                    'filters' => $filters,
                ],
            );

            SavedReport::query()->updateOrCreate(
                [
                    'user_id' => $owner->id,
                    'name' => 'گزارش عملکرد کل تیم فروش - نمونه',
                ],
                [
                    'report_type' => 'performance',
                    'filters' => [],
                ],
            );
        }
    }
}
