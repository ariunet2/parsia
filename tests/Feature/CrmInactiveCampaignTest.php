<?php

namespace Tests\Feature;

use App\Crm\Reporting\CommerceImporter;
use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\Role;
use App\Models\CustomerFollowUp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmInactiveCampaignTest extends TestCase
{
    use RefreshDatabase;

    private Customer $inactiveOne;

    private Customer $inactiveTwo;

    private User $agent;

    private AccountingSource $source;

    private CommerceImporter $importer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $product = $this->source->products()->create(['code' => 'A', 'name' => 'کالا آ']);
        $this->importer = new CommerceImporter;
        $this->agent = $this->userWithRole('sales_agent');
        $this->inactiveOne = Customer::create(['display_name' => 'مشتری غیرفعال یک', 'assigned_user_id' => $this->agent->id]);
        $this->inactiveTwo = Customer::create(['display_name' => 'مشتری غیرفعال دو', 'assigned_user_id' => $this->agent->id]);

        // هر دو فقط در گذشتهٔ دور خریده‌اند؛ در دورهٔ اخیر خریدی ندارند.
        $this->import(80, $this->inactiveOne->id, 3000000);
        $this->import(85, $this->inactiveTwo->id, 2000000);
    }

    public function test_manager_creates_a_group_campaign_and_measures_repurchase(): void
    {
        $manager = $this->userWithRole('sales_manager');

        $response = $this->actingAs($manager)
            ->postJson(route('crm.bi.campaigns.store'), [
                'title' => 'پیگیری مشتریان غیرفعال دی',
                'customer_ids' => [$this->inactiveOne->id, $this->inactiveTwo->id],
                'due_on' => now()->addDays(2)->toDateString(),
                'measure_days' => 30,
                'notes' => 'تماس برای بازگشت به خرید',
            ])->assertCreated()
            ->assertJsonPath('status', 'created')
            ->assertJsonPath('target_count', 2);

        $campaignId = $response->json('campaign_id');

        // وظیفهٔ گروهی: یک پیگیری تلفنی برای هر مشتری روی کارشناس واگذارشده.
        $followUps = CustomerFollowUp::query()->whereIn('customer_id', [$this->inactiveOne->id, $this->inactiveTwo->id])->get();
        $this->assertCount(2, $followUps);
        $this->assertTrue($followUps->every(fn (CustomerFollowUp $followUp): bool => $followUp->assigned_user_id === $this->agent->id
            && $followUp->kind === 'phone' && $followUp->priority === 'important'));

        // کارشناس نتیجهٔ تماس اول را ثبت می‌کند و مشتری اول دوباره می‌خرد.
        $followUp = $followUps->firstWhere('customer_id', $this->inactiveOne->id);
        $followUp->forceFill([
            'completed_at' => now('UTC'),
            'completed_by' => $this->agent->id,
            'result' => 'مشتری گفت هفتهٔ آینده سفارش می‌دهد.',
        ])->save();
        $this->import(0, $this->inactiveOne->id, 5000000);

        $report = $this->actingAs($manager)
            ->getJson(route('crm.bi.campaigns.show', $campaignId))
            ->assertOk()
            ->json();

        $this->assertSame('پیگیری مشتریان غیرفعال دی', $report['campaign']['title']);
        $this->assertSame(2, $report['summary']['target_count']);
        $this->assertSame(1, $report['summary']['completed_calls']);
        $this->assertSame(1, $report['summary']['repurchase_customers']);
        $this->assertEquals(5000000, $report['summary']['repurchase_net_sales']);

        $first = collect($report['targets'])->firstWhere('customer_id', $this->inactiveOne->id);
        $this->assertSame('completed', $first['call_status']);
        $this->assertSame('مشتری گفت هفتهٔ آینده سفارش می‌دهد.', $first['call_result']);
        $this->assertSame(1, $first['repurchase_invoice_count']);

        $second = collect($report['targets'])->firstWhere('customer_id', $this->inactiveTwo->id);
        $this->assertSame('open', $second['call_status']);
        $this->assertSame(0, $second['repurchase_invoice_count']);
        $this->assertEquals(0, $second['repurchase_net_sales']);

        $this->actingAs($manager)->getJson(route('crm.bi.campaigns.index'))
            ->assertOk()
            ->assertJsonCount(1, 'campaigns');
    }

    public function test_campaign_report_uses_the_measure_window(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $response = $this->actingAs($manager)
            ->postJson(route('crm.bi.campaigns.store'), [
                'title' => 'کمپین کوتاه',
                'customer_ids' => [$this->inactiveOne->id],
                'due_on' => now()->addDays(1)->toDateString(),
                'measure_days' => 7,
            ])->assertCreated();
        $campaignId = $response->json('campaign_id');

        // خرید مجدد فراتر از پنجرهٔ سنجش در گزارش نمی‌آید.
        $this->import(10, $this->inactiveOne->id, 9000000);

        $report = $this->actingAs($manager)
            ->getJson(route('crm.bi.campaigns.show', $campaignId))
            ->assertOk()
            ->json();
        $this->assertSame(0, $report['summary']['repurchase_customers']);
        $this->assertEquals(0, $report['summary']['repurchase_net_sales']);
    }

    public function test_campaign_creation_requires_manager_permission_and_visible_customers(): void
    {
        $this->postJson(route('crm.bi.campaigns.store'), [
            'title' => 'کمپین بدون ورود',
            'customer_ids' => [$this->inactiveOne->id],
            'due_on' => now()->addDays(1)->toDateString(),
        ])->assertUnauthorized();

        $this->actingAs($this->agent)
            ->postJson(route('crm.bi.campaigns.store'), [
                'title' => 'کمپین کارشناس',
                'customer_ids' => [$this->inactiveOne->id],
                'due_on' => now()->addDays(1)->toDateString(),
            ])->assertForbidden();

        // نقش سفارشی با مسئولیت تخصیص ولی دید محدود: مشتری واگذارشده به کارشناس دیگر پذیرفته نمی‌شود.
        $limited = new Role;
        $limited->forceFill(['key' => 'custom_limited_manager', 'name' => 'مدیر محدود آزمایشی'])->save();
        $permissionIds = DB::table('permissions')->whereIn('key', [
            'crm.access', 'crm.customers.view.assigned', 'crm.activity.assign', 'crm.reports.view',
        ])->pluck('id');
        $limited->permissions()->attach($permissionIds);
        $limitedManager = $this->userWithRole('custom_limited_manager');
        $otherAgentCustomer = Customer::create(['display_name' => 'مشتری کارشناس دیگر', 'assigned_user_id' => $this->userWithRole('sales_agent')->id]);

        $this->actingAs($limitedManager)
            ->postJson(route('crm.bi.campaigns.store'), [
                'title' => 'کمپین خارج از دید',
                'customer_ids' => [$otherAgentCustomer->id],
                'due_on' => now()->addDays(1)->toDateString(),
            ])->assertStatus(500);
    }

    private function import(int $daysAgo, int $customerId, float $net): void
    {
        $product = $this->source->products()->first();
        $this->importer->importSales($this->source->id, [
            'external_id' => uniqid('cam-', true),
            'customer_id' => $customerId,
            'invoiced_at' => now('UTC')->subDays($daysAgo)->format('Y-m-d H:i:s'),
            'lines' => [['line_no' => 1, 'product_id' => $product->id, 'quantity' => 1, 'unit_price' => $net, 'discount_amount' => 0, 'net_amount' => $net]],
        ]);
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
