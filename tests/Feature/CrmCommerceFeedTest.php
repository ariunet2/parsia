<?php

namespace Tests\Feature;

use App\Crm\Reporting\CommerceImporter;
use App\Crm\Reporting\ImportCommerce;
use App\Crm\Reporting\JsonCommerceFeed;
use App\Models\AccountingSource;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class CrmCommerceFeedTest extends TestCase
{
    use RefreshDatabase;

    private AccountingSource $source;

    private Customer $one;

    private Customer $two;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = AccountingSource::create(['key' => 'crm-demo-commerce', 'name' => 'CRM commerce JSON fixture']);
        $this->one = Customer::create(['display_name' => 'مشتری یک']);
        $this->two = Customer::create(['display_name' => 'مشتری دو']);
        $this->one->accountingIdentities()->create(['accounting_source_id' => $this->source->id, 'external_id' => 'demo-001']);
        $this->two->accountingIdentities()->create(['accounting_source_id' => $this->source->id, 'external_id' => 'demo-002']);
    }

    public function test_feed_imports_products_documents_and_balances(): void
    {
        $feed = $this->feed([
            'products' => [
                ['code' => '101', 'name' => 'کابل', 'group_code' => 'کابل', 'group_name' => 'گروه کابل', 'unit' => 'حلقه', 'weight_kg' => 8],
            ],
            'suppliers' => [
                ['code' => 'SUP-01', 'name' => 'تأمین‌کنندهٔ شمال'],
            ],
            'sales' => [
                [
                    'external_id' => 'FS-1', 'number' => '1001', 'customer' => 'demo-001', 'agent' => null,
                    'invoiced_at' => '2026-12-04 11:00:00', 'document_type' => 'invoice', 'status' => 'final',
                    'lines' => [['line_no' => 1, 'product' => '101', 'quantity' => 10, 'unit_price' => 950000, 'discount_amount' => 500000, 'net_amount' => 9000000, 'cost_amount' => 6500000]],
                ],
            ],
            'purchases' => [
                [
                    'external_id' => 'FP-1', 'number' => '2001', 'supplier' => 'SUP-01',
                    'invoiced_at' => '2026-10-20 08:00:00', 'document_type' => 'invoice', 'status' => 'final',
                    'lines' => [['line_no' => 1, 'product' => '101', 'quantity' => 80, 'unit_price' => 620000, 'discount_amount' => 0, 'net_amount' => 49600000]],
                ],
            ],
            'balances' => [
                ['customer' => 'demo-001', 'amount' => 4500000, 'observed_at' => '2026-12-15 00:00:00'],
            ],
        ]);

        $counts = (new ImportCommerce(new CommerceImporter))->sync($feed, $this->source);

        $this->assertSame(['products' => 1, 'suppliers' => 1, 'sales' => 1, 'purchases' => 1, 'balances' => 1], $counts);
        $this->assertSame(1, DB::table('sales_invoices')->count());
        $this->assertSame((int) $this->one->id, (int) DB::table('sales_invoices')->value('customer_id'));
        $this->assertSame(1, DB::table('purchase_invoices')->count());
        $this->assertSame(1, DB::table('customer_account_balances')->count());
        $this->assertEquals(4500000, DB::table('customer_account_balances')->value('balance_amount'));
        $productId = DB::table('products')->where('accounting_source_id', $this->source->id)->where('code', '101')->value('id');
        $this->assertSame(8.0, (float) DB::table('products')->where('id', $productId)->value('weight_kg'));
    }

    public function test_rerunning_a_feed_replaces_documents_and_balances(): void
    {
        $payload = [
            'products' => [['code' => '101', 'name' => 'کابل']],
            'suppliers' => [['code' => 'SUP-01', 'name' => 'تأمین‌کننده']],
            'sales' => [[
                'external_id' => 'FS-1', 'customer' => 'demo-001', 'invoiced_at' => '2026-12-04 11:00:00',
                'lines' => [['line_no' => 1, 'product' => '101', 'quantity' => 10, 'unit_price' => 950000, 'net_amount' => 9000000]],
            ]],
            'purchases' => [],
            'balances' => [['customer' => 'demo-001', 'amount' => 100000, 'observed_at' => '2026-12-14 00:00:00']],
        ];
        $importer = new ImportCommerce(new CommerceImporter);

        $importer->sync($this->feed($payload), $this->source);
        $payload['sales'][0]['lines'][0]['net_amount'] = 8000000;
        $payload['balances'][0]['amount'] = 250000;
        $payload['balances'][0]['observed_at'] = '2026-12-15 00:00:00';
        $importer->sync($this->feed($payload), $this->source);

        $this->assertSame(1, DB::table('sales_invoices')->count());
        $this->assertEquals(8000000, DB::table('sales_invoice_lines')->value('net_amount'));
        $this->assertSame(1, DB::table('customer_account_balances')->count());
        $this->assertEquals(250000, DB::table('customer_account_balances')->value('balance_amount'));
        $this->assertSame('2026-12-15 00:00:00', substr((string) DB::table('customer_account_balances')->value('observed_at'), 0, 19));
    }

    public function test_sales_for_an_unknown_customer_identity_are_rejected(): void
    {
        $payload = [
            'products' => [['code' => '101', 'name' => 'کابل']],
            'suppliers' => [],
            'sales' => [[
                'external_id' => 'FS-1', 'customer' => 'demo-999', 'invoiced_at' => '2026-12-04 11:00:00',
                'lines' => [['line_no' => 1, 'product' => '101', 'quantity' => 1, 'unit_price' => 100, 'net_amount' => 100]],
            ]],
            'purchases' => [],
            'balances' => [],
        ];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('demo-999');
        (new ImportCommerce(new CommerceImporter))->sync($this->feed($payload), $this->source);
    }

    public function test_fixture_file_is_a_valid_feed(): void
    {
        $feed = new JsonCommerceFeed(resource_path('fixtures/crm/commerce.json'));

        $rows = $feed->fetch();
        $this->assertSame(['products', 'suppliers', 'sales', 'purchases', 'balances'], array_keys($rows));
        $this->assertNotSame([], $rows['products']);
        $this->assertNotSame([], $rows['sales']);
    }

    public function test_demo_commerce_command_imports_fixture(): void
    {
        $this->artisan('crm:demo')
            ->assertExitCode(0);
        $this->artisan('crm:demo-commerce')
            ->expectsOutputToContain('Imported 4 products, 3 suppliers, 12 sales documents, 6 purchase documents and 3 balances.')
            ->assertExitCode(0);

        $this->assertSame(12, DB::table('sales_invoices')->count());
        $this->assertSame(6, DB::table('purchase_invoices')->count());
        $this->assertSame(3, DB::table('customer_account_balances')->count());
        $agent = DB::table('users')->where('username', 'agent1')->value('id');
        $this->assertSame((int) $agent, (int) DB::table('sales_invoices')->where('external_id', 'FS-1405-0006')->value('assigned_user_id'));
    }

    /** @param array<string, list<array<string, mixed>>> $payload */
    private function feed(array $payload): JsonCommerceFeed
    {
        $path = tempnam(sys_get_temp_dir(), 'commerce-feed').'.json';
        file_put_contents($path, (string) json_encode($payload, JSON_UNESCAPED_UNICODE));

        return new JsonCommerceFeed($path);
    }
}
