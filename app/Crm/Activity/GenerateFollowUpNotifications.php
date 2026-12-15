<?php

namespace App\Crm\Activity;

use App\Models\CrmFollowUpNotification;
use App\Models\CustomerFollowUp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class GenerateFollowUpNotifications
{
    public function handle(): int
    {
        $now = CarbonImmutable::now('UTC');
        $localNow = $now->setTimezone(ActivityTime::TIMEZONE);
        $tomorrowStart = $localNow->addDay()->startOfDay()->setTimezone('UTC');

        $count = $this->generate('today', $now, $tomorrowStart);
        $count += $this->generate('overdue', null, $now);

        return $count;
    }

    private function generate(
        string $kind,
        ?CarbonImmutable $lowerBound,
        CarbonImmutable $upperBound,
    ): int {
        $query = CustomerFollowUp::query()
            ->select('id')
            ->whereNull('completed_at')
            ->whereNotExists(function ($subquery) use ($kind): void {
                $subquery->selectRaw('1')
                    ->from('crm_follow_up_notifications')
                    ->whereColumn('crm_follow_up_notifications.follow_up_id', 'customer_follow_ups.id')
                    ->whereColumn('crm_follow_up_notifications.user_id', 'customer_follow_ups.assigned_user_id')
                    ->where('crm_follow_up_notifications.kind', $kind);
            });

        if ($kind === 'overdue') {
            $query->where('due_at', '<', $upperBound);
        } else {
            $query->where('due_at', '>=', $lowerBound)->where('due_at', '<', $upperBound);
        }

        $created = 0;
        $query->chunkById(200, function ($candidates) use ($kind, $lowerBound, $upperBound, &$created): void {
            foreach ($candidates as $candidate) {
                $wasCreated = DB::transaction(function () use ($candidate, $kind, $lowerBound, $upperBound): bool {
                    $followUp = CustomerFollowUp::query()
                        ->with(['customer', 'assignedUser'])
                        ->lockForUpdate()
                        ->find($candidate->id);

                    if (! $this->eligible($followUp, $kind, $lowerBound, $upperBound)) {
                        return false;
                    }

                    $recipient = $followUp->assignedUser;

                    if ($recipient === null || (int) $followUp->assigned_user_id !== (int) $recipient->id
                        || ! Gate::forUser($recipient)->allows('crm.activity.view', $followUp->customer)) {
                        return false;
                    }

                    return CrmFollowUpNotification::query()->insertOrIgnore([
                        'follow_up_id' => $followUp->id,
                        'user_id' => $recipient->id,
                        'kind' => $kind,
                        'notified_at' => CarbonImmutable::now('UTC'),
                        'read_at' => null,
                    ]) > 0;
                });

                $created += (int) $wasCreated;
            }
        });

        return $created;
    }

    private function eligible(?CustomerFollowUp $followUp, string $kind, ?CarbonImmutable $lowerBound, CarbonImmutable $upperBound): bool
    {
        if ($followUp === null || $followUp->completed_at !== null || $followUp->due_at === null) {
            return false;
        }

        if ($kind === 'overdue') {
            return $followUp->due_at->lessThan($upperBound);
        }

        return $lowerBound !== null
            && $followUp->due_at->greaterThanOrEqualTo($lowerBound)
            && $followUp->due_at->lessThan($upperBound);
    }
}
