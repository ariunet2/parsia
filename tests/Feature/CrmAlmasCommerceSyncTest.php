<?php

namespace Tests\Feature;

use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CrmAlmasCommerceSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduled_commerce_sync_stays_disabled_without_views_or_settings(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $this->artisan('almas:sync-commerce')->assertSuccessful();
        Http::assertNothingSent();
        $this->assertDatabaseMissing('accounting_sync_runs', ['dataset' => 'commerce']);

        $this->saveAlmasSettings();
        config(['almas.commerce.views' => []]);
        $this->artisan('almas:sync-commerce')->assertSuccessful();
        Http::assertNothingSent();
        $this->assertDatabaseMissing('accounting_sync_runs', ['dataset' => 'commerce']);
    }

    public function test_commerce_sync_imports_documents_and_balances(): void
    {
        $this->seedAlmasIdentities();
        config([
            'almas.commerce.views' => [
                'products' => 'vw_Kala', 'suppliers' => 'vw_Tamin',
                'sales' => 'vw_FactorForosh', 'purchases' => 'vw_FactorKharid', 'balances' => 'vw_Mande',
            ],
            'almas.commerce.maps' => [
                'products' => ['NameKala' => 'name', 'Vahed' => 'unit', 'Weight' => 'weight_kg'],
                'sales' => ['ExternalId' => 'external_id', 'FactorNo' => 'number', 'CodeMoshtari' => 'customer', 'Tarikh' => 'invoiced_at'],
                'purchases' => ['ExternalId' => 'external_id', 'Tarikh' => 'invoiced_at'],
                'balances' => ['ObservedAt' => 'observed_at'],
                'lines' => ['LineNo' => 'line_no', 'Product' => 'product', 'Qty' => 'quantity', 'Price' => 'unit_price', 'Net' => 'net_amount', 'Cost' => 'cost_amount', 'Discount' => 'discount_amount'],
            ],
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'http://localhost:8089/Api/GateWay/vw_Kala' => Http::response(['Data' => [
                ['Code' => '101', 'NameKala' => 'کابل برق', 'Vahed' => 'حلقه', 'Weight' => 8],
            ]]),
            'http://localhost:8089/Api/GateWay/vw_Tamin' => Http::response(['Data' => [
                ['Code' => 'SUP-01', 'Name' => 'تأمین‌کنندهٔ شمال'],
            ]]),
            'http://localhost:8089/Api/GateWay/vw_FactorForosh' => Http::response(['Data' => [
                [
                    'ExternalId' => 'FS-1', 'FactorNo' => '1001', 'CodeMoshtari' => 'ext-001', 'Tarikh' => '2026-12-04 11:00:00',
                    'Lines' => [['LineNo' => 1, 'Product' => '101', 'Qty' => 10, 'Price' => 950000, 'Net' => 9000000, 'Cost' => 6500000]],
                ],
            ]]),
            'http://localhost:8089/Api/GateWay/vw_FactorKharid' => Http::response(['Data' => [
                [
                    'ExternalId' => 'FP-1', 'Supplier' => 'SUP-01', 'Tarikh' => '2026-10-20 08:00:00',
                    'Lines' => [['LineNo' => 1, 'Product' => '101', 'Qty' => 80, 'Price' => 620000, 'Net' => 49600000]],
                ],
            ]]),
            'http://localhost:8089/Api/GateWay/vw_Mande' => Http::response(['Data' => [
                ['Customer' => 'ext-001', 'Amount' => 4500000, 'ObservedAt' => '2026-12-15 00:00:00'],
            ]]),
        ]);

        $this->saveAlmasSettings();
        $this->artisan('almas:sync-commerce')->assertSuccessful();

        $this->assertDatabaseHas('accounting_sync_runs', ['dataset' => 'commerce', 'failure_code' => null, 'processed_count' => 5]);
        $this->assertDatabaseHas('products', ['code' => '101', 'name' => 'کابل برق', 'weight_kg' => 8]);
        $this->assertDatabaseHas('suppliers', ['code' => 'SUP-01', 'name' => 'تأمین‌کنندهٔ شمال']);
        $this->assertDatabaseHas('sales_invoices', ['external_id' => 'FS-1', 'number' => '1001', 'invoiced_at' => '2026-12-04 11:00:00']);
        $this->assertDatabaseHas('purchase_invoices', ['external_id' => 'FP-1']);
        $this->assertDatabaseHas('customer_account_balances', ['balance_amount' => 4500000]);

        // Interval gating: second scheduled run must not hit the API again.
        $this->artisan('almas:sync-commerce')->assertSuccessful();
        Http::assertSentCount(5);
    }

    public function test_commerce_sync_failure_is_recorded_and_shown_on_the_admin_page(): void
    {
        config(['almas.commerce.views' => ['sales' => 'vw_FactorForosh']]);
        Http::preventStrayRequests();
        Http::fake(['http://localhost:8089/*' => Http::response('upstream private error', 503)]);

        $this->saveAlmasSettings();
        $this->artisan('almas:sync-commerce')->assertExitCode(1);
        $this->assertDatabaseHas('accounting_sync_runs', ['dataset' => 'commerce', 'failure_code' => 'remote_unavailable']);

        $this->actingAs($this->userWithRole('executive'))
            ->post(route('crm.admin.api.almas.commerce.sync'))->assertRedirect();
        $this->get(route('crm.admin.api.index'))
            ->assertOk()
            ->assertSee('تلاش مجدد')
            ->assertDontSee('upstream private error');
    }

    public function test_commerce_sync_management_remains_executive_only(): void
    {
        $this->post(route('crm.admin.api.almas.commerce.sync'))->assertRedirect(route('login'));

        foreach (['sales_manager', 'sales_agent', 'finance_specialist'] as $role) {
            $this->actingAs($this->userWithRole($role));
            $this->post(route('crm.admin.api.almas.commerce.sync'))->assertForbidden();
        }
    }

    private function saveAlmasSettings(): void
    {
        $this->actingAs($this->userWithRole('executive'))
            ->patch(route('crm.admin.api.almas.update'), [
                'server_url' => 'http://localhost:8089',
                'sync_interval_minutes' => 15,
                'auth_type' => 'none',
            ])->assertSessionHasNoErrors();
    }

    private function seedAlmasIdentities(): void
    {
        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $customer = Customer::create(['display_name' => 'مشتری یک']);
        $customer->accountingIdentities()->create(['accounting_source_id' => $source->id, 'external_id' => 'ext-001']);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $role)->sole());

        return $user;
    }
}
