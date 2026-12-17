<?php

namespace Database\Seeders;

use App\Crm\Activity\ActivityTime;
use App\Crm\Activity\GenerateFollowUpNotifications;
use App\Models\CrmFollowUpNotification;
use App\Models\Customer;
use App\Models\CustomerFollowUp;
use App\Models\CustomerInteraction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class ActivitySeeder extends Seeder
{
    /** @var list<string> */
    private const INTERACTION_TYPES = ['phone', 'sms', 'whatsapp', 'in_person'];

    /** @var list<string> */
    private const OUTCOMES = ['successful', 'no_answer', 'needs_follow_up', 'other'];

    public function run(): void
    {
        $customers = Customer::query()->orderBy('id')->get();
        if ($customers->isEmpty()) {
            return;
        }

        $now = CarbonImmutable::now('UTC');
        $localTomorrow = $now->setTimezone(ActivityTime::TIMEZONE)->addDay()->startOfDay()->utc();
        $todayDue = $now->addSeconds(intdiv(max(0, $localTomorrow->getTimestamp() - $now->getTimestamp()), 2));

        foreach ($customers as $index => $customer) {
            $agentId = (int) $customer->assigned_user_id;
            $type = self::INTERACTION_TYPES[$index % count(self::INTERACTION_TYPES)];
            $outcome = self::OUTCOMES[$index % count(self::OUTCOMES)];
            $occurredAt = $now->subHours(2 + ($index % 36))->subMinutes(($index * 7) % 60);

            $interaction = CustomerInteraction::query()->updateOrCreate(
                [
                    'customer_id' => $customer->id,
                    'type' => $type,
                    'subject' => 'تماس معرفی و بررسی نیاز مشتری',
                ],
                [
                    'user_id' => $agentId,
                    'occurred_at' => $occurredAt,
                    'notes' => 'گفت‌وگوی نمونه پیرامون سابقه خرید، سبد محصولات و زمان‌بندی سفارش بعدی مشتری.',
                    'outcome' => $outcome,
                ],
            );

            if ($index % 3 === 0) {
                CustomerFollowUp::query()->updateOrCreate(
                    [
                        'customer_id' => $customer->id,
                        'title' => 'پیگیری نتیجه تماس اولیه',
                    ],
                    [
                        'customer_interaction_id' => $interaction->id,
                        'assigned_user_id' => $agentId,
                        'kind' => 'phone',
                        'due_at' => $now->subDays(9)->setTime(8, 0),
                        'priority' => 'normal',
                        'completed_at' => $now->subDays(8)->setTime(11, 30),
                        'completed_by' => $agentId,
                        'result' => 'مشتری برای خرید دوره بعدی اعلام آمادگی کرد و سفارش پیگیری شد.',
                    ],
                );
            }

            if ($index % 4 === 0) {
                CustomerFollowUp::query()->updateOrCreate(
                    [
                        'customer_id' => $customer->id,
                        'title' => 'تماس پیگیری معوق',
                    ],
                    [
                        'customer_interaction_id' => null,
                        'assigned_user_id' => $agentId,
                        'kind' => 'phone',
                        'due_at' => $now->subDays(2 + ($index % 3))->setTime(9, 0),
                        'priority' => $index % 8 === 0 ? 'urgent' : 'important',
                        'completed_at' => null,
                        'completed_by' => null,
                        'result' => null,
                    ],
                );
            }

            if ($index % 5 === 0) {
                CustomerFollowUp::query()->updateOrCreate(
                    [
                        'customer_id' => $customer->id,
                        'title' => 'تماس پیگیری امروز',
                    ],
                    [
                        'customer_interaction_id' => null,
                        'assigned_user_id' => $agentId,
                        'kind' => 'phone',
                        'due_at' => $todayDue,
                        'priority' => 'important',
                        'completed_at' => null,
                        'completed_by' => null,
                        'result' => null,
                    ],
                );
            }

            if ($index % 7 === 0) {
                CustomerFollowUp::query()->updateOrCreate(
                    [
                        'customer_id' => $customer->id,
                        'title' => 'ارسال لیست قیمت و کاتالوگ محصولات',
                    ],
                    [
                        'customer_interaction_id' => null,
                        'assigned_user_id' => $agentId,
                        'kind' => 'action',
                        'due_at' => $now->addDays(2 + ($index % 4))->setTime(10, 0),
                        'priority' => 'normal',
                        'completed_at' => null,
                        'completed_by' => null,
                        'result' => null,
                    ],
                );
            }
        }

        (new GenerateFollowUpNotifications)->handle();

        CrmFollowUpNotification::query()
            ->whereNull('read_at')
            ->orderBy('id')
            ->get()
            ->each(function (CrmFollowUpNotification $notification, int $position) use ($now): void {
                if ($position % 2 === 1) {
                    $notification->forceFill(['read_at' => $now->subMinutes(20 + $position)])->save();
                }
            });
    }
}
