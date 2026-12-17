<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmUiRedesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_bi_web_pages_render_for_manager_with_nested_menu(): void
    {
        $manager = $this->userWithRole('sales_manager');

        DB::table('permission_role')->insertOrIgnore([
            'role_id' => Role::where('key', 'sales_manager')->value('id'),
            'permission_id' => DB::table('permissions')->where('key', 'crm.sales.fields.purchase_cost.view')->value('id'),
        ]);
        $manager = $manager->fresh();

        foreach ([
            'crm.bi.overview',
            'crm.bi.sales',
            'crm.bi.purchase',
            'crm.bi.customers',
            'crm.bi.rfm',
            'crm.bi.alerts',
            'crm.bi.campaigns',
        ] as $routeName) {
            $this->actingAs($manager)
                ->get(route($routeName))
                ->assertOk()
                ->assertSee('id="crm-menu"', false);
        }
    }

    public function test_customers_index_supports_search_filter(): void
    {
        $manager = $this->userWithRole('sales_manager');
        Customer::create(['display_name' => 'شرکت سپهر انرژی', 'city' => 'تهران']);
        Customer::create(['display_name' => 'بازرگانی پارس', 'city' => 'شیراز']);

        $this->actingAs($manager)
            ->get(route('crm.customers.index', ['q' => 'سپهر']))
            ->assertOk()
            ->assertSee('شرکت سپهر انرژی')
            ->assertDontSee('بازرگانی پارس');
    }

    public function test_customer_profile_renders_jalali_date_for_notes(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $customer = Customer::create(['display_name' => 'مشتری تست شمسی']);
        $note = $customer->notes()->create([
            'user_id' => $manager->id,
            'body' => 'یادداشت آزمایشی',
        ]);
        $note->forceFill(['created_at' => '2026-12-16 10:30:00'])->save();

        $this->actingAs($manager)
            ->get(route('crm.customers.show', $customer))
            ->assertOk()
            ->assertSee('یادداشت آزمایشی')
            ->assertSee('۱۴۰۵/۰۹/۲۵');
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
