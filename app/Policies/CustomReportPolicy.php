<?php

namespace App\Policies;

use App\Crm\Reporting\ReportAccess;
use App\Models\CustomReport;
use App\Models\User;

class CustomReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->disabled_at === null && ReportAccess::canView($user);
    }

    public function view(User $user, CustomReport $report): bool
    {
        return $this->viewAny($user)
            && ($this->owns($user, $report) || $report->shares()->where('user_id', $user->id)
                ->whereIn('permission', ['view', 'edit'])->exists());
    }

    public function update(User $user, CustomReport $report): bool
    {
        return $this->viewAny($user)
            && ($this->owns($user, $report)
                || $report->shares()->where('user_id', $user->id)->where('permission', 'edit')->exists());
    }

    public function delete(User $user, CustomReport $report): bool
    {
        return $this->viewAny($user) && $this->owns($user, $report);
    }

    public function share(User $user, CustomReport $report): bool
    {
        return $this->delete($user, $report);
    }

    private function owns(User $user, CustomReport $report): bool
    {
        return (int) $report->user_id === (int) $user->id;
    }
}
