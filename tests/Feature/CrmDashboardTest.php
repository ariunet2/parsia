<?php

namespace Tests\Feature;

use App\Crm\Reporting\CommerceImporter;
use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\CustomerFollowUp;
use App\Models\CustomerInteraction;
use App\Models\SalesAlert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $agent;

    private User $otherAgent;

    private Customer $hiddenCustomer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(new \DateTimeImmutable('2026-12-19 08:00:00 UTC'));

        $this->manager = $this->userWithRole('sales_manager');
        $this->agent = $this->userWithRole('sales_agent');
        $this->otherAgent = $this->userWithRole('sales_agent');

        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $product = $source->products()->create(['code' => 'A', 'name' => 'کابل', 'group_code' => 'G1', 'group_name' => 'گروه کابل']);
        $importer = new CommerceImporter;
        $invoice = fn (string $externalId, Customer $customer, int $net, string $at) => $importer->importSales($source->id, [
            'external_id' => $externalId, 'invoiced_at' => $at, 'customer_id' => $customer->id,
            'lines' => [['line_no' => 1, 'product_id' => $product->id, 'quantity' => 1, 'unit_price' => $net, 'discount_amount' => 0, 'net_amount' => $net]],
        ]);

        // Seven buyers in the current period: the first five belong to the agent.
        foreach ([7, 6, 5, 4, 3, 2, 1] as $index => $millions) {
            $customer = Customer::create(['display_name' => 'خریدار '.$index, 'assigned_user_id' => $index < 5 ? $this->agent->id : $this->otherAgent->id]);
            $invoice('S'.$index, $customer, $millions * 1000000, '2026-12-0'.($index + 1).' 10:00:00');
        }
        // Bought more than two years ago and again now: a returning customer.
        $returning = Customer::create(['display_name' => 'بازگشتی', 'assigned_user_id' => $this->agent->id]);
        $invoice('R-old', $returning, 500000, '2024-05-01 10:00:00');
        $invoice('R-new', $returning, 8000000, '2026-12-10 10:00:00');
        Customer::create(['display_name' => 'بدون خرید']);
        $this->hiddenCustomer = Customer::create(['display_name' => 'مشتری کارشناس دیگر', 'assigned_user_id' => $this->otherAgent->id]);
        $invoice('H1', $this->hiddenCustomer, 9000000, '2026-12-11 10:00:00');
    }

    public function test_dashboard_renders_for_users_with_crm_access_and_passes_the_full_contract(): void
    {
        $customer = Customer::firstWhere('assigned_user_id', $this->agent->id);
        for ($i = 1; $i <= 8; $i++) {
            CustomerInteraction::create(['customer_id' => $customer->id, 'user_id' => $this->agent->id, 'type' => 'phone',
                'occurred_at' => now('UTC')->subHours($i), 'subject' => 'تماس '.$i, 'outcome' => 'successful']);
            CustomerFollowUp::create(['customer_id' => $customer->id, 'assigned_user_id' => $this->agent->id, 'title' => 'معوق '.$i,
                'due_at' => now('UTC')->subHours($i), 'priority' => 'normal', 'kind' => 'phone']);
        }
        CustomerFollowUp::create(['customer_id' => $customer->id, 'assigned_user_id' => $this->agent->id, 'title' => 'امروز',
            'due_at' => now('UTC')->addHours(3), 'priority' => 'urgent', 'kind' => 'action']);

        $view = $this->actingAs($this->manager)->get(route('crm.dashboard'))->assertOk();

        $this->assertTrue($view->viewData('canViewActivity'));
        $this->assertTrue($view->viewData('canViewReports'));
        $this->assertTrue($view->viewData('isManager'));
        $this->assertSame(
            ['completedCalls', 'totalInteractions', 'plannedCalls', 'plannedActions', 'completedActions', 'today', 'overdue'],
            array_keys($view->viewData('metrics')),
        );
        $this->assertSame(8, (int) $view->viewData('metrics')['completedCalls']);
        // Open items due earlier today are both "today" and "overdue" in the canonical status rules.
        $this->assertSame(9, (int) $view->viewData('metrics')['today']);
        $this->assertSame(8, (int) $view->viewData('metrics')['overdue']);

        $previews = $view->viewData('followUpPreviews');
        $this->assertSame(['today', 'overdue'], array_keys($previews));
        $this->assertCount(6, $previews['today']);
        $this->assertCount(6, $previews['overdue']);
        $this->assertSame('معوق 8', $previews['overdue']->first()->title);
        $this->assertSame($previews['overdue']->pluck('due_at')->map->timestamp->all(), $previews['overdue']->pluck('due_at')->map->timestamp->sort()->values()->all());
        $this->assertTrue($previews['overdue']->first()->relationLoaded('customer'));
        $this->assertSame('خریدار 0', $previews['overdue']->first()->customer->display_name);
        $this->assertSame($this->agent->name, $previews['overdue']->first()->assignedUser->name);

        $interactions = $view->viewData('recentInteractions');
        $this->assertCount(6, $interactions);
        $this->assertSame('تماس 1', $interactions->first()->subject);
        $this->assertSame('خریدار 0', $interactions->first()->customer->display_name);
        $this->assertSame($this->agent->name, $interactions->first()->user->name);

        $bi = $view->viewData('biSummary');
        $this->assertSame(['range', 'totals', 'previous_totals', 'changes', 'monthly_trend', 'product_groups', 'regions', 'customers', 'alerts'], array_keys($bi));
        $this->assertSame(['from', 'to'], array_keys($bi['range']));
        $this->assertSame(12, count($bi['monthly_trend']['months']));
        $this->assertSame(['month', 'label', 'current_net_sales', 'previous_net_sales'], array_keys($bi['monthly_trend']['months'][0]));
        $this->assertSame('گروه کابل', $bi['product_groups'][0]['label']);
        $this->assertArrayHasKey('change', $bi['product_groups'][0]);
        $this->assertArrayHasKey('share_percent', $bi['regions'][0]);
        $this->assertArrayNotHasKey('change', $bi['regions'][0]);
        $this->assertSame(45000000, (int) $bi['totals']['net_sales']);

        $top = $view->viewData('topCustomers');
        $this->assertCount(5, $top);
        foreach ($top as $row) {
            $this->assertSame(['id', 'display_name', 'net_sales', 'is_returning'], array_keys($row));
            $this->assertIsInt($row['id']);
            $this->assertIsFloat($row['net_sales']);
            $this->assertIsBool($row['is_returning']);
        }
        $this->assertSame('مشتری کارشناس دیگر', $top[0]['display_name']);
        $this->assertFalse($top[0]['is_returning']);
        $this->assertSame('بازگشتی', $top[1]['display_name']);
        $this->assertTrue($top[1]['is_returning']);
        $this->assertSame(8000000.0, $top[1]['net_sales']);
        $this->assertFalse($top[2]['is_returning']);
        $this->assertSame([9000000.0, 8000000.0, 7000000.0, 6000000.0, 5000000.0], array_column($top, 'net_sales'));
    }

    public function test_open_alerts_are_limited_and_ordered_by_severity_then_newest(): void
    {
        $customer = Customer::firstWhere('assigned_user_id', $this->agent->id);
        $alert = fn (string $severity, int $hoursAgo, string $status = 'open') => SalesAlert::create([
            'customer_id' => $customer->id, 'rule_key' => 'purchase_delay', 'severity' => $severity,
            'title' => $severity.' '.$hoursAgo, 'reason' => 'test', 'supporting_data' => [], 'status' => $status, 'generated_at' => now('UTC')->subHours($hoursAgo),
        ]);
        $alert('info', 1);
        $alert('important', 5);
        $alert('info', 2);
        $alert('critical', 9);
        $alert('important', 1);
        $alert('critical', 20);
        $alert('critical', 2, 'dismissed');
        $alert('critical', 3, 'converted');

        $alerts = $this->actingAs($this->manager)->get(route('crm.dashboard'))->assertOk()->viewData('openAlerts');

        $this->assertCount(5, $alerts);
        $this->assertSame(
            ['critical 9', 'critical 20', 'important 1', 'important 5', 'info 1'],
            $alerts->pluck('title')->all(),
        );
        $this->assertSame('خریدار 0', $alerts->first()->customer->display_name);
    }

    public function test_user_without_reports_permission_gets_no_bi_customers_or_alerts(): void
    {
        $limited = $this->userWithRole('limited_activity');
        $customer = Customer::create(['display_name' => 'مشتری خودتان', 'assigned_user_id' => $limited->id]);
        SalesAlert::create(['customer_id' => $customer->id, 'rule_key' => 'purchase_delay', 'severity' => 'critical', 'title' => 'هشدار پنهان', 'reason' => 'test', 'supporting_data' => [], 'generated_at' => now('UTC')]);
        CustomerInteraction::create(['customer_id' => $customer->id, 'user_id' => $this->agent->id, 'type' => 'phone', 'occurred_at' => now('UTC'), 'subject' => 'تماس خودتان', 'outcome' => 'successful']);

        $view = $this->actingAs($limited)->get(route('crm.dashboard'))->assertOk();

        $this->assertFalse($view->viewData('canViewReports'));
        $this->assertTrue($view->viewData('canViewActivity'));
        $this->assertNull($view->viewData('biSummary'));
        $this->assertSame([], $view->viewData('topCustomers'));
        $this->assertCount(0, $view->viewData('openAlerts'));
        $this->assertCount(1, $view->viewData('recentInteractions'));
        $view->assertDontSeeText('هشدار پنهان')->assertDontSeeText('بازگشتی');
    }

    public function test_agent_only_sees_own_customers_in_every_list(): void
    {
        $hidden = $this->hiddenCustomer;
        CustomerFollowUp::create(['customer_id' => $hidden->id, 'assigned_user_id' => $this->agent->id, 'title' => 'پیگیری مشتری دیگر', 'due_at' => now('UTC')->subHour(), 'priority' => 'normal', 'kind' => 'phone']);
        CustomerInteraction::create(['customer_id' => $hidden->id, 'user_id' => $this->agent->id, 'type' => 'phone', 'occurred_at' => now('UTC'), 'subject' => 'تماس مشتری دیگر', 'outcome' => 'successful']);
        SalesAlert::create(['customer_id' => $hidden->id, 'rule_key' => 'purchase_delay', 'severity' => 'critical', 'title' => 'هشدار مشتری دیگر', 'reason' => 'test', 'supporting_data' => [], 'generated_at' => now('UTC')]);

        $view = $this->actingAs($this->agent)->get(route('crm.dashboard'))->assertOk();

        $this->assertTrue($view->viewData('canViewReports'));
        $this->assertFalse($view->viewData('isManager'));
        $data = $view->viewData();
        $this->assertNotContains($hidden->id, array_column($data['topCustomers'], 'id'));
        $this->assertSame(['بازگشتی', 'خریدار 0', 'خریدار 1', 'خریدار 2', 'خریدار 3'], array_column($data['topCustomers'], 'display_name'));
        $this->assertCount(0, $data['openAlerts']);
        $this->assertCount(0, $data['followUpPreviews']['overdue']);
        $this->assertCount(0, $data['recentInteractions']);
        $this->assertSame(0, (int) $data['biSummary']['alerts']['open']);
        $this->assertSame(33000000, (int) $data['biSummary']['totals']['net_sales']);
        $view->assertDontSeeText('مشتری کارشناس دیگر')->assertDontSeeText('پیگیری مشتری دیگر');
    }

    public function test_user_without_activity_permission_gets_no_follow_ups_or_interactions(): void
    {
        $customer = Customer::firstWhere('assigned_user_id', $this->agent->id);
        CustomerFollowUp::create(['customer_id' => $customer->id, 'assigned_user_id' => $this->agent->id, 'title' => 'پیگیری پنهان', 'due_at' => now('UTC')->subHour(), 'priority' => 'normal', 'kind' => 'phone']);
        CustomerInteraction::create(['customer_id' => $customer->id, 'user_id' => $this->agent->id, 'type' => 'phone', 'occurred_at' => now('UTC'), 'subject' => 'تماس پنهان', 'outcome' => 'successful']);

        $view = $this->actingAs($this->userWithRole('reports_only'))->get(route('crm.dashboard'))->assertOk();

        $this->assertFalse($view->viewData('canViewActivity'));
        $this->assertTrue($view->viewData('canViewReports'));
        $this->assertSame([], $view->viewData('metrics'));
        $this->assertSame(['today', 'overdue'], array_keys($view->viewData('followUpPreviews')));
        $this->assertCount(0, $view->viewData('followUpPreviews')['today']);
        $this->assertCount(0, $view->viewData('followUpPreviews')['overdue']);
        $this->assertCount(0, $view->viewData('recentInteractions'));
        $this->assertCount(5, $view->viewData('topCustomers'));
        $view->assertDontSeeText('پیگیری پنهان')->assertDontSeeText('تماس پنهان');
    }

    private function userWithRole(string $key): User
    {
        $customRoles = [
            'limited_activity' => ['فعالیت بدون گزارش', ['crm.access', 'crm.customers.view.assigned', 'crm.activity.view.assigned']],
            'reports_only' => ['گزارش بدون فعالیت', ['crm.access', 'crm.customers.view.all', 'crm.reports.view']],
        ];
        if (isset($customRoles[$key]) && DB::table('roles')->where('key', $key)->doesntExist()) {
            [$name, $permissions] = $customRoles[$key];
            $roleId = DB::table('roles')->insertGetId(['key' => $key, 'name' => $name]);
            foreach ($permissions as $permission) {
                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => DB::table('permissions')->where('key', $permission)->value('id'),
                ]);
            }
        }

        $user = User::factory()->create();
        $user->roles()->attach(DB::table('roles')->where('key', $key)->value('id'));

        return $user;
    }
}
