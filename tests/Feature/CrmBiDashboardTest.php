<?php

namespace Tests\Feature;

use App\Crm\Alerts\SalesAlertEngine;
use App\Crm\Reporting\CommerceImporter;
use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\CustomerFollowUp;
use App\Models\CustomerInteraction;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmBiDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = $this->userWithRole('sales_manager');
        DB::table('permission_role')->insertOrIgnore([
            'role_id' => Role::where('key', 'sales_manager')->value('id'),
            'permission_id' => DB::table('permissions')->where('key', 'crm.sales.fields.profit.view')->value('id'),
        ]);
        $this->manager = $this->manager->fresh();

        $this->agent = $this->userWithRole('sales_agent');
        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $a = $source->products()->create(['code' => 'A', 'name' => 'کابل', 'group_code' => 'G1', 'group_name' => 'گروه کابل']);
        $b = $source->products()->create(['code' => 'B', 'name' => 'کلید', 'group_code' => 'G2', 'group_name' => 'گروه کلید']);
        $one = Customer::create(['display_name' => 'مشتری یک', 'assigned_user_id' => $this->agent->id, 'region' => 'R1']);
        $two = Customer::create(['display_name' => 'مشتری دو', 'region' => 'R2']);
        $gone = Customer::create(['display_name' => 'مشتری رفته', 'region' => 'R1']);
        $fresh = Customer::create(['display_name' => 'مشتری تازه', 'assigned_user_id' => $this->agent->id, 'region' => 'R2']);

        $importer = new CommerceImporter;
        $line = fn ($n, $product, $net, $cost = null) => ['line_no' => $n, 'product_id' => $product->id, 'quantity' => 1, 'unit_price' => $net, 'discount_amount' => 0, 'net_amount' => $net] + ($cost !== null ? ['cost_amount' => $cost] : []);

        // آذر ۱۴۰۵: مشتری یک ۶م کارشناس + مشتری دو ۴م + مشتری تازه ۱م (نخستین خرید).
        $importer->importSales($source->id, ['external_id' => 'S1', 'invoiced_at' => '2026-12-02 10:00:00', 'customer_id' => $one->id, 'assigned_user_id' => $this->agent->id, 'lines' => [$line(1, $a, 6000000, 4000000)]]);
        $importer->importSales($source->id, ['external_id' => 'S2', 'invoiced_at' => '2026-12-04 10:00:00', 'customer_id' => $two->id, 'lines' => [$line(1, $b, 4000000)]]);
        $importer->importSales($source->id, ['external_id' => 'S5', 'invoiced_at' => '2026-12-08 10:00:00', 'customer_id' => $fresh->id, 'assigned_user_id' => $this->agent->id, 'lines' => [$line(1, $b, 1000000)]]);
        // آبان ۱۴۰۵ (دورهٔ قبل): مشتری یک ۳م.
        $importer->importSales($source->id, ['external_id' => 'S3', 'invoiced_at' => '2026-11-05 10:00:00', 'customer_id' => $one->id, 'assigned_user_id' => $this->agent->id, 'lines' => [$line(1, $a, 3000000, 1800000)]]);
        // آبان ۱۴۰۴ (سال قبل): مشتری دو ۲م.
        $importer->importSales($source->id, ['external_id' => 'S4', 'invoiced_at' => '2025-11-08 10:00:00', 'customer_id' => $two->id, 'lines' => [$line(1, $a, 2000000)]]);

        CustomerInteraction::create([
            'customer_id' => $one->id, 'user_id' => $this->agent->id, 'type' => 'phone',
            'occurred_at' => now('UTC'), 'subject' => 'تماس', 'outcome' => 'successful',
        ]);
        CustomerFollowUp::create([
            'customer_id' => $two->id, 'assigned_user_id' => $this->agent->id, 'title' => 'پیگیری معوق',
            'due_at' => now('UTC')->subDays(3), 'priority' => 'normal', 'kind' => 'phone',
        ]);
    }

    public function test_dashboard_serves_totals_trend_shares_and_customers(): void
    {
        $response = $this->actingAs($this->manager)
            ->getJson(route('crm.bi.dashboard', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk();

        $this->assertEquals(11000000, $response->json('totals.net_sales'));
        $this->assertEquals(2000000, $response->json('totals.gross_profit'));
        $this->assertEquals(3, $response->json('totals.invoice_count'));
        $this->assertEquals(3000000, $response->json('previous_totals.net_sales'));
        $this->assertEquals(266.7, $response->json('changes.net_sales.percent'));

        $trend = $response->json('monthly_trend');
        $this->assertSame(1405, $trend['current_year']);
        $this->assertSame(1404, $trend['previous_year']);
        $months = collect($trend['months'])->keyBy('month');
        $this->assertEquals(11000000, $months[9]['current_net_sales']);
        $this->assertEquals(2000000, $months[8]['previous_net_sales']);
        $this->assertCount(12, $trend['months']);

        $groups = collect($response->json('product_groups'));
        $this->assertSame('گروه کابل', $groups->first()['label']);
        $this->assertEquals(54.5, $groups->first()['share_percent']);

        $regions = collect($response->json('regions'));
        $this->assertSame('R1', $regions->first()['label']);

        $customers = $response->json('customers');
        $this->assertSame(3, $customers['active_last_90_days']);
        $this->assertSame(4, $customers['visible']);
        $this->assertSame(1, $customers['inactive']);
    }

    public function test_crm_dashboard_page_shows_bi_cards_and_alerts(): void
    {
        (new SalesAlertEngine)->handle();

        $this->actingAs($this->manager)
            ->get(route('crm.dashboard'))
            ->assertOk()
            ->assertSee('فروش خالص سال جاری')
            ->assertSee('مشتریان فعال (۹۰ روز)')
            ->assertSee('مشتریان غیرفعال');
    }

    public function test_agents_report_combines_sales_calls_and_target_attainment(): void
    {
        config(['crm.suggested_targets' => [$this->agent->id => ['sales_amount' => 10000000]]]);

        $response = $this->actingAs($this->manager)
            ->getJson(route('crm.bi.agents', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk();

        $rows = collect($response->json('agents'))->keyBy('id');
        $agentRow = $rows[$this->agent->id];
        $this->assertEquals(7000000, $agentRow['net_sales']);
        $this->assertSame(2, $agentRow['invoice_count']);
        $this->assertSame(1, $agentRow['new_customers']);
        $this->assertSame(1, $agentRow['call_count']);
        $this->assertSame(1, $agentRow['overdue_count']);
        $this->assertEquals(10000000, $agentRow['sales_target']);
        $this->assertEquals(70.0, $agentRow['target_attainment_percent']);
    }

    public function test_agents_report_shows_only_self_for_non_managers(): void
    {
        $this->actingAs($this->agent)
            ->getJson(route('crm.bi.agents', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonCount(1, 'agents');
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
