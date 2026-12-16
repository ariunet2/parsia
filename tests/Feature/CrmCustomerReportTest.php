<?php

namespace Tests\Feature;

use App\Crm\Reporting\CommerceImporter;
use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmCustomerReportTest extends TestCase
{
    use RefreshDatabase;

    private Customer $loyal;

    private Customer $declining;

    private Customer $newcomer;

    private Customer $lost;

    protected function setUp(): void
    {
        parent::setUp();

        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $a = $source->products()->create(['code' => 'A', 'name' => 'کالا آ', 'group_code' => 'G1', 'group_name' => 'گروه ۱']);
        $b = $source->products()->create(['code' => 'B', 'name' => 'کالا ب', 'group_code' => 'G1', 'group_name' => 'گروه ۱']);
        $this->loyal = Customer::create(['display_name' => 'مشتری وفادار']);
        $this->declining = Customer::create(['display_name' => 'مشتری کاهشی']);
        $this->newcomer = Customer::create(['display_name' => 'مشتری جدید']);
        $this->lost = Customer::create(['display_name' => 'مشتری بدون خرید']);

        $importer = new CommerceImporter;
        $line = fn ($n, $product, $net, $cost = null) => ['line_no' => $n, 'product_id' => $product->id, 'quantity' => 1, 'unit_price' => $net, 'discount_amount' => 0, 'net_amount' => $net] + ($cost !== null ? ['cost_amount' => $cost] : []);
        // دورهٔ قبل (نیمهٔ اول آبان): وفادار ۱۰، کاهشی ۲۰.
        $importer->importSales($source->id, ['external_id' => 'L0', 'invoiced_at' => '2026-11-02 10:00:00', 'customer_id' => $this->loyal->id, 'lines' => [$line(1, $a, 10000000)]]);
        $importer->importSales($source->id, ['external_id' => 'D0', 'invoiced_at' => '2026-11-03 10:00:00', 'customer_id' => $this->declining->id, 'lines' => [$line(1, $a, 20000000)]]);
        // دورهٔ جاری (دسامبر): وفادار ۲۰ در سه فاکتور، کاهشی ۵، تازه‌وارد ۸.
        $importer->importSales($source->id, ['external_id' => 'L1', 'invoiced_at' => '2026-12-02 10:00:00', 'customer_id' => $this->loyal->id, 'lines' => [$line(1, $a, 6000000, 4000000), $line(2, $b, 4000000, 2400000)]]);
        $importer->importSales($source->id, ['external_id' => 'L2', 'invoiced_at' => '2026-12-06 10:00:00', 'customer_id' => $this->loyal->id, 'lines' => [$line(1, $a, 5000000, 3000000)]]);
        $importer->importSales($source->id, ['external_id' => 'L3', 'invoiced_at' => '2026-12-12 10:00:00', 'customer_id' => $this->loyal->id, 'lines' => [$line(1, $b, 5000000, 4000000)]]);
        $importer->importSales($source->id, ['external_id' => 'D1', 'invoiced_at' => '2026-12-04 10:00:00', 'customer_id' => $this->declining->id, 'lines' => [$line(1, $a, 5000000)]]);
        $importer->importSales($source->id, ['external_id' => 'N1', 'invoiced_at' => '2026-12-08 10:00:00', 'customer_id' => $this->newcomer->id, 'lines' => [$line(1, $a, 8000000)]]);
        // مشتری بدون خرید فقط در دورهٔ قبل خریده است.
        $importer->importSales($source->id, ['external_id' => 'X1', 'invoiced_at' => '2026-11-20 10:00:00', 'customer_id' => $this->lost->id, 'lines' => [$line(1, $a, 1000000)]]);
    }

    public function test_rows_carry_metrics_movement_new_and_returning_flags(): void
    {
        $response = $this->actingAs($this->userWithRole('sales_manager'))
            ->getJson(route('crm.bi.reports.customers', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonCount(4, 'rows');

        $rows = collect($response->json('rows'))->keyBy('label');
        $loyal = $rows['مشتری وفادار'];
        $this->assertEquals(20000000, $loyal['net_sales']);
        $this->assertSame(3, $loyal['invoice_count']);
        $this->assertEquals(6666666.67, $loyal['average_order_value']);
        $this->assertSame(2, $loyal['distinct_products']);
        $this->assertEquals(5.0, $loyal['interval_days']);
        $this->assertSame('increasing', $loyal['movement']);
        $this->assertEquals(10000000, $loyal['change']['amount']);
        $this->assertFalse($loyal['is_new']);
        $this->assertFalse($loyal['is_returning']);

        $this->assertSame('decreasing', $rows['مشتری کاهشی']['movement']);
        $this->assertSame('new', $rows['مشتری جدید']['movement']);
        $this->assertTrue($rows['مشتری جدید']['is_new']);
        $this->assertSame('no_purchase', $rows['مشتری بدون خرید']['movement']);
        $this->assertEquals(41, $rows['مشتری بدون خرید']['days_since_last_purchase']);
    }

    public function test_top_movement_no_purchase_and_pareto_views(): void
    {
        $this->actingAs($this->userWithRole('sales_manager'));

        $this->getJson(route('crm.bi.reports.customers', ['view' => 'top', 'from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonCount(3, 'rows')
            ->assertJsonPath('rows.0.label', 'مشتری وفادار');

        $this->getJson(route('crm.bi.reports.customers', ['view' => 'movement', 'direction' => 'decreasing', 'from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.label', 'مشتری کاهشی');

        $this->getJson(route('crm.bi.reports.customers', ['view' => 'no-purchase', 'from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.label', 'مشتری بدون خرید');

        $pareto = $this->getJson(route('crm.bi.reports.customers', ['view' => 'pareto', 'from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonCount(3, 'rows')
            ->json('rows');
        $this->assertSame(1, $pareto[0]['rank']);
        $this->assertEquals(60.6, $pareto[0]['cumulative_share_percent']);
        $this->assertTrue($pareto[0]['in_first_80_percent']);
        $this->assertSame(3, $pareto[2]['rank']);
        $this->assertFalse($pareto[2]['in_first_80_percent']);
    }

    public function test_profit_metric_appears_only_with_the_profit_permission(): void
    {
        $manager = $this->userWithRole('sales_manager');
        DB::table('permission_role')->insertOrIgnore([
            'role_id' => Role::where('key', 'sales_manager')->value('id'),
            'permission_id' => DB::table('permissions')->where('key', 'crm.sales.fields.profit.view')->value('id'),
        ]);

        $this->actingAs($manager->fresh())
            ->getJson(route('crm.bi.reports.customers', ['view' => 'top', 'metric' => 'gross_profit', 'from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonPath('rows.0.label', 'مشتری وفادار')
            ->assertJsonPath('rows.0.gross_profit', 6600000);

        $response = $this->actingAs($this->userWithRole('executive'))
            ->getJson(route('crm.bi.reports.customers', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk();
        $this->assertArrayNotHasKey('gross_profit', $response->json('rows.0'));
    }

    public function test_agent_only_sees_own_customers(): void
    {
        $agent = $this->userWithRole('sales_agent');
        $this->loyal->forceFill(['assigned_user_id' => $agent->id])->save();
        $this->declining->forceFill(['assigned_user_id' => $agent->id])->save();

        $this->actingAs($agent)
            ->getJson(route('crm.bi.reports.customers', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonCount(2, 'rows');
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
