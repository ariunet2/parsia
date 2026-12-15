<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Role;
use App\Models\SavedReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmSharedInfrastructureTest extends TestCase
{
    use RefreshDatabase;

    public function test_saved_reports_persist_and_are_isolated_to_their_owner(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $otherManager = $this->userWithRole('sales_manager');
        $agent = $this->userWithRole('sales_agent');

        $this->actingAs($manager)->post(route('crm.saved-reports.store'), [
            'name' => 'My agent report',
            'report_type' => 'performance',
            'filters' => ['user_id' => $agent->id],
        ])->assertRedirect(route('crm.bi.index'));

        $savedReport = SavedReport::query()->sole();
        $this->assertSame($manager->id, $savedReport->user_id);
        $this->assertSame(['user_id' => $agent->id], $savedReport->filters);

        $this->get(route('crm.bi.index'))->assertOk()
            ->assertSeeText('My agent report');
        $this->get(route('crm.saved-reports.open', $savedReport))->assertRedirect(
            route('crm.bi.index', ['saved_report' => $savedReport->id]),
        );

        $this->actingAs($otherManager)->get(route('crm.saved-reports.open', $savedReport))->assertNotFound();
        $this->delete(route('crm.saved-reports.destroy', $savedReport))->assertNotFound();
        $this->assertDatabaseHas('saved_reports', ['id' => $savedReport->id, 'user_id' => $manager->id]);
    }

    public function test_login_and_crm_activity_writes_are_recorded_in_the_shared_history(): void
    {
        $agent = $this->userWithRole('sales_agent');
        $customer = Customer::factory()->assignedTo($agent)->create();

        $this->post(route('crm.login.store'), ['phone' => $agent->phone, 'password' => 'password'])
            ->assertRedirect(route('crm.customers.index'));

        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $agent->id,
            'event' => 'session.login',
            'entity_type' => 'session',
        ]);

        $this->post(route('crm.customers.follow-ups.store', $customer), [
            'title' => 'Audit this follow-up',
            'date' => '1405/09/24',
            'time' => '10:00',
            'priority' => 'normal',
        ])->assertRedirect();

        $followUp = \App\Models\CustomerFollowUp::query()->where('title', 'Audit this follow-up')->sole();
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $agent->id,
            'event' => 'model.created',
            'entity_type' => 'CustomerFollowUp',
            'entity_id' => $followUp->id,
        ]);
    }

    public function test_activity_history_is_available_only_to_executives(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $executive = $this->userWithRole('executive');

        ActivityLog::query()->create([
            'actor_id' => $manager->id,
            'event' => 'test.audit.visible',
            'entity_type' => 'test',
            'entity_id' => 1,
            'occurred_at' => now(),
            'metadata' => (object) [],
        ]);

        $this->actingAs($manager)->get(route('crm.activity-history.index'))->assertForbidden();
        $this->actingAs($executive)->get(route('crm.activity-history.index'))->assertOk()
            ->assertSeeText('test.audit.visible');
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
