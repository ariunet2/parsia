<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_executives_can_open_administration_screens_or_write(): void
    {
        $target = $this->userWithRole('sales_agent');
        $role = Role::where('key', 'sales_agent')->sole();
        $permission = Permission::where('key', 'crm.customers.view.assigned')->sole();
        $userData = [
            'name' => 'New User',
            'phone' => '09120000100',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role_ids' => [$role->id],
        ];

        foreach (['sales_manager', 'finance_specialist', 'sales_agent'] as $roleKey) {
            $actor = $this->userWithRole($roleKey);

            foreach ([route('crm.admin.users.index'), route('crm.admin.roles.index')] as $url) {
                $this->actingAs($actor)->get($url)->assertForbidden();
            }
            $this->actingAs($actor)->get(route('crm.admin.api.index'))->assertForbidden();

            $this->actingAs($actor)->post(route('crm.admin.users.store'), $userData)->assertForbidden();
            $this->actingAs($actor)->patch(route('crm.admin.users.update', $target), [
                ...$userData,
                'name' => 'Changed User',
                'phone' => $target->phone,
            ])->assertForbidden();
            $this->actingAs($actor)->patch(route('crm.admin.users.disable', $target))->assertForbidden();
            $this->actingAs($actor)->post(route('crm.admin.roles.store'), [
                'name' => 'Restricted Role',
                'permission_ids' => [$permission->id],
            ])->assertForbidden();
            $this->actingAs($actor)->patch(route('crm.admin.roles.update', $role), [
                'name' => 'Changed Role',
                'permission_ids' => [$permission->id],
            ])->assertForbidden();
            $this->actingAs($actor)->patch(route('crm.admin.roles.sales-financial'), [
                'purchase_cost' => true,
                'profit' => true,
            ])->assertForbidden();
            $this->actingAs($actor)->patch(route('crm.admin.api.update'), ['enabled' => false])->assertForbidden();
        }
    }

    public function test_guests_are_redirected_from_administration_screens_and_writes(): void
    {
        $role = Role::where('key', 'sales_agent')->sole();
        $target = $this->userWithRole('sales_agent');

        $this->get(route('crm.admin.users.index'))->assertRedirect(route('login'));
        $this->get(route('crm.admin.roles.index'))->assertRedirect(route('login'));
        $this->get(route('crm.admin.api.index'))->assertRedirect(route('login'));
        $this->post(route('crm.admin.users.store'), [])->assertRedirect(route('login'));
        $this->patch(route('crm.admin.users.update', $target), [])->assertRedirect(route('login'));
        $this->patch(route('crm.admin.users.disable', $target))->assertRedirect(route('login'));
        $this->post(route('crm.admin.roles.store'), [])->assertRedirect(route('login'));
        $this->patch(route('crm.admin.roles.update', $role), [])->assertRedirect(route('login'));
        $this->patch(route('crm.admin.roles.sales-financial'), [])->assertRedirect(route('login'));
        $this->patch(route('crm.admin.api.update'), ['enabled' => false])->assertRedirect(route('login'));
    }

    public function test_executive_can_create_custom_role_and_assign_it_for_scoped_customer_access(): void
    {
        $executive = $this->userWithRole('executive');
        $access = Permission::where('key', 'crm.access')->sole();
        $viewAssigned = Permission::where('key', 'crm.customers.view.assigned')->sole();
        $viewContact = Permission::where('key', 'crm.customers.fields.contact.view')->sole();

        $this->actingAs($executive)->get(route('crm.admin.roles.index'))->assertOk();
        $this->post(route('crm.admin.roles.store'), [
            'name' => 'Assigned Reviewer',
            'permission_ids' => [$access->id, $viewAssigned->id],
        ])->assertRedirect(route('crm.admin.roles.index'));

        $customRole = Role::where('name', 'Assigned Reviewer')->sole();
        $this->assertStringStartsWith('custom_', $customRole->key);
        $this->post(route('crm.admin.users.store'), [
            'name' => 'Review User',
            'phone' => '09120000200',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role_ids' => [$customRole->id],
        ])->assertRedirect(route('crm.admin.users.index'));

        $reviewer = User::where('phone', '09120000200')->sole();
        $customer = Customer::factory()->assignedTo($reviewer)->create(['phone' => '555-0191']);
        $this->actingAs($reviewer)->get(route('crm.customers.show', $customer))->assertOk()
            ->assertSeeText($customer->display_name)
            ->assertDontSeeText('555-0191');
        $this->assertFalse($reviewer->fresh()->hasPermission($viewContact->key));

        $this->actingAs($executive)->patch(route('crm.admin.roles.update', $customRole), [
            'name' => 'Assigned Reviewer Updated',
            'permission_ids' => [$access->id, $viewAssigned->id],
        ])->assertRedirect(route('crm.admin.roles.index'));
        $this->assertDatabaseHas('roles', ['id' => $customRole->id, 'name' => 'Assigned Reviewer Updated']);
    }

    public function test_executive_can_edit_and_disable_a_user_and_disabled_access_is_revoked(): void
    {
        $executive = $this->userWithRole('executive');
        $target = $this->userWithRole('sales_agent');
        $role = Role::where('key', 'sales_agent')->sole();

        $this->actingAs($executive)->get(route('crm.admin.users.index'))->assertOk();
        $this->patch(route('crm.admin.users.update', $target), [
            'name' => 'Updated Agent',
            'phone' => '09120000300',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
            'role_ids' => [$role->id],
        ])->assertRedirect(route('crm.admin.users.index'));
        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'name' => 'Updated Agent',
            'phone' => '09120000300',
        ]);

        $this->patch(route('crm.admin.users.disable', $target))->assertRedirect(route('crm.admin.users.index'));
        $this->assertNotNull($target->fresh()->disabled_at);

        $this->actingAs($target->fresh())->get(route('crm.customers.index'))->assertForbidden();
        auth()->logout();
        $this->post(route('crm.login.store'), ['phone' => $target->phone, 'password' => 'new-password-123'])
            ->assertSessionHasErrors('phone');
        $this->assertGuest();
    }

    public function test_executive_can_toggle_sales_manager_purchase_cost_and_profit_permissions(): void
    {
        $executive = $this->userWithRole('executive');
        $manager = $this->userWithRole('sales_manager');
        $purchaseCost = Permission::where('key', 'crm.sales.fields.purchase_cost.view')->sole();
        $profit = Permission::where('key', 'crm.sales.fields.profit.view')->sole();

        $this->actingAs($executive)->patch(route('crm.admin.roles.sales-financial'), [
            'purchase_cost' => true,
            'profit' => true,
        ])->assertRedirect(route('crm.admin.roles.index'));
        $this->assertTrue($manager->fresh()->hasPermission($purchaseCost->key));
        $this->assertTrue($manager->fresh()->hasPermission($profit->key));

        $this->patch(route('crm.admin.roles.sales-financial'), [
            'purchase_cost' => false,
            'profit' => false,
        ])->assertRedirect(route('crm.admin.roles.index'));
        $this->assertFalse($manager->fresh()->hasPermission($purchaseCost->key));
        $this->assertFalse($manager->fresh()->hasPermission($profit->key));
    }

    public function test_executive_can_disable_and_restore_api_access_without_changing_role_scopes(): void
    {
        $executive = $this->userWithRole('executive');
        $manager = $this->userWithRole('sales_manager');
        $finance = $this->userWithRole('finance_specialist');
        $agent = $this->userWithRole('sales_agent');
        $ownCustomer = Customer::factory()->assignedTo($agent)->create();
        $otherCustomer = Customer::factory()->assignedTo($this->userWithRole('sales_agent'))->create();

        $this->actingAs($executive)->get(route('crm.admin.api.index'))->assertOk();

        foreach ([$manager, $finance, $agent] as $user) {
            $this->actingAs($user)->getJson(route('crm.api.customers.index'))->assertOk();
        }
        $this->actingAs($agent)->getJson(route('crm.api.customers.index'))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownCustomer->id)
            ->assertJsonMissing(['id' => $otherCustomer->id]);

        $this->actingAs($executive)->patch(route('crm.admin.api.update'), ['enabled' => false])
            ->assertRedirect(route('crm.admin.api.index'));
        $this->assertDatabaseHas('crm_api_settings', ['id' => 1, 'enabled' => false]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'crm.api.settings_updated']);

        foreach ([$manager, $finance, $agent] as $user) {
            $this->actingAs($user)->getJson(route('crm.api.customers.index'))->assertStatus(503);
        }

        $this->actingAs($executive)->patch(route('crm.admin.api.update'), ['enabled' => true])
            ->assertRedirect(route('crm.admin.api.index'));
        $this->assertDatabaseHas('crm_api_settings', ['id' => 1, 'enabled' => true]);

        foreach ([$manager, $finance, $agent] as $user) {
            $this->actingAs($user)->getJson(route('crm.api.customers.index'))->assertOk();
        }
        $this->actingAs($agent)->getJson(route('crm.api.customers.index'))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownCustomer->id)
            ->assertJsonMissing(['id' => $otherCustomer->id]);
    }

    public function test_executive_can_search_users_by_name_or_phone(): void
    {
        $executive = $this->userWithRole('executive');
        $match = User::factory()->create([
            'name' => 'کاربر نمونه',
            'phone' => '09120000400',
        ]);
        $other = User::factory()->create(['name' => 'کاربر دیگر']);

        foreach (['نمونه', '۰۹۱۲۰۰۰۰۴۰۰', '09120000400'] as $query) {
            $this->actingAs($executive)->get(route('crm.admin.users.index', ['q' => $query]))
                ->assertOk()->assertSee($match->name)->assertDontSee($other->name);
        }

        $this->get(route('crm.admin.users.index', ['q' => '%']))
            ->assertOk()->assertDontSee($match->name)->assertDontSee($other->name);
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
