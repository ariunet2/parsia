<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CrmAlmasIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_executive_can_retry_a_failed_inventory_download(): void
    {
        config(['almas.retry_attempts' => 1]);
        Http::preventStrayRequests();
        Http::fake([
            'http://localhost:8089/*' => Http::sequence()
                ->push('upstream private error', 503)
                ->push(['Data' => [
                    ['CodeAnbar' => '003', 'Code' => 'TEST-001', 'NameKala' => 'Test product', 'Mojudi' => 12],
                ]]),
        ]);

        $this->actingAs($this->userWithRole('executive'))
            ->patch(route('crm.admin.api.almas.update'), [
                'server_url' => 'http://localhost:8089',
                'sync_interval_minutes' => 15,
                'auth_type' => 'none',
            ])->assertSessionHasNoErrors()->assertRedirect();

        $this->post(route('crm.admin.api.almas.sync'))->assertRedirect();
        $this->get(route('crm.admin.api.index'))
            ->assertOk()
            ->assertSee('تلاش مجدد')
            ->assertDontSee('upstream private error');

        $this->post(route('crm.admin.api.almas.sync'))->assertRedirect();
        $this->get(route('crm.admin.api.index'))
            ->assertOk()
            ->assertSee('دریافت موفق ثبت شده');
        $this->assertDatabaseHas('accounting_sync_runs', ['processed_count' => 1, 'failure_code' => null]);
        $this->assertDatabaseHas('products', ['code' => 'TEST-001', 'name' => 'Test product']);
        Http::assertSentCount(2);
        Http::assertSent(function ($request): bool {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);

            return $request->method() === 'GET'
                && parse_url($request->url(), PHP_URL_PATH) === '/Api/GateWay/vw_MojudiKala'
                && ($query['Where'] ?? null) === "CodeAnbar = '003'";
        });
    }

    public function test_sync_management_remains_executive_only(): void
    {
        $this->post(route('crm.admin.api.almas.sync'))->assertRedirect(route('login'));

        foreach (['sales_manager', 'sales_agent', 'finance_specialist'] as $role) {
            $this->actingAs($this->userWithRole($role));
            $this->post(route('crm.admin.api.almas.sync'))->assertForbidden();
            $this->patch(route('crm.admin.api.almas.update'))->assertForbidden();
        }
    }

    public function test_scheduled_inventory_sync_requires_configuration_and_respects_interval(): void
    {
        Http::preventStrayRequests();
        Http::fake(['http://localhost:8089/*' => fn () => Http::response(['Data' => [
            ['CodeAnbar' => '003', 'Code' => 'TEST-001', 'NameKala' => 'Test product', 'Mojudi' => 12],
        ]])]);

        $this->artisan('almas:sync-inventory')->assertSuccessful();
        Http::assertNothingSent();

        $this->actingAs($this->userWithRole('executive'))
            ->patch(route('crm.admin.api.almas.update'), [
                'server_url' => 'http://localhost:8089',
                'sync_interval_minutes' => 15,
                'auth_type' => 'none',
            ])->assertSessionHasNoErrors();

        $this->artisan('almas:sync-inventory')->assertSuccessful();
        $this->artisan('almas:sync-inventory')->assertSuccessful();
        Http::assertSentCount(1);

        $this->travel(16)->minutes();
        $this->artisan('almas:sync-inventory')->assertSuccessful();
        Http::assertSentCount(2);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $role)->sole());

        return $user;
    }
}
