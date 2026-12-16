<?php

namespace Tests\Feature;

use App\Crm\Reporting\CommerceImporter;
use App\Models\AccountingSource;
use App\Models\Customer;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class CrmCommerceDataTest extends TestCase
{
    use RefreshDatabase;

    private function sales(int $customerId, int $productId, array $override = []): array
    {
        return $override + [
            'external_id' => 'S-1',
            'invoiced_at' => '2026-12-01 10:00:00',
            'customer_id' => $customerId,
            'lines' => [
                ['line_no' => 1, 'product_id' => $productId, 'quantity' => '2', 'unit_price' => '500000', 'discount_amount' => '0', 'net_amount' => '1000000', 'cost_amount' => '700000'],
            ],
        ];
    }

    public function test_sales_document_is_replaced_as_a_whole_on_reimport(): void
    {
        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $customer = Customer::create(['display_name' => 'مشتری']);
        $product = $source->products()->create(['code' => '001', 'name' => 'کالا']);
        $importer = new CommerceImporter;

        $id = $importer->importSales($source->id, $this->sales($customer->id, $product->id));
        $again = $importer->importSales($source->id, $this->sales($customer->id, $product->id, [
            'lines' => [['line_no' => 1, 'product_id' => $product->id, 'quantity' => '3', 'unit_price' => '500000', 'net_amount' => '1500000']],
        ]));

        $this->assertSame($id, $again);
        $this->assertSame(1, DB::table('sales_invoices')->count());
        $this->assertSame(1, DB::table('sales_invoice_lines')->count());
        $this->assertEquals(1500000, DB::table('sales_invoice_lines')->value('net_amount'));
        $this->assertNull(DB::table('sales_invoice_lines')->value('cost_amount'));
    }

    public function test_return_documents_must_not_carry_positive_amounts(): void
    {
        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $customer = Customer::create(['display_name' => 'مشتری']);
        $product = $source->products()->create(['code' => '001', 'name' => 'کالا']);
        $importer = new CommerceImporter;

        $importer->importSales($source->id, $this->sales($customer->id, $product->id, [
            'external_id' => 'R-1',
            'document_type' => 'return',
            'lines' => [['line_no' => 1, 'product_id' => $product->id, 'quantity' => '-1', 'unit_price' => '500000', 'net_amount' => '-500000']],
        ]));
        $this->assertEquals(-500000, DB::table('sales_invoice_lines')->value('net_amount'));

        $this->expectException(InvalidArgumentException::class);
        $importer->importSales($source->id, $this->sales($customer->id, $product->id, ['external_id' => 'R-2', 'document_type' => 'return']));
    }

    public function test_lines_must_use_products_of_the_same_source(): void
    {
        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $other = AccountingSource::create(['key' => 'other', 'name' => 'Other']);
        $customer = Customer::create(['display_name' => 'مشتری']);
        $foreignProduct = $other->products()->create(['code' => '001', 'name' => 'کالا']);

        $this->expectException(QueryException::class);
        (new CommerceImporter)->importSales($source->id, $this->sales($customer->id, $foreignProduct->id));
    }

    public function test_purchase_document_is_stored_for_a_supplier(): void
    {
        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $product = $source->products()->create(['code' => '001', 'name' => 'کالا']);
        $supplierId = DB::table('suppliers')->insertGetId(['accounting_source_id' => $source->id, 'code' => 'T1', 'name' => 'تأمین‌کننده']);

        $id = (new CommerceImporter)->importPurchase($source->id, [
            'external_id' => 'P-1',
            'invoiced_at' => '2026-12-02 08:00:00',
            'supplier_id' => $supplierId,
            'lines' => [['line_no' => 1, 'product_id' => $product->id, 'quantity' => '10', 'unit_price' => '300000', 'net_amount' => '3000000']],
        ]);

        $this->assertSame($id, (int) DB::table('purchase_invoices')->value('id'));
        $this->assertSame(1, DB::table('purchase_invoice_lines')->where('purchase_invoice_id', $id)->count());
    }

    public function test_customer_balance_is_upserted_per_source_and_customer(): void
    {
        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $customer = Customer::create(['display_name' => 'مشتری']);
        $importer = new CommerceImporter;

        $importer->importCustomerBalance($source->id, $customer->id, 120000, '2026-12-01 00:00:00');
        $importer->importCustomerBalance($source->id, $customer->id, -45000, '2026-12-10 00:00:00');

        $this->assertSame(1, DB::table('customer_account_balances')->count());
        $this->assertEquals(-45000, DB::table('customer_account_balances')->value('balance_amount'));
        $this->assertSame('2026-12-10 00:00:00', substr((string) DB::table('customer_account_balances')->value('observed_at'), 0, 19));

        $this->expectException(InvalidArgumentException::class);
        $importer->importCustomerBalance($source->id, $customer->id, NAN, '2026-12-11 00:00:00');
    }
}
