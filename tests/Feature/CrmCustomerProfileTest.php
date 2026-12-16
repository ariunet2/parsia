<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerProfileOption;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmCustomerProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_agent_can_create_and_edit_own_customer_with_unique_mobile_and_add_notes(): void
    {
        $agent = $this->userWithRole('sales_agent');
        $this->actingAs($agent)->get(route('crm.customers.create'))->assertOk();
        $this->post(route('crm.customers.store'), [
            'company_name' => 'Customer company',
            'mobile' => '+98 912 345 6789',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $customer = Customer::where('company_name', 'Customer company')->sole();
        $this->assertNotEmpty($customer->customer_code);
        $this->assertSame('09123456789', $customer->mobile);
        $this->assertSame($agent->id, $customer->assigned_user_id);
        $this->post(route('crm.customers.store'), [
            'first_name' => 'Another customer',
            'mobile' => '۰۹۱۲۳۴۵۶۷۸۹',
        ])->assertSessionHasErrors('mobile');
        $this->get(route('crm.customers.edit', $customer))->assertOk()->assertSee('value="PATCH"', false);
        $this->patch(route('crm.customers.update', $customer), [
            'company_name' => 'Updated company',
            'mobile' => $customer->mobile,
            'city' => 'شیراز',
            'region' => 'مرکز',
        ])->assertSessionHasNoErrors()->assertRedirect(route('crm.customers.show', $customer));
        $this->assertSame('شیراز', $customer->refresh()->city);
        $this->post(route('crm.customers.notes.store', $customer), ['body' => 'Customer note'])->assertRedirect();
        $this->get(route('crm.customers.show', $customer))->assertOk()->assertSee('Customer note');
        $this->actingAs($this->userWithRole('sales_agent'))->get(route('crm.customers.edit', $customer))->assertForbidden();
        $this->actingAs($this->userWithRole('finance_specialist'))->get(route('crm.customers.create'))->assertForbidden();
    }

    public function test_catalog_manager_can_create_and_disable_a_custom_field(): void
    {
        $this->actingAs($this->userWithRole('sales_manager'));
        $this->get(route('crm.customers.catalog.index'))->assertOk();
        $this->post(route('crm.customers.catalog.store'), [
            'kind' => 'field', 'name' => 'Preferred contact', 'field_type' => 'select',
            'choices' => "Phone\nVisit", 'is_required' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $field = CustomerProfileOption::where('name', 'Preferred contact')->sole();
        $this->assertTrue($field->is_active);
        $this->get(route('crm.customers.create'))->assertOk()->assertSee('Preferred contact');
        $this->post(route('crm.customers.store'), ['first_name' => 'New customer'])
            ->assertSessionHasErrors("profile.fields.{$field->id}");
        $this->patch(route('crm.customers.catalog.update', $field), [
            'name' => $field->name, 'choices' => "Phone\nVisit", 'is_active' => '0',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse($field->refresh()->is_active);
        $this->get(route('crm.customers.create'))->assertOk()->assertDontSee('Preferred contact');
        $this->actingAs($this->userWithRole('sales_agent'))->get(route('crm.customers.catalog.index'))->assertForbidden();
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
