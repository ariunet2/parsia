<?php

namespace App\Crm\Activity;

use App\Models\CustomerFollowUp;
use App\Models\CustomerInteraction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

final class ActivityReport
{
    /** Apply the same customer and activity visibility rules used by activity lists. */
    public static function visibleCustomers(Builder $customers, User $user): Builder
    {
        $customers->visibleTo($user);

        if (! $user->hasPermission('crm.activity.view.all')) {
            $customers->where('customers.assigned_user_id', $user->id);
        }

        return $customers;
    }

    public static function followUpsVisibleTo(User $user): Builder
    {
        return CustomerFollowUp::query()->whereHas(
            'customer',
            fn (Builder $customers) => self::visibleCustomers($customers, $user),
        );
    }

    public static function interactionsVisibleTo(User $user): Builder
    {
        return CustomerInteraction::query()->whereHas(
            'customer',
            fn (Builder $customers) => self::visibleCustomers($customers, $user),
        );
    }

    /**
     * Apply the canonical follow-up status predicates. All day boundaries are
     * calculated in Tehran and then compared against UTC timestamps.
     */
    public static function applyStatus(Builder $query, string $status, ?Carbon $now = null): Builder
    {
        $now ??= Carbon::now('UTC');
        $todayStart = $now->copy()->setTimezone(ActivityTime::TIMEZONE)->startOfDay();
        $tomorrow = $todayStart->copy()->addDay()->utc();
        $todayStart->utc();

        match ($status) {
            'today' => $query->whereNull('completed_at')->where('due_at', '>=', $todayStart)->where('due_at', '<', $tomorrow),
            'overdue' => $query->whereNull('completed_at')->where('due_at', '<', $now),
            'planned' => $query->whereNull('completed_at')->where('due_at', '>=', $tomorrow),
            'scheduled' => $query->whereNull('completed_at')->where('due_at', '>=', $now),
            'completed' => $query->whereNotNull('completed_at'),
            'open' => $query->whereNull('completed_at'),
            default => null,
        };

        return $query;
    }

    public static function eligibleSalesUsersQuery(): Builder
    {
        return User::query()->whereHas('roles.permissions', fn (Builder $permissions) => $permissions->whereIn('key', [
            'crm.activity.view.all', 'crm.activity.view.assigned',
        ]));
    }
}
