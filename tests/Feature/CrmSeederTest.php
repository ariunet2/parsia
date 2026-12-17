<?php

namespace Tests\Feature;

use App\Crm\Campaigns\InactiveCampaigns;
use App\Models\AccountingSource;
use App\Models\CrmFollowUpNotification;
use App\Models\Customer;
use App\Models\CustomerCampaign;
use App\Models\CustomerFollowUp;
use App\Models\CustomerInteraction;
use App\Models\CustomerProfileOption;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\Role;
use App\Models\SalesAlert;
use App\Models\SalesOpportunity;
use App\Models\SalesStageVisit;
use App\Models\SavedReport;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CrmSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_permission_seeder_matches_matrix_and_preserves_custom_data(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->assertSame(4, Role::query()->count());
        $this->assertSame(22, DB::table('permissions')->count());
        $this->assertSame('مدیرعامل', Role::where('key', 'executive')->value('name'));
        $this->assertSame('مدیر فروش', Role::where('key', 'sales_manager')->value('name'));
        $this->assertSame('کارشناس فروش', Role::where('key', 'sales_agent')->value('name'));
        $this->assertSame('کارشناس مالی', Role::where('key', 'finance_specialist')->value('name'));

        $grants = fn (string $roleKey): array => DB::table('permission_role')
            ->join('roles', 'roles.id', '=', 'permission_role.role_id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('roles.key', $roleKey)
            ->orderBy('permissions.key')
            ->pluck('permissions.key')
            ->all();

        $this->assertEqualsCanonicalizing(RolePermissionSeeder::GRANTS['sales_agent'], $grants('sales_agent'));
        $this->assertEqualsCanonicalizing(RolePermissionSeeder::GRANTS['sales_manager'], $grants('sales_manager'));
        $this->assertEqualsCanonicalizing(RolePermissionSeeder::GRANTS['executive'], $grants('executive'));
        $this->assertEqualsCanonicalizing(['crm.access', 'crm.customers.view.all'], $grants('finance_specialist'));

        $this->assertNotContains('crm.sales.fields.purchase_cost.view', $grants('executive'));
        $this->assertNotContains('crm.sales.fields.profit.view', $grants('executive'));
        $this->assertNotContains('crm.sales.fields.balance.view', $grants('sales_manager'));

        $customRoleId = DB::table('roles')->insertGetId([
            'key' => 'custom_auditor',
            'name' => 'بازرس سفارشی',
        ]);
        $profitPermission = DB::table('permissions')->where('key', 'crm.sales.fields.profit.view')->value('id');
        DB::table('permission_role')->insert([
            'role_id' => $customRoleId,
            'permission_id' => $profitPermission,
        ]);

        $this->seed(RolePermissionSeeder::class);

        $this->assertSame(5, Role::query()->count());
        $this->assertEqualsCanonicalizing(['crm.sales.fields.profit.view'], $grants('custom_auditor'));
        $this->assertNotContains('crm.sales.fields.profit.view', $grants('executive'));
    }

    public function test_database_seeder_creates_demo_accounts_and_is_idempotent(): void
    {
        $this->seed();
        $this->seed();

        $users = User::query()->orderBy('phone')->get();
        $this->assertCount(12, $users);

        $expectedPhones = [];
        for ($index = 1; $index <= 12; $index++) {
            $expectedPhones[] = sprintf('0910010%02d00', $index);
        }
        $this->assertSame($expectedPhones, $users->pluck('phone')->all());

        $this->assertSame('09100100100', $users->first()->phone);
        $this->assertSame('ceo', $users->first()->username);
        $this->assertTrue($users->every(fn (User $user): bool => $user->is_demo && $user->disabled_at === null));
        $this->assertTrue($users->every(fn (User $user): bool => Hash::check('123456', $user->password)));

        $roles = $users->mapWithKeys(fn (User $user): array => [$user->phone => $user->roles()->pluck('key')->all()]);
        $this->assertSame(['executive'], $roles['09100100100']);
        $this->assertSame(['executive'], $roles['09100100200']);
        $this->assertSame(['sales_manager'], $roles['09100100300']);
        $this->assertSame(['sales_manager'], $roles['09100100400']);
        $this->assertSame(['finance_specialist'], $roles['09100100500']);
        $this->assertSame(['finance_specialist'], $roles['09100100600']);
        foreach (['09100100700', '09100100800', '09100100900', '09100101000', '09100101100', '09100101200'] as $phone) {
            $this->assertSame(['sales_agent'], $roles[$phone]);
        }

        $this->post(route('crm.login.store'), [
            'phone' => '09100100100',
            'password' => '123456',
        ])->assertRedirect(route('crm.customers.index'));
        $this->assertAuthenticated();

        $source = AccountingSource::query()->where('key', 'parsia-demo')->sole();
        $this->assertSame('داده نمونه پارسیا', $source->name);
        $this->assertSame(24, Customer::query()->count());
        $this->assertSame(24, DB::table('customer_accounting_ids')->where('accounting_source_id', $source->id)->count());
        $this->assertGreaterThan(0, DB::table('sales_invoices')->where('accounting_source_id', $source->id)->where('document_type', 'invoice')->where('status', 'final')->count());
        $this->assertSame(8, Product::query()->where('accounting_source_id', $source->id)->count());
        $this->assertSame(3, DB::table('suppliers')->where('accounting_source_id', $source->id)->count());
        $this->assertSame(3, Warehouse::query()->where('accounting_source_id', $source->id)->count());
        $this->assertSame(24, InventoryBalance::query()->where('accounting_source_id', $source->id)->count());

        $customer = Customer::query()->where('mobile', '09121000001')->firstOrFail();
        $this->assertSame('آجیل و خشکبار پارسیان', $customer->display_name);
        $this->assertStringStartsWith('09', $customer->mobile);
        $this->assertSame(11, strlen($customer->mobile));
        $this->assertIsArray($customer->profile);
        foreach (['business_type', 'customer_group', 'relationship_status'] as $kind) {
            $optionId = $customer->profile[$kind] ?? null;
            $this->assertIsInt($optionId);
            $this->assertSame($kind, CustomerProfileOption::query()->whereKey($optionId)->value('kind'));
        }
        $this->assertNotEmpty($customer->profile['tags']);
        $this->assertNotEmpty($customer->profile['fields']);
        foreach ($customer->profile['tags'] as $tagId) {
            $this->assertSame('tag', CustomerProfileOption::query()->whereKey($tagId)->value('kind'));
        }
        foreach (array_keys($customer->profile['fields']) as $fieldId) {
            $this->assertSame('field', CustomerProfileOption::query()->whereKey($fieldId)->value('kind'));
        }

        $this->assertTrue(CustomerProfileOption::query()->where('kind', 'business_type')->where('name', 'توزیع‌کننده')->exists());

        $this->seed();
        $this->assertSame(24, Customer::query()->count());
        $this->assertSame(8, Product::query()->count());
        $this->assertSame(12, User::query()->count());
        $this->assertSame(4, SavedReport::query()->count());
        $this->assertSame(3, Warehouse::query()->count());
        $this->assertSame(24, InventoryBalance::query()->count());
    }

    public function test_seeded_commerce_activity_pipeline_bi_and_reports_work(): void
    {
        $this->seed();

        $source = AccountingSource::query()->where('key', 'parsia-demo')->sole();
        $this->assertSame(24, DB::table('customer_account_balances')->where('accounting_source_id', $source->id)->count());
        $this->assertTrue(DB::table('customer_account_balances')->where('accounting_source_id', $source->id)->where('balance_amount', '<', 0)->exists());
        $this->assertTrue(DB::table('sales_invoices')->where('accounting_source_id', $source->id)->where('document_type', 'return')->where('status', 'final')->exists());
        $this->assertTrue(DB::table('sales_invoices')->where('accounting_source_id', $source->id)->where('status', 'cancelled')->exists());
        $this->assertTrue(DB::table('sales_invoice_lines')->where('accounting_source_id', $source->id)->where('quantity', '<', 0)->where('net_amount', '<', 0)->exists());
        $this->assertTrue(DB::table('sales_invoices')->where('accounting_source_id', $source->id)->whereNotNull('local_date')->whereNotNull('jalali_year')->whereNotNull('jalali_month')->exists());
        $this->assertTrue(DB::table('purchase_invoices')->where('accounting_source_id', $source->id)->where('document_type', 'return')->exists());
        $this->assertTrue(DB::table('purchase_invoices')->where('accounting_source_id', $source->id)->where('status', 'cancelled')->exists());
        $this->assertTrue(DB::table('accounting_sync_runs')->where('accounting_source_id', $source->id)->exists());

        $this->assertTrue(CustomerInteraction::query()->exists());
        $this->assertTrue(CustomerFollowUp::query()->whereNotNull('completed_at')->whereNotNull('completed_by')->whereNotNull('result')->exists());
        $this->assertTrue(CustomerFollowUp::query()->whereNull('completed_at')->where('due_at', '<', now('UTC'))->exists());
        $this->assertTrue(CustomerFollowUp::query()->whereNull('completed_at')->where('due_at', '>=', now('UTC'))->exists());

        $this->assertTrue(CrmFollowUpNotification::query()->where('kind', 'today')->exists());
        $this->assertTrue(CrmFollowUpNotification::query()->where('kind', 'overdue')->exists());
        $this->assertTrue(CrmFollowUpNotification::query()->whereNotNull('read_at')->exists());
        $this->assertTrue(CrmFollowUpNotification::query()->whereNull('read_at')->exists());

        $this->assertTrue(SalesOpportunity::query()->where('status', 'open')->exists());
        $this->assertTrue(SalesOpportunity::query()->where('status', 'won')->whereNotNull('result')->exists());
        $this->assertTrue(SalesOpportunity::query()->where('status', 'lost')->whereNotNull('loss_reason')->exists());
        $this->assertTrue(SalesStageVisit::query()->whereNotNull('left_at')->exists());
        $this->assertTrue(SalesStageVisit::query()->whereNull('left_at')->exists());
        $this->assertTrue(SalesOpportunity::query()->whereDoesntHave('visits')->doesntExist());

        $this->assertTrue(SalesAlert::query()->where('rule_key', 'purchase_delay')->where('status', 'open')->where('severity', 'critical')->exists());
        $this->assertTrue(SalesAlert::query()->where('rule_key', 'purchase_delay')->where('status', 'open')->where('severity', 'important')->exists());
        $this->assertTrue(SalesAlert::query()->where('rule_key', 'sales_drop')->where('status', 'open')->where('severity', 'critical')->exists());
        $this->assertTrue(SalesAlert::query()->where('rule_key', 'sales_drop')->where('status', 'open')->where('severity', 'important')->exists());
        $this->assertTrue(SalesAlert::query()->where('rule_key', 'complementary_product')->where('status', 'open')->where('severity', 'info')->exists());
        $this->assertTrue(SalesAlert::query()->where('rule_key', 'seasonal_opportunity')->where('status', 'open')->where('severity', 'important')->exists());
        $this->assertTrue(SalesAlert::query()->where('status', 'converted')->whereNotNull('converted_follow_up_id')->exists());
        $this->assertTrue(SalesAlert::query()->where('status', 'dismissed')->whereNotNull('dismissed_at')->whereNotNull('dismissed_by')->exists());

        $campaign = CustomerCampaign::query()->where('title', 'کمپین احیای مشتریان غیرفعال نمونه')->sole();
        $report = (new InactiveCampaigns)->report($campaign);
        $this->assertSame(3, $report['summary']['target_count']);
        $this->assertGreaterThanOrEqual(1, $report['summary']['completed_calls']);
        $this->assertGreaterThanOrEqual(1, $report['summary']['repurchase_customers']);
        $this->assertGreaterThan(0, $report['summary']['repurchase_net_sales']);

        $org = DB::table('organization_settings')->where('id', 1)->first();
        $this->assertNotNull($org);
        $this->assertSame('پارسیا پرو', $org->name);
        $this->assertSame('toman', $org->currency);

        $this->assertSame(4, SavedReport::query()->where('report_type', 'performance')->count());
        $saved = SavedReport::query()->whereNotNull('filters->user_id')->first();
        $this->assertNotNull($saved);
        $this->assertArrayHasKey('user_id', $saved->filters);

        $ceo = User::query()->where('phone', '09100100100')->firstOrFail();
        $manager = User::query()->where('phone', '09100100300')->firstOrFail();

        $dashboard = $this->actingAs($ceo)->getJson(route('crm.bi.dashboard'))->assertOk();
        $this->assertGreaterThan(0, $dashboard->json('totals.net_sales'));
        $this->assertCount(12, $dashboard->json('monthly_trend.months'));
        $this->assertGreaterThan(0, $dashboard->json('alerts.open'));
        $this->assertNotEmpty($dashboard->json('product_groups'));
        $this->assertNotEmpty($dashboard->json('regions'));

        $sales = $this->actingAs($manager)->getJson(route('crm.bi.reports.sales', ['view' => 'summary']))->assertOk();
        $this->assertGreaterThan(0, $sales->json('current.net_sales'));

        $customers = $this->actingAs($manager)->getJson(route('crm.bi.reports.customers'))->assertOk();
        $this->assertNotEmpty($customers->json('rows'));

        $segments = $this->actingAs($manager)->getJson(route('crm.bi.reports.rfm', ['view' => 'segments']))->assertOk();
        $this->assertNotEmpty($segments->json('rows'));

        $seasonal = $this->actingAs($manager)->getJson(route('crm.bi.reports.rfm', ['view' => 'seasonal']))->assertOk();
        $this->assertNotEmpty($seasonal->json('rows'));
        $occasions = $this->actingAs($manager)->getJson(route('crm.bi.reports.rfm', ['view' => 'occasions']))->assertOk();
        $this->assertNotEmpty($occasions->json('occasions'));

        $agents = $this->actingAs($manager)->getJson(route('crm.bi.agents'))->assertOk();
        $this->assertNotEmpty($agents->json('agents'));
        $this->assertTrue(collect($agents->json('agents'))->contains(fn (array $row): bool => (float) $row['net_sales'] > 0));

        $this->actingAs($ceo)->getJson(route('crm.bi.reports.purchase'))->assertForbidden();
        DB::table('permission_role')->insertOrIgnore([
            'role_id' => Role::where('key', 'executive')->value('id'),
            'permission_id' => DB::table('permissions')->where('key', 'crm.sales.fields.purchase_cost.view')->value('id'),
        ]);
        $executive = $ceo->fresh();
        $purchase = $this->actingAs($executive)->getJson(route('crm.bi.reports.purchase', ['view' => 'summary']))->assertOk();
        $this->assertGreaterThan(0, $purchase->json('current.net_purchase'));
    }
}
