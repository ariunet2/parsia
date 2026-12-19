<?php

namespace App\Http\Controllers\Crm;

use App\Models\CrmReportNotice;
use App\Models\CustomerFollowUp;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FollowUpNotificationController
{
    public function index(Request $request): View
    {
        $user = $request->user();
        
        // Allow access if user has basic CRM access
        abort_unless($user->hasPermission('crm.access'), 403);

        $status = $this->validStatus($request->query('status'));
        $query = $this->accessibleNotifications($user)->with(['followUp.customer']);

        if ($status === 'unread') {
            $query->whereNull('read_at');
        } elseif ($status === 'read') {
            $query->whereNotNull('read_at');
        }

        $notifications = $query
            ->latest('notified_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $reportNotices = CrmReportNotice::query()
            ->where('user_id', $user->id)
            ->latest('notified_at')
            ->limit(20)
            ->get();

        return view('crm.notifications', compact('notifications', 'status', 'reportNotices'));
    }

    public function update(Request $request, CrmFollowUpNotification $notification): RedirectResponse
    {
        $user = $request->user();
        
        // Allow access if user has basic CRM access
        abort_unless($user->hasPermission('crm.access'), 403);

        $notificationId = $notification->getKey();
        abort_unless($this->accessibleNotifications($user)->whereKey($notificationId)->exists(), 404);

        $data = $request->validate([
            'read' => ['required', Rule::in([0, 1, '0', '1'])],
            'status' => ['nullable', 'string', Rule::in(['all', 'unread', 'read'])],
        ], [
            'read.required' => 'وضعیت اعلان الزامی است.',
            'read.in' => 'وضعیت اعلان معتبر نیست.',
            'status.in' => 'فیلتر اعلان معتبر نیست.',
        ]);

        $query = $this->accessibleNotifications($user)->whereKey($notificationId);

        if ((int) $data['read'] === 1) {
            $query->whereNull('read_at')->update(['read_at' => now('UTC')]);
        } else {
            $query->whereNotNull('read_at')->update(['read_at' => null]);
        }

        $status = $this->validStatus($data['status'] ?? $request->query('status'));

        return redirect()->route('crm.notifications.index', ['status' => $status])->with('status', 'وضعیت اعلان به‌روز شد.');
    }

    private function accessibleNotifications(User $user): Builder
    {
        $requiresAssignedCustomer = ! $user->hasPermission('crm.customers.view.all')
            || ! $user->hasPermission('crm.activity.view.all');

        return CrmFollowUpNotification::query()
            ->where('user_id', $user->id)
            ->whereHas('followUp', function (Builder $followUp) use ($user, $requiresAssignedCustomer): void {
                $followUp->where('assigned_user_id', $user->id)
                    ->whereHas('customer', function (Builder $customer) use ($user, $requiresAssignedCustomer): void {
                        if ($requiresAssignedCustomer) {
                            $customer->where('assigned_user_id', $user->id);
                        }
                    });
            });
    }

    private function validStatus(mixed $status): string
    {
        return is_string($status) && in_array($status, ['all', 'unread', 'read'], true) ? $status : 'all';
    }
}
