<?php

namespace Tests\Feature;

use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\InventoryBalance;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SharedDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_external_customer_ids_are_scoped_to_the_accounting_source(): void
    {
        $first = AccountingSource::create(['key' => 'almas-first', 'name' => 'First source']);
        $second = AccountingSource::create(['key' => 'almas-second', 'name' => 'Second source']);
        $customer = Customer::create(['display_name' => 'First customer']);
        $otherCustomer = Customer::create(['display_name' => 'Second customer']);

        $customer->accountingIdentities()->create(['accounting_source_id' => $first->id, 'external_id' => '00001']);
        $otherCustomer->accountingIdentities()->create(['accounting_source_id' => $second->id, 'external_id' => '00001']);

        $this->assertSame($customer->id, $first->accountingIdentities()->where('external_id', '00001')->firstOrFail()->customer->id);
        $this->assertSame($otherCustomer->id, $second->accountingIdentities()->where('external_id', '00001')->firstOrFail()->customer->id);

        $this->expectException(QueryException::class);
        $otherCustomer->accountingIdentities()->create(['accounting_source_id' => $first->id, 'external_id' => '00001']);
    }

    public function test_inventory_balances_enforce_the_product_warehouse_and_source(): void
    {
        $source = AccountingSource::create(['key' => 'almas-first', 'name' => 'First source']);
        $other = AccountingSource::create(['key' => 'almas-second', 'name' => 'Second source']);
        $product = $source->products()->create(['code' => '001001', 'name' => 'Product']);
        $warehouse = $source->warehouses()->create(['code' => '001']);
        $foreignWarehouse = $other->warehouses()->create(['code' => '001']);

        $attributes = [
            'accounting_source_id' => $source->id,
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => '-2.375',
            'consignment_quantity' => null,
            'observed_at' => now(),
        ];

        $balance = InventoryBalance::create($attributes)->fresh();

        $this->assertSame('-2.375', $balance->quantity);
        $this->assertNull($balance->consignment_quantity);
        $this->assertSame('001001', $balance->product->code);
        $this->assertSame('001', $balance->warehouse->code);

        $this->expectException(QueryException::class);
        InventoryBalance::create(array_replace($attributes, ['warehouse_id' => $foreignWarehouse->id]));
    }
}
