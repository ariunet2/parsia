<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmFollowUpNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_generates_tehran_today_and_overdue_notices_once_and_preserves_read_state(): void
    {
        $agent = $this->userWithRole('sales_agent');
        $customer = Customer::factory()->create(['assigned_user_id' => $agent->id]);
        $exactlyNow = $this->followUp($customer, $agent, 'Due now', '2026-12-13 08:00:00');
        $earlierToday = $this->followUp($customer, $agent, 'Earlier today', '2026-12-13 07:59:59');
        $laterToday = $this->followUp($customer, $agent, 'Later today', '2026-12-13 12:30:00');
        $tomorrow = $this->followUp($customer, $agent, 'Tomorrow', '2026-12-13 21:00:00');
        $completed = $this->followUp($customer, $agent, 'Already completed', '2026-12-13 07:00:00', '2026-12-13 07:30:00');

        $this->travelTo(new \DateTimeImmutable('2026-12-13 08:00:00 UTC'));

        $this->artisan('crm:notify-follow-ups')->assertExitCode(0);

        $this->assertDatabaseHas('crm_follow_up_notifications', [
            'follow_up_id' => $exactlyNow,
            'user_id' => $agent->id,
            'kind' => 'today',
        ]);
        $this->assertDatabaseHas('crm_follow_up_notifications', [
            'follow_up_id' => $laterToday,
            'user_id' => $agent->id,
            'kind' => 'today',
        ]);
        $this->assertDatabaseHas('crm_follow_up_notifications', [
            'follow_up_id' => $earlierToday,
            'user_id' => $agent->id,
            'kind' => 'overdue',
        ]);
        $this->assertDatabaseMissing('crm_follow_up_notifications', ['follow_up_id' => $tomorrow]);
        $this->assertDatabaseMissing('crm_follow_up_notifications', ['follow_up_id' => $completed]);
        $this->assertDatabaseCount('crm_follow_up_notifications', 3);

        $notification = DB::table('crm_follow_up_notifications')->where('follow_up_id', $laterToday)->sole();
        DB::table('crm_follow_up_notifications')->where('id', $notification->id)->update(['read_at' => '2026-12-13 08:10:00']);

        $this->artisan('crm:notify-follow-ups')->assertExitCode(0);

        $this->assertDatabaseCount('crm_follow_up_notifications', 3);
        $this->assertDatabaseHas('crm_follow_up_notifications', [
            'id' => $notification->id,
            'read_at' => '2026-12-13 08:10:00',
        ]);
    }

    public function test_late_initial_scan_creates_only_overdue_and_recipient_scope_is_rechecked(): void
    {
        $agent = $this->userWithRole('sales_agent');
        $otherAgent = $this->userWithRole('sales_agent');
        $mixedRoleUser = User::factory()->create();
        $mixedRoleUser->roles()->attach([
            Role::where('key', 'sales_agent')->sole()->id,
            Role::where('key', 'finance_specialist')->sole()->id,
        ]);

        $customer = Customer::factory()->create(['assigned_user_id' => $agent->id]);
        $overdue = $this->followUp($customer, $agent, 'Late scan overdue', '2026-12-13 12:30:00');
        $mixedCustomer = Customer::factory()->create(['assigned_user_id' => $otherAgent->id]);
        $outsideActivityScope = $this->followUp($mixedCustomer, $mixedRoleUser, 'Outside assigned activity scope', '2026-12-13 12:30:00');

        $this->travelTo(new \DateTimeImmutable('2026-12-13 21:00:00 UTC'));
        $this->artisan('crm:notify-follow-ups')->assertExitCode(0);

        $this->assertDatabaseHas('crm_follow_up_notifications', [
            'follow_up_id' => $overdue,
            'user_id' => $agent->id,
            'kind' => 'overdue',
        ]);
        $this->assertDatabaseMissing('crm_follow_up_notifications', ['follow_up_id' => $overdue, 'kind' => 'today']);
        $this->assertDatabaseMissing('crm_follow_up_notifications', ['follow_up_id' => $outsideActivityScope]);
        $this->assertDatabaseCount('crm_follow_up_notifications', 1);

        $this->assertNotSame($agent->id, $otherAgent->id);
    }

    public function test_notification_center_renders_links_preserves_completed_history_and_only_updates_own_scoped_alerts(): void
    {
        $agent = $this->userWithRole('sales_agent');
        $otherAgent = $this->userWithRole('sales_agent');
        $finance = $this->userWithRole('finance_specialist');
        $customer = Customer::factory()->create(['display_name' => 'Notification customer', 'assigned_user_id' => $agent->id]);
        $followUp = $this->followUp($customer, $agent, 'Visible completed result', '2026-12-13 12:30:00', '2026-12-13 08:30:00');
        DB::table('customer_follow_ups')->where('id', $followUp)->update(['result' => 'Customer confirmed the delivery date.']);
        $notification = $this->notification($followUp, $agent, 'today');
        $otherNotification = $this->notification($followUp, $otherAgent, 'today');
        $this->followUp($customer, $agent, 'Unrelated open follow-up', '2026-12-13 14:30:00');
        $reportUrl = route('crm.follow-ups.index', ['status' => 'all', 'follow_up_id' => $followUp]);

        $this->actingAs($agent)
            ->get(route('crm.notifications.index', ['status' => 'all']))
            ->assertOk()
            ->assertSeeText('Visible completed result')
            ->assertSee(route('crm.customers.show', $customer), false)
            ->assertSee($reportUrl);
        $this->get($reportUrl)
            ->assertOk()
            ->assertSeeText('Customer confirmed the delivery date.')
            ->assertDontSeeText('Unrelated open follow-up');
        $this->actingAs($otherAgent)->get($reportUrl)->assertOk()->assertDontSeeText('Visible completed result');
        $this->actingAs($finance)->get($reportUrl)->assertForbidden();
        $this->actingAs($agent)
            ->get(route('crm.notifications.index', ['status' => 'unread']))
            ->assertOk()
            ->assertSeeText('Visible completed result');
        $this->actingAs($agent)
            ->get(route('crm.notifications.index', ['status' => 'read']))
            ->assertOk()
            ->assertDontSeeText('Visible completed result');

        $this->actingAs($agent)
            ->patch(route('crm.notifications.update', $notification), ['read' => 1, 'status' => 'read'])
            ->assertRedirect(route('crm.notifications.index', ['status' => 'read']));
        $this->assertNotNull(DB::table('crm_follow_up_notifications')->where('id', $notification)->value('read_at'));
        $this->actingAs($agent)
            ->get(route('crm.notifications.index', ['status' => 'read']))
            ->assertOk()
            ->assertSeeText('Visible completed result');
        $this->actingAs($agent)
            ->get(route('crm.notifications.index', ['status' => 'unread']))
            ->assertOk()
            ->assertDontSeeText('Visible completed result');

        $this->actingAs($agent)
            ->patch(route('crm.notifications.update', $notification), ['read' => 0, 'status' => 'unread'])
            ->assertRedirect(route('crm.notifications.index', ['status' => 'unread']));
        $this->assertNull(DB::table('crm_follow_up_notifications')->where('id', $notification)->value('read_at'));

        $this->actingAs($agent)
            ->patch(route('crm.notifications.update', $otherNotification), ['read' => 1])
            ->assertNotFound();
        $this->assertNull(DB::table('crm_follow_up_notifications')->where('id', $otherNotification)->value('read_at'));

        $this->actingAs($finance)->get(route('crm.notifications.index'))->assertForbidden();

        $mixedRoleUser = User::factory()->create();
        $mixedRoleUser->roles()->attach([
            Role::where('key', 'sales_agent')->sole()->id,
            Role::where('key', 'finance_specialist')->sole()->id,
        ]);
        $mixedCustomer = Customer::factory()->create(['assigned_user_id' => $mixedRoleUser->id]);
        $mixedFollowUp = $this->followUp($mixedCustomer, $mixedRoleUser, 'Reassigned customer alert', '2026-12-13 12:30:00');
        $mixedNotification = $this->notification($mixedFollowUp, $mixedRoleUser, 'today');
        $mixedCustomer->update(['assigned_user_id' => $otherAgent->id]);

        $this->actingAs($mixedRoleUser)
            ->get(route('crm.notifications.index'))
            ->assertOk()
            ->assertDontSeeText('Reassigned customer alert');
        $this->actingAs($mixedRoleUser)
            ->patch(route('crm.notifications.update', $mixedNotification), ['read' => 1])
            ->assertNotFound();
        $this->assertNull(DB::table('crm_follow_up_notifications')->where('id', $mixedNotification)->value('read_at'));
    }

    private function followUp(Customer $customer, User $assignee, string $title, string $dueAt, ?string $completedAt = null): int
    {
        return (int) DB::table('customer_follow_ups')->insertGetId([
            'customer_id' => $customer->id,
            'assigned_user_id' => $assignee->id,
            'title' => $title,
            'due_at' => $dueAt,
            'priority' => 'important',
            'completed_at' => $completedAt,
            'completed_by' => $completedAt === null ? null : $assignee->id,
            'result' => $completedAt === null ? null : 'Completion result',
            'created_at' => '2026-12-13 08:00:00',
            'updated_at' => '2026-12-13 08:00:00',
        ]);
    }

    private function notification(int $followUpId, User $recipient, string $kind): int
    {
        return (int) DB::table('crm_follow_up_notifications')->insertGetId([
            'follow_up_id' => $followUpId,
            'user_id' => $recipient->id,
            'kind' => $kind,
            'notified_at' => '2026-12-13 08:00:00',
            'read_at' => null,
        ]);
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
