<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('crm.access')
            && ($user->hasPermission('crm.customers.view.all') || $user->hasPermission('crm.customers.view.assigned'));
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->viewAny($user)
            && ($user->hasPermission('crm.customers.view.all') || $customer->assigned_user_id === $user->id);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->view($user, $customer)
            && ($user->hasPermission('crm.customers.update.all')
                || ($user->hasPermission('crm.customers.update.assigned') && $customer->assigned_user_id === $user->id));
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('crm.access') && $user->hasPermission('crm.customers.create');
    }

    public function assign(User $user): bool
    {
        return $user->hasPermission('crm.access') && $user->hasPermission('crm.customers.assign');
    }

    public function manageCatalog(User $user): bool
    {
        return $user->hasPermission('crm.access') && $user->hasPermission('crm.customers.catalog.manage');
    }

    public function viewContact(User $user, Customer $customer): bool
    {
        return $this->view($user, $customer) && $user->hasPermission('crm.customers.fields.contact.view');
    }
}
