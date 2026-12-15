<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class CrmAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_do_not_render_the_private_navigation(): void
    {
        foreach (['/', route('login')] as $url) {
            $this->get($url)->assertOk()
                ->assertDontSee('id="crm-menu"', false)
                ->assertDontSee('id="menu-toggle"', false)
                ->assertDontSee('href="'.route('crm.customers.index').'"', false)
                ->assertDontSee('href="'.route('crm.bi.index').'"', false)
                ->assertDontSee('crm-menu.js');
        }

        $this->get(route('login'))->assertSee('action="'.route('crm.login.store').'"', false);
    }

    public function test_guests_cannot_read_crm_pages_or_customer_api_records(): void
    {
        $customer = Customer::factory()->create();

        foreach ([
            route('crm.customers.index'),
            route('crm.customers.show', $customer),
            route('crm.dashboard'),
            route('crm.follow-ups.index'),
            route('crm.interactions.index'),
            route('crm.notifications.index'),
            route('crm.performance.index'),
            route('crm.bi.index'),
            route('crm.pipeline.index'),
            route('crm.opportunities.index'),
        ] as $url) {
            $this->get($url)->assertRedirect(route('login'))->assertDontSee($customer->display_name);
        }

        $this->getJson(route('crm.api.customers.index'))->assertUnauthorized()->assertJsonMissingPath('data');
        $this->getJson(route('crm.api.customers.show', $customer))->assertUnauthorized()->assertJsonMissingPath('data');
    }

    public function test_login_and_logout_protect_the_crm(): void
    {
        $user = $this->userWithRole('sales_agent');

        $this->get(route('crm.customers.index'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk();
        $this->post(route('crm.login.store'), ['phone' => $user->phone, 'password' => 'incorrect'])
            ->assertSessionHasErrors('phone');
        $this->assertGuest();

        $this->post(route('crm.login.store'), ['phone' => $user->phone, 'password' => 'password'])
            ->assertRedirect(route('crm.customers.index'));
        $this->assertAuthenticatedAs($user);
        $this->get(route('login'))->assertRedirect(route('crm.customers.index'));
        $this->get(route('crm.customers.index'))->assertOk()->assertSee('id="crm-menu"', false);
        $this->post(route('crm.logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('crm.customers.index'))->assertRedirect(route('login'));
    }

    public function test_existing_users_without_a_crm_grant_are_denied(): void
    {
        $user = User::factory()->create();

        $this->post(route('crm.login.store'), ['phone' => $user->phone, 'password' => 'password'])
            ->assertSessionHasErrors('phone');
        $this->assertGuest();
        $this->actingAs($user)->get(route('crm.customers.index'))->assertForbidden();
    }

    public function test_an_agent_only_sees_assigned_customers_and_cannot_reassign_them(): void
    {
        $agent = $this->userWithRole('sales_agent');
        $own = Customer::factory()->assignedTo($agent)->create();
        $other = Customer::factory()->assignedTo($this->userWithRole('sales_agent'))->create();
        $unassigned = Customer::factory()->create();

        $this->actingAs($agent)->get(route('crm.customers.index'))->assertOk()
            ->assertSeeText($own->display_name)
            ->assertDontSeeText($other->display_name)
            ->assertDontSeeText($unassigned->display_name);
        $this->get(route('crm.customers.show', $own))->assertOk();
        $this->get(route('crm.customers.show', $other))->assertForbidden();
        $this->get(route('crm.customers.show', $unassigned))->assertForbidden();
        $this->assertFalse(Gate::forUser($agent)->allows('assign', $own));
    }

    public function test_a_manager_can_view_all_customers_and_assign_them(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $assigned = Customer::factory()->assignedTo($this->userWithRole('sales_agent'))->create();
        $unassigned = Customer::factory()->create();

        $this->actingAs($manager)->get(route('crm.customers.index'))->assertOk()
            ->assertSeeText($assigned->display_name)
            ->assertSeeText($unassigned->display_name);
        $this->get(route('crm.customers.show', $unassigned))->assertOk();
        $this->assertTrue(Gate::forUser($manager)->allows('assign', $unassigned));
    }

    public function test_a_custom_role_can_view_assigned_customers_without_contact_access(): void
    {
        $role = Role::forceCreate(['key' => 'reviewer', 'name' => 'Reviewer']);
        $role->permissions()->attach(Permission::whereIn('key', ['crm.access', 'crm.customers.view.assigned'])->pluck('id'));
        $reviewer = $this->userWithRole('reviewer');
        $customer = Customer::factory()->assignedTo($reviewer)->create(['phone' => '555-0190']);

        $this->actingAs($reviewer)->get(route('crm.customers.show', $customer))->assertOk()
            ->assertSeeText($customer->display_name)
            ->assertDontSeeText('555-0190');
        $this->assertFalse(Gate::forUser($reviewer)->allows('update', $customer));
    }

    public function test_demo_setup_does_not_reset_passwords_or_duplicate_customers(): void
    {
        $this->artisan('crm:demo')->assertSuccessful();
        $manager = User::where('phone', '09000000001')->sole();
        $passwordHash = $manager->password;

        $this->artisan('crm:demo')->assertSuccessful();
        $this->assertSame($passwordHash, $manager->fresh()->password);
        $this->assertDatabaseCount('customers', 3);
        $this->assertDatabaseCount('users', 6);
        $this->assertDatabaseCount('customer_accounting_ids', 3);
        $this->assertDatabaseHas('customer_accounting_ids', ['external_id' => 'demo-001']);
    }

    public function test_demo_phone_login_works_only_from_loopback_and_api_enforces_scope(): void
    {
        $this->artisan('crm:demo')->assertSuccessful();

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.14'])
            ->post(route('crm.login.store'), ['phone' => '09000000003', 'password' => '123456'])
            ->assertSessionHasErrors('phone');
        $this->assertGuest();

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post(route('crm.login.store'), ['phone' => '09000000003', 'password' => '123456'])
            ->assertRedirect(route('crm.customers.index'));

        $this->getJson(route('crm.api.customers.index'))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.display_name', 'مشتری نمونه اول');
        $other = Customer::where('display_name', 'مشتری نمونه دوم')->sole();
        $this->getJson(route('crm.api.customers.show', $other))->assertForbidden();
    }

    public function test_finance_role_can_read_customers_without_contact_fields_or_write_permissions(): void
    {
        $finance = $this->userWithRole('finance_specialist');
        $customer = Customer::factory()->create(['phone' => '555-0190']);

        $this->actingAs($finance)->getJson(route('crm.api.customers.show', $customer))->assertOk()
            ->assertJsonPath('data.id', $customer->id)
            ->assertJsonMissingPath('data.phone');

        $this->assertFalse(Gate::forUser($finance)->allows('update', $customer));
        $this->assertFalse(Gate::forUser($finance)->allows('assign', $customer));
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
