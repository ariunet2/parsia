<?php

namespace App\Crm\Customers;

use Illuminate\Support\Facades\Validator;

final readonly class JsonCustomerFeed implements CustomerFeed
{
    public function __construct(private string $path) {}

    public function fetch(): array
    {
        $rows = json_decode(file_get_contents($this->path), true, flags: JSON_THROW_ON_ERROR);

        return Validator::make(['customers' => $rows], [
            'customers' => ['present', 'array', 'list'],
            'customers.*' => ['required', 'array:external_id,display_name,city,phone,assigned_to'],
            'customers.*.external_id' => ['required', 'string', 'max:128', 'distinct:strict'],
            'customers.*.display_name' => ['required', 'string', 'max:255'],
            'customers.*.city' => ['nullable', 'string', 'max:255'],
            'customers.*.phone' => ['nullable', 'string', 'max:40'],
            'customers.*.assigned_to' => ['nullable', 'string', 'max:64'],
        ])->validate()['customers'];
    }
}
