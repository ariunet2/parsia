<?php

namespace App\Crm\Customers;

interface CustomerFeed
{
    /** @return list<array{external_id: string, display_name: string, city?: ?string, phone?: ?string, assigned_to?: ?string}> */
    public function fetch(): array;
}
