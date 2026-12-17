<?php

namespace App\Policies;

use App\Models\CustomReport;
use App\Models\User;

class CustomReportPolicy
{
    public function view(User $user, CustomReport $report): bool
    {
        return $report->user_id === $user->id
            || $report->is_shared
            || $report->shares()->where('user_id', $user->id)->exists();
    }

    public function update(User $user, CustomReport $report): bool
    {
        return $report->user_id === $user->id
            || $report->shares()->where('user_id', $user->id)->where('permission', 'edit')->exists();
    }

    public function delete(User $user, CustomReport $report): bool
    {
        return $report->user_id === $user->id;
    }
}
