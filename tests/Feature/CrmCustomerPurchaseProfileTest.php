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

class CrmCustomerPurchaseProfileTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $product = $source->products()->create(['code' => '101', 'name' => 'کابل برق']);
        $this->customer = Customer::create(['display_name' => 'مشتری یک']);

        $importer = new CommerceImporter;
        $importer->importSales($source->id, [
            'external_id' => 'FS-1', 'number' => '1001', 'invoiced_at' => '2026-11-02 09:30:00', 'customer_id' => $this->customer->id,
            'lines' => [['line_no' => 1, 'product_id' => $product->id, 'quantity' => 10, 'unit_price' => 950000, 'discount_amount' => 500000, 'net_amount' => 9000000, 'cost_amount' => 6500000]],
        ]);
        $importer->importSales($source->id, [
            'external_id' => 'FS-2', 'number' => '1002', 'invoiced_at' => '2026-12-04 11:00:00', 'customer_id' => $this->customer->id,
            'lines' => [['line_no' => 1, 'product_id' => $product->id, 'quantity' => 6, 'unit_price' => 1000000, 'net_amount' => 6000000, 'cost_amount' => 4200000]],
        ]);
        $importer->importSales($source->id, [
            'external_id' => 'FR-1', 'number' => 'R-21', 'invoiced_at' => '2026-12-10 10:00:00', 'customer_id' => $this->customer->id, 'document_type' => 'return',
            'lines' => [['line_no' => 1, 'product_id' => $product->id, 'quantity' => -1, 'unit_price' => 1000000, 'net_amount' => -1000000]],
        ]);
        $importer->importCustomerBalance($source->id, $this->customer->id, 4500000, '2026-12-15 00:00:00');
    }

    public function test_customer_file_shows_purchase_summary_and_favorite_products(): void
    {
        $this->actingAs($this->userWithRole('sales_manager'))
            ->get(route('crm.customers.show', $this->customer))
            ->assertOk()
            ->assertSee('سوابق خرید از حسابداری')
            ->assertSee('14,000,000') // مجموع خرید خالص شامل اثر برگشت
            ->assertSee('کالاهای مورد علاقه')
            ->assertSee('کابل برق');
    }

    public function test_balance_is_visible_only_with_the_balance_permission(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $this->actingAs($manager)->get(route('crm.customers.show', $this->customer))
            ->assertOk()
            ->assertDontSee('ماندهٔ حساب');

        DB::table('permission_role')->insertOrIgnore([
            'role_id' => Role::where('key', 'sales_manager')->value('id'),
            'permission_id' => DB::table('permissions')->where('key', 'crm.sales.fields.balance.view')->value('id'),
        ]);

        $this->actingAs($manager->fresh())
            ->get(route('crm.customers.show', $this->customer))
            ->assertOk()
            ->assertSee('ماندهٔ حساب')
            ->assertSee('Almas');
    }

    public function test_purchase_section_is_hidden_without_the_reports_permission(): void
    {
        $agent = $this->userWithRole('sales_agent');
        $this->customer->forceFill(['assigned_user_id' => $agent->id])->save();
        DB::table('permission_role')->where('permission_id', DB::table('permissions')->where('key', 'crm.reports.view')->value('id'))
            ->where('role_id', Role::where('key', 'sales_agent')->value('id'))->delete();

        $this->actingAs($agent)->get(route('crm.customers.show', $this->customer))
            ->assertOk()
            ->assertDontSee('سوابق خرید از حسابداری');
    }

    public function test_customer_without_purchases_gets_no_purchase_section(): void
    {
        $other = Customer::create(['display_name' => 'بدون خرید']);

        $this->actingAs($this->userWithRole('sales_manager'))
            ->get(route('crm.customers.show', $other))
            ->assertOk()
            ->assertDontSee('سوابق خرید از حسابداری');
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $role)->sole());

        return $user;
    }
}
