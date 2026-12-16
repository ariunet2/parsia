<?php

namespace Tests\Feature;

use App\Crm\Reporting\CommerceImporter;
use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmBiReportApiTest extends TestCase
{
    use RefreshDatabase;

    private Customer $one;

    private Customer $two;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $product = $source->products()->create(['code' => '101', 'name' => 'کابل', 'group_code' => 'G1', 'group_name' => 'گروه ۱']);
        $this->agent = $this->userWithRole('sales_agent');
        $this->one = Customer::create(['display_name' => 'مشتری یک', 'assigned_user_id' => $this->agent->id]);
        $this->two = Customer::create(['display_name' => 'مشتری دو']);

        $importer = new CommerceImporter;
        $line = ['line_no' => 1, 'product_id' => $product->id, 'quantity' => 2, 'unit_price' => 500000, 'discount_amount' => 0, 'net_amount' => 1000000, 'cost_amount' => 700000];
        $importer->importSales($source->id, ['external_id' => 'S1', 'invoiced_at' => '2026-12-01 10:00:00', 'customer_id' => $this->one->id, 'assigned_user_id' => $this->agent->id, 'lines' => [$line]]);
        $importer->importSales($source->id, ['external_id' => 'S2', 'invoiced_at' => '2026-12-05 10:00:00', 'customer_id' => $this->two->id, 'lines' => [$line]]);
    }

    public function test_sales_summary_series_and_breakdown_are_served_as_json(): void
    {
        $manager = $this->userWithRole('sales_manager');

        $this->actingAs($manager)->getJson(route('crm.bi.reports.sales', ['from' => '2026-12-01', 'to' => '2026-12-10']))
            ->assertOk()
            ->assertJsonPath('view', 'summary')
            ->assertJsonPath('current.net_sales', 2000000)
            ->assertJsonPath('change.net_sales.amount', 2000000)
            ->assertJsonStructure(['range' => ['from', 'to'], 'current', 'previous', 'change']);

        $this->actingAs($manager)->getJson(route('crm.bi.reports.sales', ['view' => 'series', 'granularity' => 'day', 'from' => '2026-12-01', 'to' => '2026-12-10']))
            ->assertOk()
            ->assertJsonCount(2, 'rows');

        $this->actingAs($manager)->getJson(route('crm.bi.reports.sales', ['view' => 'breakdown', 'dimension' => 'customer', 'from' => '2026-12-01', 'to' => '2026-12-10']))
            ->assertOk()
            ->assertJsonPath('rows.0.label', 'مشتری یک')
            ->assertJsonPath('rows.0.share_percent', 50);
    }

    public function test_an_agent_only_sees_own_customers_through_the_api(): void
    {
        $this->actingAs($this->agent)
            ->getJson(route('crm.bi.reports.sales', ['from' => '2026-12-01', 'to' => '2026-12-10']))
            ->assertOk()
            ->assertJsonPath('current.net_sales', 1000000);
    }

    public function test_invalid_dimension_or_granularity_is_rejected(): void
    {
        $manager = $this->userWithRole('sales_manager');

        $this->actingAs($manager)->getJson(route('crm.bi.reports.sales', ['view' => 'breakdown', 'dimension' => 'nonsense']))
            ->assertStatus(422);
        $this->actingAs($manager)->getJson(route('crm.bi.reports.sales', ['view' => 'series', 'granularity' => 'week']))
            ->assertStatus(422);
    }

    public function test_report_api_requires_the_reports_permission(): void
    {
        $this->getJson(route('crm.bi.reports.sales'))->assertUnauthorized();

        $finance = $this->userWithRole('finance_specialist');
        $this->actingAs($finance)->getJson(route('crm.bi.reports.sales'))->assertForbidden();

        $agentWithoutReports = $this->userWithRole('sales_agent');
        $agentWithoutReports->roles()->first()->permissions()->detach(
            \App\Models\Permission::where('key', 'crm.reports.view')->pluck('id'),
        );
        $this->actingAs($agentWithoutReports->fresh())->getJson(route('crm.bi.reports.sales'))->assertForbidden();
    }

    public function test_profit_is_hidden_without_the_profit_permission(): void
    {
        $manager = $this->userWithRole('sales_manager');

        $response = $this->actingAs($manager)->getJson(route('crm.bi.reports.sales', ['from' => '2026-12-01', 'to' => '2026-12-10']))->assertOk();
        $this->assertArrayNotHasKey('gross_profit', $response->json('current'));
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
