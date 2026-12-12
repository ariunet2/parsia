<?php

namespace App\Http\Controllers\Crm;

use App\Http\Resources\Crm\CustomerResource;
use App\Models\Customer;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CustomerController
{
    public function index(Request $request): View
    {
        return view('crm.customers', ['customers' => $this->customers($request)]);
    }

    public function show(Customer $customer): View
    {
        Gate::authorize('view', $customer);

        return view('crm.customer', [
            'customer' => $customer->load('assignedUser:id,name'),
        ]);
    }

    public function apiIndex(Request $request): AnonymousResourceCollection
    {
        return CustomerResource::collection($this->customers($request));
    }

    public function apiShow(Customer $customer): CustomerResource
    {
        Gate::authorize('view', $customer);

        return new CustomerResource($customer->load('assignedUser:id,name'));
    }

    private function customers(Request $request): Paginator
    {
        Gate::authorize('viewAny', Customer::class);

        return Customer::visibleTo($request->user())
            ->with('assignedUser:id,name')
            ->orderBy('display_name')
            ->orderBy('id')
            ->simplePaginate(20);
    }
}
