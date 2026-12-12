<?php

namespace App\Http\Resources\Crm;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'city' => $this->city,
            'assigned_to' => $this->assignedUser?->name,
            'url' => route('crm.customers.show', $this->id, absolute: false),
            'phone' => $this->when(Gate::allows('viewContact', $this->resource), $this->phone),
        ];
    }
}
