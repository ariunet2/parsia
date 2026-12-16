<?php

namespace Tests\Feature;

use App\Crm\Reporting\CommerceImporter;
use App\Crm\Reporting\ReportFilter;
use App\Crm\Reporting\SalesReport;
use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmSalesReportTest extends TestCase
{
    use RefreshDatabase;

    private int $sourceId;

    private User $agent;

    public function test_summary_separates_invoices_returns_discount_weight_and_profit(): void
    {
        $this->seedSales();
        $summary = (new SalesReport($this->manager(true)))->summary($this->range());

        $this->assertEquals([
            'invoice_amount' => 1700000, 'return_amount' => 500000, 'discount_amount' => 100000,
            'net_sales' => 1200000, 'invoice_count' => 2, 'quantity' => 3, 'weight_kg' => 4,
            'gross_profit' => 300000, 'margin_percent' => 33.33,
        ], $summary['current']);
        $this->assertEquals(1000000, $summary['previous']['net_sales']);
        $this->assertEquals(['amount' => 200000, 'percent' => 20.0], $summary['change']['net_sales']);
    }

    public function test_profit_is_hidden_without_the_profit_permission(): void
    {
        $this->seedSales();
        $totals = (new SalesReport($this->manager(false)))->totals($this->range());

        $this->assertArrayNotHasKey('gross_profit', $totals);
        $this->assertArrayNotHasKey('margin_percent', $totals);
        $this->assertEquals(1200000, $totals['net_sales']);
    }

    public function test_series_groups_by_tehran_day_and_jalali_month(): void
    {
        $this->seedSales();
        $report = new SalesReport($this->manager(true));

        $days = $report->series($this->range(), 'day');
        $this->assertSame(['1405/09/10', '1405/09/14', '1405/09/15'], array_column($days, 'label'));
        $this->assertEquals([1200000, 500000, -500000], array_column($days, 'net_sales'));

        $months = $report->series($this->range(), 'month');
        $this->assertCount(1, $months);
        $this->assertSame('آذر 1405', $months[0]['label']);
        $this->assertEquals(1200000, $months[0]['net_sales']);

        $years = $report->series($this->range(), 'year');
        $this->assertSame('1405', $years[0]['label']);
    }

    public function test_breakdowns_include_share_and_period_comparison(): void
    {
        $this->seedSales();
        $report = new SalesReport($this->manager(true));

        $groups = $report->breakdown($this->range(), 'product_group');
        $this->assertSame(['گروه ۱', 'گروه ۲'], array_column($groups, 'label'));
        $this->assertEquals([900000, 300000], array_column($groups, 'net_sales'));
        $this->assertEquals([75.0, 25.0], array_column($groups, 'share_percent'));

        $regions = $report->breakdown($this->range(), 'region', 10, true);
        $this->assertSame(['R1', 'R2'], array_column($regions, 'label'));
        $this->assertEquals(700000, $regions[0]['net_sales']);
        $this->assertEquals(1000000, $regions[0]['previous_net_sales']);
        $this->assertEquals(-30.0, $regions[0]['change']['percent']);

        $agents = $report->breakdown($this->range(), 'agent');
        $this->assertSame($this->agent->name, $agents[0]['label']);
        $this->assertEquals(700000, $agents[0]['net_sales']);
    }

    public function test_an_agent_only_sees_own_customers_and_unknown_dimensions_fail(): void
    {
        $this->seedSales();
        $report = new SalesReport($this->agent);

        $this->assertEquals(700000, $report->totals($this->range())['net_sales']);
        $this->assertCount(1, $report->breakdown($this->range(), 'customer'));

        $this->expectException(\InvalidArgumentException::class);
        $report->breakdown($this->range(), 'nonsense');
    }

    private function range(): ReportFilter
    {
        return ReportFilter::fromArray(['from' => '2026-12-01', 'to' => '2026-12-10']);
    }

    private function manager(bool $profit): User
    {
        $user = $this->userWithRole('sales_manager');
        $permissionId = DB::table('permissions')->where('key', 'crm.sales.fields.profit.view')->value('id');
        $roleId = Role::where('key', 'sales_manager')->value('id');
        $row = ['role_id' => $roleId, 'permission_id' => $permissionId];
        $profit ? DB::table('permission_role')->insertOrIgnore($row) : DB::table('permission_role')->where($row)->delete();

        return $user->fresh();
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }

    private function seedSales(): void
    {
        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $this->sourceId = $source->id;
        $this->agent = $this->userWithRole('sales_agent');
        $a = $source->products()->create(['code' => 'A', 'name' => 'A', 'group_code' => 'G1', 'group_name' => 'گروه ۱']);
        $b = $source->products()->create(['code' => 'B', 'name' => 'B', 'group_code' => 'G2', 'group_name' => 'گروه ۲']);
        DB::table('products')->where('id', $a->id)->update(['weight_kg' => 2]);
        $one = Customer::create(['display_name' => 'مشتری یک', 'assigned_user_id' => $this->agent->id]);
        $two = Customer::create(['display_name' => 'مشتری دو']);
        DB::table('customers')->where('id', $one->id)->update(['region' => 'R1']);
        DB::table('customers')->where('id', $two->id)->update(['region' => 'R2']);

        $line = fn (int $n, $product, $qty, $price, $net, $discount = 0, $cost = null) => [
            'line_no' => $n, 'product_id' => $product->id, 'quantity' => $qty, 'unit_price' => $price,
            'discount_amount' => $discount, 'net_amount' => $net, 'cost_amount' => $cost,
        ];
        $importer = new CommerceImporter;
        $import = fn (string $id, $customer, string $at, array $lines, array $extra = []) => $importer->importSales($this->sourceId, $extra + [
            'external_id' => $id, 'invoiced_at' => $at, 'customer_id' => $customer->id, 'lines' => $lines,
        ]);

        $import('S1', $one, '2026-12-01 10:00:00', [$line(1, $a, 2, 500000, 900000, 100000, 600000), $line(2, $b, 1, 300000, 300000)]);
        $import('S2', $two, '2026-12-05 10:00:00', [$line(1, $a, 1, 500000, 500000, 0, 300000)]);
        $import('R1', $one, '2026-12-06 10:00:00', [$line(1, $a, -1, 500000, -500000, 0, -300000)], ['document_type' => 'return']);
        $import('X1', $two, '2026-12-03 10:00:00', [$line(1, $a, 9, 500000, 4500000)], ['status' => 'cancelled']);
        $import('S0', $one, '2026-11-25 10:00:00', [$line(1, $b, 1, 1000000, 1000000)]);
    }
}
