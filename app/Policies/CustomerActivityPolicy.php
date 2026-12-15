<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\CustomerFollowUp;
use App\Models\User;

class CustomerActivityPolicy
{
    public function view(User $user, Customer $customer): bool
    {
        return $this->visibleCustomer($user, $customer)
            && ($user->hasPermission('crm.activity.view.all')
                || ($user->hasPermission('crm.activity.view.assigned') && (int) $customer->assigned_user_id === (int) $user->id));
    }

    public function create(User $user, Customer $customer): bool
    {
        return $this->visibleCustomer($user, $customer)
            && ($user->hasPermission('crm.activity.create.all')
                || ($user->hasPermission('crm.activity.create.assigned') && (int) $customer->assigned_user_id === (int) $user->id));
    }

    public function assign(User $user, Customer $customer): bool
    {
        return $this->create($user, $customer) && $user->hasPermission('crm.activity.assign');
    }

    public function complete(User $user, CustomerFollowUp $followUp): bool
    {
        $customer = $followUp->customer;

        return $customer !== null
            && $this->visibleCustomer($user, $customer)
            && ($user->hasPermission('crm.activity.complete.all')
                || ($user->hasPermission('crm.activity.complete.assigned')
                    && (int) $customer->assigned_user_id === (int) $user->id
                    && (int) $followUp->assigned_user_id === (int) $user->id));
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('crm.access')
            && ($user->hasPermission('crm.activity.view.all') || $user->hasPermission('crm.activity.view.assigned'))
            && ($user->hasPermission('crm.customers.view.all') || $user->hasPermission('crm.customers.view.assigned'));
    }

    private function visibleCustomer(User $user, Customer $customer): bool
    {
        return $user->hasPermission('crm.access')
            && ($user->hasPermission('crm.customers.view.all')
                || ($user->hasPermission('crm.customers.view.assigned') && $customer->assigned_user_id === $user->id));
    }
}
