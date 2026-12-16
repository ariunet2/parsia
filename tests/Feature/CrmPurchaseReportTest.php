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

class CrmPurchaseReportTest extends TestCase
{
    use RefreshDatabase;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->viewer = $this->userWithRole('sales_manager');
        DB::table('permission_role')->insertOrIgnore([
            'role_id' => Role::where('key', 'sales_manager')->value('id'),
            'permission_id' => DB::table('permissions')->where('key', 'crm.sales.fields.purchase_cost.view')->value('id'),
        ]);
        DB::table('permission_role')->insertOrIgnore([
            'role_id' => Role::where('key', 'sales_manager')->value('id'),
            'permission_id' => DB::table('permissions')->where('key', 'crm.sales.fields.profit.view')->value('id'),
        ]);
        $this->viewer = $this->viewer->fresh();

        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $a = $source->products()->create(['code' => 'A', 'name' => 'کالا آ', 'group_code' => 'G1', 'group_name' => 'گروه ۱']);
        $b = $source->products()->create(['code' => 'B', 'name' => 'کالا ب', 'group_code' => 'G2', 'group_name' => 'گروه ۲']);
        $supplierId = DB::table('suppliers')->insertGetId(['accounting_source_id' => $source->id, 'code' => 'T1', 'name' => 'تأمین‌کنندهٔ یک']);
        $customer = Customer::create(['display_name' => 'مشتری یک']);

        $importer = new CommerceImporter;
        // خرید: آبان ۶۰ عدد ۴۰۰، آذر ۴۰ عدد ۵۰۰ و یک برگشت ۵ عدد.
        $importer->importPurchase($source->id, ['external_id' => 'P1', 'invoiced_at' => '2026-11-01 08:00:00', 'supplier_id' => $supplierId, 'lines' => [['line_no' => 1, 'product_id' => $a->id, 'quantity' => 60, 'unit_price' => 400000, 'net_amount' => 24000000]]]);
        $importer->importPurchase($source->id, ['external_id' => 'P2', 'invoiced_at' => '2026-12-01 08:00:00', 'supplier_id' => $supplierId, 'lines' => [['line_no' => 1, 'product_id' => $a->id, 'quantity' => 40, 'unit_price' => 500000, 'net_amount' => 20000000]]]);
        $importer->importPurchase($source->id, ['external_id' => 'P3', 'invoiced_at' => '2026-12-05 08:00:00', 'supplier_id' => $supplierId, 'document_type' => 'return', 'lines' => [['line_no' => 1, 'product_id' => $a->id, 'quantity' => -5, 'unit_price' => 500000, 'net_amount' => -2500000]]]);
        $importer->importPurchase($source->id, ['external_id' => 'P4', 'invoiced_at' => '2026-12-06 08:00:00', 'supplier_id' => $supplierId, 'lines' => [['line_no' => 1, 'product_id' => $b->id, 'quantity' => 10, 'unit_price' => 300000, 'net_amount' => 3000000]]]);
        // فروش برای مقایسهٔ خرید و فروش و سودآوری.
        $importer->importSales($source->id, ['external_id' => 'S1', 'invoiced_at' => '2026-12-08 10:00:00', 'customer_id' => $customer->id, 'lines' => [['line_no' => 1, 'product_id' => $a->id, 'quantity' => 50, 'unit_price' => 600000, 'net_amount' => 30000000, 'cost_amount' => 22000000]]]);
    }

    public function test_summary_and_supplier_breakdown_with_period_change(): void
    {
        $this->actingAs($this->viewer);

        $this->getJson(route('crm.bi.reports.purchase', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonPath('view', 'summary')
            ->assertJsonPath('current.net_purchase', 20500000)
            ->assertJsonPath('current.return_amount', 2500000)
            ->assertJsonPath('current.avg_unit_price', 455555.56)
            ->assertJsonPath('change.net_purchase.amount', -3500000);

        $this->getJson(route('crm.bi.reports.purchase', ['view' => 'breakdown', 'dimension' => 'supplier', 'from' => '2026-12-01', 'to' => '2026-12-31', 'compare' => '1']))
            ->assertOk()
            ->assertJsonPath('rows.0.label', 'تأمین‌کنندهٔ یک')
            ->assertJsonPath('rows.0.net_purchase', 20500000)
            ->assertJsonPath('rows.0.share_percent', 100)
            ->assertJsonPath('rows.0.previous_net_purchase', 24000000);
    }

    public function test_price_trend_and_product_price_trends(): void
    {
        $this->actingAs($this->viewer);

        $this->getJson(route('crm.bi.reports.purchase', ['view' => 'price-trend', 'granularity' => 'month', 'from' => '2026-11-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonCount(2, 'rows')
            ->assertJsonPath('rows.0.label', 'آبان 1405')
            ->assertJsonPath('rows.0.avg_unit_price', 400000)
            ->assertJsonPath('rows.1.avg_unit_price', 455555.56);

        $this->getJson(route('crm.bi.reports.purchase', ['view' => 'product-price-trends', 'from' => '2026-11-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonPath('rows.0.label', 'کالا آ')
            ->assertJsonCount(2, 'rows.0.months');
    }

    public function test_versus_sales_and_profitability(): void
    {
        $this->actingAs($this->viewer);

        $this->getJson(route('crm.bi.reports.purchase', ['view' => 'versus-sales', 'from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonPath('rows.0.label', 'کالا آ')
            ->assertJsonPath('rows.0.net_purchase', 17500000)
            ->assertJsonPath('rows.0.net_sales', 30000000)
            ->assertJsonPath('rows.0.sales_minus_purchase', 12500000);

        $this->getJson(route('crm.bi.reports.purchase', ['view' => 'profitability', 'dimension' => 'product', 'from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonPath('rows.0.gross_profit', 8000000)
            ->assertJsonPath('rows.0.margin_percent', 26.67);
    }

    public function test_purchase_report_requires_the_purchase_cost_permission(): void
    {
        $permissionId = DB::table('permissions')->where('key', 'crm.sales.fields.purchase_cost.view')->value('id');
        DB::table('permission_role')
            ->where('role_id', Role::where('key', 'sales_manager')->value('id'))
            ->where('permission_id', $permissionId)->delete();
        $managerWithoutCost = $this->userWithRole('sales_manager');

        $this->actingAs($managerWithoutCost)
            ->getJson(route('crm.bi.reports.purchase', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertForbidden();

        $this->actingAs($managerWithoutCost)
            ->getJson(route('crm.bi.reports.purchase', ['view' => 'profitability', 'from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertForbidden();
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
