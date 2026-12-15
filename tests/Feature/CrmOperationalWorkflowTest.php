<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmOperationalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_agent_and_finance_follow_the_linked_communication_follow_up_notification_workflow(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-13 08:00:00 UTC'));
        $manager = $this->userWithRole('sales_manager');
        $agent = $this->userWithRole('sales_agent');
        $finance = $this->userWithRole('finance_specialist');
        $customer = Customer::factory()->assignedTo($agent)->create(['display_name' => 'Northstar Clinic']);

        $this->actingAs($manager)
            ->post(route('crm.customers.interactions.store', $customer), [
                'type' => 'in_person',
                'date' => '1405/09/22',
                'time' => '10:30',
                'subject' => 'Product demonstration meeting',
                'notes' => 'Reviewed requirements and agreed to a phone follow-up.',
                'outcome' => 'needs_follow_up',
                'next_action' => 'Call Northstar about the demonstration',
                'next_kind' => 'phone',
                'next_date' => '1405/09/22',
                'next_time' => '16:00',
                'priority' => 'important',
                'assigned_user_id' => $agent->id,
            ])
            ->assertRedirect(route('crm.customers.show', $customer));

        $interaction = DB::table('customer_interactions')->where('subject', 'Product demonstration meeting')->sole();
        $linkedFollowUp = DB::table('customer_follow_ups')->where('title', 'Call Northstar about the demonstration')->sole();
        $this->assertSame($customer->id, (int) $interaction->customer_id);
        $this->assertSame($interaction->id, (int) $linkedFollowUp->customer_interaction_id);
        $this->assertSame($agent->id, (int) $linkedFollowUp->assigned_user_id);
        $this->assertSame('phone', $linkedFollowUp->kind);

        $this->actingAs($agent)
            ->post(route('crm.customers.follow-ups.store', $customer), [
                'title' => 'Send revised demonstration plan',
                'date' => '1405/09/22',
                'time' => '10:00',
                'kind' => 'action',
                'priority' => 'urgent',
            ])
            ->assertRedirect(route('crm.customers.show', $customer));

        $overdueFollowUp = DB::table('customer_follow_ups')->where('title', 'Send revised demonstration plan')->sole();
        $this->assertSame($agent->id, (int) $overdueFollowUp->assigned_user_id);

        $this->artisan('crm:notify-follow-ups')->assertExitCode(0);
        $this->assertDatabaseHas('crm_follow_up_notifications', [
            'follow_up_id' => $linkedFollowUp->id,
            'user_id' => $agent->id,
            'kind' => 'today',
            'read_at' => null,
        ]);
        $this->assertDatabaseHas('crm_follow_up_notifications', [
            'follow_up_id' => $overdueFollowUp->id,
            'user_id' => $agent->id,
            'kind' => 'overdue',
            'read_at' => null,
        ]);

        $notification = DB::table('crm_follow_up_notifications')
            ->where('follow_up_id', $linkedFollowUp->id)
            ->sole();
        $relatedFollowUpUrl = route('crm.follow-ups.index', [
            'status' => 'all',
            'follow_up_id' => $linkedFollowUp->id,
        ]);
        $this->actingAs($agent)
            ->get(route('crm.notifications.index', ['status' => 'unread']))
            ->assertOk()
            ->assertSeeText('Call Northstar about the demonstration')
            ->assertSee(route('crm.customers.show', $customer), false)
            ->assertSee($relatedFollowUpUrl);

        $this->actingAs($agent)
            ->patch(route('crm.notifications.update', $notification->id), ['read' => 1, 'status' => 'read'])
            ->assertRedirect(route('crm.notifications.index', ['status' => 'read']));
        $this->assertNotNull(DB::table('crm_follow_up_notifications')->where('id', $notification->id)->value('read_at'));
        $this->actingAs($agent)
            ->get(route('crm.notifications.index', ['status' => 'unread']))
            ->assertOk()
            ->assertDontSeeText('Call Northstar about the demonstration');

        $result = 'Customer approved the demonstration plan.';
        $this->actingAs($agent)
            ->patch(route('crm.customers.follow-ups.complete', [$customer, $linkedFollowUp->id]), ['result' => $result])
            ->assertRedirect(route('crm.customers.show', $customer));
        $this->assertDatabaseHas('customer_follow_ups', [
            'id' => $linkedFollowUp->id,
            'completed_by' => $agent->id,
            'result' => $result,
        ]);
        $this->actingAs($agent)
            ->get($relatedFollowUpUrl)
            ->assertOk()
            ->assertSeeText('Call Northstar about the demonstration')
            ->assertSeeText($result)
            ->assertDontSeeText('Send revised demonstration plan');

        $this->actingAs($manager)
            ->get(route('crm.follow-ups.index', ['status' => 'completed']))
            ->assertOk()
            ->assertSeeText('Call Northstar about the demonstration')
            ->assertSeeText($result);
        $this->get(route('crm.customers.show', $customer))
            ->assertOk()
            ->assertSeeText('Product demonstration meeting')
            ->assertSeeText('Call Northstar about the demonstration')
            ->assertSeeText($result);

        $this->actingAs($finance)->get(route('crm.interactions.index'))->assertForbidden();
        $this->get(route('crm.follow-ups.index'))->assertForbidden();
        $this->get(route('crm.notifications.index'))->assertForbidden();
        $this->post(route('crm.customers.follow-ups.store', $customer), [
            'title' => 'Finance must not add a follow-up',
            'date' => '1405/09/22',
            'time' => '17:00',
            'priority' => 'normal',
        ])->assertForbidden();
        $this->assertDatabaseMissing('customer_follow_ups', ['title' => 'Finance must not add a follow-up']);
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
