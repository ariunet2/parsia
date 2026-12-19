<?php

namespace App\Crm\Activity;

use App\Models\User;

/**
 * Point-in-time copy of the performance report, stored with a saved report so
 * it can be reopened (and shared) exactly as it looked when it was saved.
 */
class PerformanceSnapshot
{
    public static function build(User $user, ?int $selectedUserId): array
    {
        $isManager = $user->hasPermission('crm.activity.assign');

        $expertsQuery = ActivityReport::eligibleSalesUsersQuery()->orderBy('name')->orderBy('id');
        if (! $isManager) {
            $expertsQuery->whereKey($user->id);
        }
        if ($selectedUserId !== null) {
            $expertsQuery->whereKey($selectedUserId);
        }
        $experts = $expertsQuery->get(['id', 'name']);

        $interactions = ActivityReport::interactionsVisibleTo($user);
        $followUps = ActivityReport::followUpsVisibleTo($user);
        if ($selectedUserId !== null) {
            $interactions->where('user_id', $selectedUserId);
            $followUps->where('assigned_user_id', $selectedUserId);
        }
        $callCounts = $interactions->where('type', 'phone')
            ->selectRaw('user_id, COUNT(*) as aggregate_count')->groupBy('user_id')
            ->pluck('aggregate_count', 'user_id');
        $overdueCounts = ActivityReport::applyStatus($followUps, 'overdue')
            ->selectRaw('assigned_user_id, COUNT(*) as aggregate_count')->groupBy('assigned_user_id')
            ->pluck('aggregate_count', 'assigned_user_id');

        $configured = config('crm.suggested_targets', []);
        $rows = $experts->map(function (User $expert) use ($callCounts, $overdueCounts, $configured): array {
            $targets = is_array($configured) ? ($configured[$expert->id] ?? []) : [];
            $targets = is_array($targets) ? array_intersect_key($targets, ['call_count' => true, 'overdue_count' => true]) : [];

            return [
                'id' => $expert->id,
                'name' => $expert->name,
                'call_count' => (int) ($callCounts[$expert->id] ?? 0),
                'overdue_count' => (int) ($overdueCounts[$expert->id] ?? 0),
                'call_target' => $targets['call_count'] ?? null,
                'overdue_target' => $targets['overdue_count'] ?? null,
            ];
        })->values()->all();

        return [
            'generated_by' => $user->name,
            'filter_user' => $selectedUserId !== null ? ($rows[0]['name'] ?? null) : null,
            'experts' => $rows,
            'totals' => [
                'experts' => count($rows),
                'call_count' => array_sum(array_column($rows, 'call_count')),
                'overdue_count' => array_sum(array_column($rows, 'overdue_count')),
            ],
        ];
    }
}
