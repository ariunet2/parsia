<?php

namespace App\Http\Controllers\Crm;

use App\Http\Resources\Crm\CustomerResource;
use App\Crm\Reporting\CustomerPurchaseProfile;
use App\Models\Customer;
use App\Models\CustomerFollowUp;
use App\Models\CustomerInteraction;
use App\Models\CustomerProfileOption;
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

    public function show(Request $request, Customer $customer): View
    {
        Gate::authorize('view', $customer);
        $customer->load('assignedUser:id,name');
        $activity = null;
        if (Gate::allows('crm.activity.view', $customer)) {
            $interactions = CustomerInteraction::query()->where('customer_id', $customer->id)
                ->with(['user:id,name', 'followUp.assignedUser:id,name'])->orderByDesc('occurred_at')->orderByDesc('id')
                ->simplePaginate(10, ['*'], 'interactions_page');
            $followUps = CustomerFollowUp::query()->where('customer_id', $customer->id)->with('assignedUser:id,name')
                ->orderByRaw('CASE WHEN completed_at IS NULL THEN 0 ELSE 1 END')
                ->orderBy('due_at')->orderBy('id')->simplePaginate(10, ['*'], 'follow_ups_page');
            $followUps->getCollection()->each(function (CustomerFollowUp $item) use ($customer): void {
                $item->setRelation('customer', $customer);
                $item->setAttribute('can_complete', Gate::allows('complete', $item));
            });
            $canAssign = Gate::allows('crm.activity.assign', $customer);
            $activity = [
                'interactions' => $interactions,
                'followUps' => $followUps,
                'lastContact' => CustomerInteraction::query()->where('customer_id', $customer->id)->where('type', 'phone')->orderByDesc('occurred_at')->orderByDesc('id')->first(),
                'nextFollowUp' => CustomerFollowUp::query()->where('customer_id', $customer->id)->whereNull('completed_at')->orderBy('due_at')->orderBy('id')->first(),
                'latestInteraction' => CustomerInteraction::query()->where('customer_id', $customer->id)->orderByDesc('occurred_at')->orderByDesc('id')->first(),
                'assignees' => $canAssign ? app(CustomerActivityController::class)->eligibleAssignees($customer) : collect(),
                'canCreate' => Gate::allows('crm.activity.create', $customer),
                'canAssign' => $canAssign,
            ];
        }

        return view('crm.customer', [
            'customer' => $customer,
            'activity' => $activity,
            'profileOptions' => CustomerProfileOption::orderBy('name')->get()->groupBy('kind'),
            'notes' => $customer->notes()->with('author:id,name')->latest('id')->simplePaginate(10, ['*'], 'notes_page'),
            'purchase' => (new CustomerPurchaseProfile($request->user()))->build($customer),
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
