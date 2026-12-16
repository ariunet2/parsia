<?php

namespace Tests\Feature;

use App\Crm\Alerts\SalesAlertEngine;
use App\Crm\Reporting\CommerceImporter;
use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\CustomerFollowUp;
use App\Models\Role;
use App\Models\SalesAlert;
use App\Models\SalesOpportunity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmSalesAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Customer $delayed;

    private Customer $dropped;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = $this->userWithRole('sales_manager');
        $agent = $this->userWithRole('sales_agent');
        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $a = $source->products()->create(['code' => 'A', 'name' => 'کابل برق']);
        $b = $source->products()->create(['code' => 'B', 'name' => 'کلید مینیاتوری']);
        $this->delayed = Customer::create(['display_name' => 'مشتری با تأخیر', 'assigned_user_id' => $agent->id]);
        $this->dropped = Customer::create(['display_name' => 'مشتری با افت', 'assigned_user_id' => $agent->id]);
        Customer::create(['display_name' => 'مشتری بدون داده']);

        $importer = new CommerceImporter;
        $line = fn ($n, $product, $net) => ['line_no' => $n, 'product_id' => $product->id, 'quantity' => 1, 'unit_price' => $net, 'discount_amount' => 0, 'net_amount' => $net];

        // تأخیر چرخه: چهار فاکتور با فاصلهٔ ۱۰ روزه و ۴۰ روز از آخرین (میانگین ۱۰، آستانه ۱۵).
        foreach ([0, 10, 20, 30] as $index => $offset) {
            $importer->importSales($source->id, [
                'external_id' => "D{$index}", 'customer_id' => $this->delayed->id,
                'invoiced_at' => now('UTC')->subDays(40 + $offset)->format('Y-m-d H:i:s'),
                'lines' => [$line(1, $a, 1000000)],
            ]);
        }
        // افت خرید: دورهٔ قبل ۵ میلیون و دورهٔ اخیر صفر.
        $importer->importSales($source->id, [
            'external_id' => 'X0', 'customer_id' => $this->dropped->id,
            'invoiced_at' => now('UTC')->subDays(45)->format('Y-m-d H:i:s'),
            'lines' => [$line(1, $a, 5000000)],
        ]);
        // جفت مکمل: سه مشتری A+B می‌خرند و مشتری تازه A خریده بدون B.
        $pairCustomers = [];
        for ($i = 1; $i <= 3; $i++) {
            $pairCustomers[$i] = Customer::create(['display_name' => "مشتری جفت {$i}"]);
            $importer->importSales($source->id, [
                'external_id' => "P{$i}-a", 'customer_id' => $pairCustomers[$i]->id,
                'invoiced_at' => now('UTC')->subDays(60)->format('Y-m-d H:i:s'),
                'lines' => [$line(1, $a, 2000000), $line(2, $b, 1000000)],
            ]);
        }
        $fresh = Customer::create(['display_name' => 'مشتری پیشنهاد مکمل']);
        $importer->importSales($source->id, [
            'external_id' => 'F1', 'customer_id' => $fresh->id,
            'invoiced_at' => now('UTC')->subDays(3)->format('Y-m-d H:i:s'),
            'lines' => [$line(1, $a, 2000000)],
        ]);
    }

    public function test_engine_creates_delay_and_drop_alerts_with_supporting_data(): void
    {
        $result = (new SalesAlertEngine)->handle();

        $this->assertGreaterThanOrEqual(2, $result['created']);
        $delay = SalesAlert::query()->where('customer_id', $this->delayed->id)->where('rule_key', 'purchase_delay')->first();
        $this->assertNotNull($delay);
        $this->assertSame('critical', $delay->severity);
        $this->assertEquals(10.0, $delay->supporting_data['cycle_days']);
        $this->assertEquals(40, $delay->supporting_data['days_since_last_purchase']);
        $this->assertStringContainsString('تأخیر در چرخهٔ خرید', $delay->title);

        $drop = SalesAlert::query()->where('customer_id', $this->dropped->id)->where('rule_key', 'sales_drop')->first();
        $this->assertNotNull($drop);
        $this->assertEquals(100.0, $drop->supporting_data['drop_percent']);
        $this->assertEquals(5000000, $drop->supporting_data['previous_net_sales']);

        // اجرای مجدد موتور همان ردیف‌ها را به‌روز می‌کند نه تکرار.
        $again = (new SalesAlertEngine)->handle();
        $this->assertSame(0, $again['created']);
        $this->assertGreaterThanOrEqual(2, $again['updated']);
        $this->assertSame(1, SalesAlert::query()->where('customer_id', $this->delayed->id)->where('rule_key', 'purchase_delay')->count());
    }

    public function test_engine_suggests_a_complementary_product(): void
    {
        (new SalesAlertEngine)->handle();

        $alerts = SalesAlert::query()->where('rule_key', 'complementary_product')->get();
        $this->assertGreaterThanOrEqual(1, $alerts->count());
        $alert = $alerts->first();
        $this->assertSame('کلید مینیاتوری', $alert->supporting_data['complementary_product_name']);
        $this->assertEquals(0.5, $alert->supporting_data['confidence']);
        $this->assertSame(3, $alert->supporting_data['joint_customers']);
    }

    public function test_alerts_are_listed_with_visibility_and_can_be_converted(): void
    {
        (new SalesAlertEngine)->handle();
        $agent = User::whereHas('roles', fn ($roles) => $roles->where('key', 'sales_agent'))->first();

        $response = $this->actingAs($this->manager)->getJson(route('crm.bi.alerts.index'))
            ->assertOk();
        $all = collect($response->json('alerts'));
        $this->assertGreaterThanOrEqual(3, $all->count());
        $this->assertTrue($all->contains(fn (array $alert): bool => $alert['rule_key'] === 'purchase_delay'));

        // کارشناس فقط هشدار مشتریان خودش را می‌بیند.
        $agentResponse = $this->actingAs($agent)->getJson(route('crm.bi.alerts.index'))->assertOk();
        $agentAlerts = collect($agentResponse->json('alerts'));
        $this->assertGreaterThanOrEqual(2, $agentAlerts->count());
        $this->assertTrue($agentAlerts->every(fn (array $alert): bool => $agentAlerts->count() > 0 && in_array($alert['customer']['name'], ['مشتری با تأخیر', 'مشتری با افت'], true)));

        $dropAlert = SalesAlert::query()->where('rule_key', 'sales_drop')->first();

        $this->actingAs($this->manager)
            ->postJson(route('crm.bi.alerts.convert', $dropAlert), ['target' => 'follow_up', 'due_on' => now()->addDays(2)->toDateString()])
            ->assertOk()
            ->assertJsonPath('status', 'converted');
        $dropAlert->refresh();
        $this->assertSame('converted', $dropAlert->status);
        $this->assertNotNull($dropAlert->converted_follow_up_id);
        $followUp = CustomerFollowUp::find($dropAlert->converted_follow_up_id);
        $this->assertSame($agent->id, $followUp->assigned_user_id);
        $this->assertSame('urgent', $followUp->priority);
        $this->assertSame('phone', $followUp->kind);

        $delayAlert = SalesAlert::query()->where('rule_key', 'purchase_delay')->first();
        $this->actingAs($this->manager)
            ->postJson(route('crm.bi.alerts.convert', $delayAlert), ['target' => 'opportunity', 'value' => 5000000, 'probability' => 40])
            ->assertOk()
            ->assertJsonPath('status', 'converted');
        $opportunity = SalesOpportunity::find($delayAlert->fresh()->converted_opportunity_id);
        $this->assertSame($agent->id, $opportunity->assigned_to);
        $this->assertEquals(5000000, $opportunity->value);
        $this->assertSame(40, $opportunity->probability);
        $this->assertStringContainsString('میانگین فاصلهٔ خرید', $opportunity->notes);
    }

    public function test_alerts_can_be_dismissed_and_conversion_needs_manager_permission(): void
    {
        (new SalesAlertEngine)->handle();
        $agent = User::whereHas('roles', fn ($roles) => $roles->where('key', 'sales_agent'))->first();
        $alert = SalesAlert::query()->where('status', 'open')->first();

        $this->actingAs($agent)
            ->postJson(route('crm.bi.alerts.convert', $alert), ['target' => 'follow_up'])
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->patchJson(route('crm.bi.alerts.dismiss', $alert))
            ->assertOk()
            ->assertJsonPath('status', 'dismissed');
        $this->assertSame('dismissed', $alert->fresh()->status);
        $this->assertSame($this->manager->id, $alert->fresh()->dismissed_by);

        // هشدار کنارگذاشته دیگر قابل تبدیل نیست.
        $this->actingAs($this->manager)
            ->postJson(route('crm.bi.alerts.convert', $alert), ['target' => 'follow_up'])
            ->assertStatus(422);
    }

    public function test_rule_thresholds_are_configurable_in_settings(): void
    {
        DB::table('crm_bi_settings')->where('id', 1)->update([
            'alert_rules' => json_encode(['purchase_delay' => ['enabled' => false], 'sales_drop' => ['min_sales' => 10000000]], JSON_UNESCAPED_UNICODE),
        ]);

        (new SalesAlertEngine)->handle();

        $this->assertSame(0, SalesAlert::query()->where('rule_key', 'purchase_delay')->count());
        $this->assertSame(0, SalesAlert::query()->where('rule_key', 'sales_drop')->count());
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
