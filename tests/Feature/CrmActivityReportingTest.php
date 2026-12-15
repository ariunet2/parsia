<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmActivityReportingTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_open_dashboard_and_performance_reports(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $executive = $this->userWithRole('executive');

        $this->actingAs($manager)->get('/crm/dashboard')->assertOk()
            ->assertSee('href="'.route('crm.bi.index').'"', false);
        $this->get('/crm/bi')->assertOk()
            ->assertSee('id="crm-menu"', false)
            ->assertSeeText('عملکرد کارشناسان')
            ->assertSee('href="'.route('crm.customers.index').'"', false)
            ->assertSee('aria-current="page"', false);
        $this->get(route('crm.performance.index'))->assertOk();
        $this->actingAs($executive)->get('/crm/dashboard')->assertOk();
        $this->get(route('crm.performance.index'))->assertOk();
    }

    public function test_dashboard_metrics_count_phone_calls_and_open_overdue_tasks_only(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-13 08:00:00 UTC'));
        $manager = $this->userWithRole('sales_manager');
        $customer = Customer::factory()->create();
        $this->interaction($customer, $manager, 'phone', '2026-12-13 07:00:00', 'A phone call');
        $this->interaction($customer, $manager, 'sms', '2026-12-13 07:10:00', 'A text message');
        $this->interaction($customer, $manager, 'whatsapp', '2026-12-13 07:20:00', 'A WhatsApp message');
        $this->interaction($customer, $manager, 'in_person', '2026-12-13 07:30:00', 'An in person meeting');
        $this->followUp($customer, $manager, 'Open overdue', '2026-12-12 21:00:00');
        $this->followUp($customer, $manager, 'Open due now', '2026-12-13 08:00:00');
        $this->followUp($customer, $manager, 'Completed overdue', '2026-12-12 20:00:00', '2026-12-13 07:00:00');

        $response = $this->actingAs($manager)->get('/crm/dashboard')->assertOk();
        $metrics = $response->viewData('metrics');

        $this->assertSame(1, (int) $metrics['completedCalls']);
        $this->assertSame(1, (int) $metrics['overdue']);
    }

    public function test_dashboard_links_open_lists_for_the_same_activity_kind(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-13 08:00:00 UTC'));
        $manager = $this->userWithRole('sales_manager');
        $customer = Customer::factory()->create();
        $this->interaction($customer, $manager, 'phone', '2026-12-13 07:00:00', 'Recorded phone call');
        $this->interaction($customer, $manager, 'sms', '2026-12-13 07:00:00', 'Recorded text message');
        $this->followUp($customer, $manager, 'Planned phone call', '2026-12-13 09:00:00');
        DB::table('customer_follow_ups')->where('title', 'Planned phone call')->update(['kind' => 'phone']);
        $this->followUp($customer, $manager, 'Planned action', '2026-12-13 09:00:00');

        $phoneFollowUps = route('crm.follow-ups.index', ['status' => 'scheduled', 'kind' => 'phone']);
        $phoneInteractions = route('crm.interactions.index', ['type' => 'phone']);
        $response = $this->actingAs($manager)->get(route('crm.dashboard'))
            ->assertOk()->assertSee($phoneFollowUps)->assertSee($phoneInteractions);

        $this->assertSame(1, $response->viewData('metrics')['plannedCalls']);
        $this->assertSame(1, $response->viewData('metrics')['plannedActions']);
        $this->get($phoneFollowUps)->assertOk()->assertSeeText('Planned phone call')->assertDontSeeText('Planned action');
        $this->get($phoneInteractions)->assertOk()->assertSeeText('Recorded phone call')->assertDontSeeText('Recorded text message');
    }

    public function test_today_metric_uses_the_tehran_calendar_day_boundaries(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-13 12:00:00 UTC'));
        $manager = $this->userWithRole('sales_manager');
        $customer = Customer::factory()->create();
        $this->followUp($customer, $manager, 'Before Tehran day', '2026-12-12 20:29:59');
        $this->followUp($customer, $manager, 'Tehran day starts', '2026-12-12 20:30:00');
        $this->followUp($customer, $manager, 'Tehran day ends', '2026-12-13 20:29:59');
        $this->followUp($customer, $manager, 'After Tehran day', '2026-12-13 20:30:00');

        $response = $this->actingAs($manager)->get('/crm/dashboard')->assertOk();

        $this->assertSame(2, (int) $response->viewData('metrics')['today']);
    }

    public function test_agent_dashboard_metrics_are_limited_to_the_agents_own_customers(): void
    {
        $agent = $this->userWithRole('sales_agent');
        $otherAgent = $this->userWithRole('sales_agent');
        $ownCustomer = Customer::factory()->assignedTo($agent)->create();
        $otherCustomer = Customer::factory()->assignedTo($otherAgent)->create();
        $this->interaction($ownCustomer, $agent, 'phone', '2026-12-13 07:00:00', 'Own call');
        $this->interaction($otherCustomer, $agent, 'phone', '2026-12-13 07:00:00', 'Other call');

        $response = $this->actingAs($agent)->get('/crm/dashboard')->assertOk();

        $this->assertSame(1, (int) $response->viewData('metrics')['completedCalls']);
    }

    public function test_finance_can_see_dashboard_shell_without_activity_but_not_activity_reports_or_follow_ups(): void
    {
        $finance = $this->userWithRole('finance_specialist');
        $response = $this->actingAs($finance)->get('/crm/dashboard')->assertOk();

        $this->assertFalse($response->viewData('canViewActivity'));
        $this->assertSame([], $response->viewData('metrics'));
        $this->get(route('crm.performance.index'))->assertForbidden();
        $response->assertDontSee('href="'.route('crm.bi.index').'"', false);
        $this->get(route('crm.bi.index'))->assertForbidden();
        $this->get(route('crm.follow-ups.index'))->assertForbidden();
    }

    public function test_performance_report_shows_manager_eligible_users_and_optional_configured_targets(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $agent = $this->userWithRole('sales_agent');
        $customer = Customer::factory()->create();
        $this->interaction($customer, $agent, 'phone', '2026-12-13 07:00:00', 'Counted call');
        $this->followUp($customer, $agent, 'Open overdue follow-up', '2026-12-12 20:00:00');

        $response = $this->actingAs($manager)->get(route('crm.performance.index'))->assertOk();
        $experts = collect($response->viewData('experts'));
        $agentRow = $experts->firstWhere('id', $agent->id);

        $this->assertNotNull($agentRow);
        $this->assertSame(1, (int) $agentRow->call_count);
        $this->assertSame(1, (int) $agentRow->overdue_count);
        $this->assertArrayNotHasKey($agent->id, $response->viewData('suggestedTargets'));

        config(['crm.suggested_targets' => [
            $agent->id => ['call_count' => 12, 'overdue_count' => 3],
        ]]);
        $response = $this->get(route('crm.performance.index'))->assertOk();
        $this->assertSame(['call_count' => 12, 'overdue_count' => 3], data_get($response->viewData('suggestedTargets'), $agent->id));
    }

    public function test_agent_performance_report_contains_only_the_agent_row(): void
    {
        $agent = $this->userWithRole('sales_agent');
        $otherAgent = $this->userWithRole('sales_agent');

        $response = $this->actingAs($agent)->get(route('crm.bi.index'))->assertOk();
        $expertIds = collect($response->viewData('experts'))->pluck('id')->map(fn ($id) => (int) $id)->all();

        $this->assertSame([$agent->id], $expertIds);
        $this->assertNotContains($otherAgent->id, $expertIds);
    }

    public function test_manager_follow_up_assignee_filter_returns_only_the_selected_assignees_tasks(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $agent = $this->userWithRole('sales_agent');
        $otherAgent = $this->userWithRole('sales_agent');
        $customer = Customer::factory()->create();
        $this->followUp($customer, $agent, 'Selected agent task', '2026-12-14 08:00:00');
        $this->followUp($customer, $otherAgent, 'Other agent task', '2026-12-14 08:00:00');

        $response = $this->actingAs($manager)
            ->get(route('crm.follow-ups.index', ['assigned_user_id' => $agent->id]))
            ->assertOk();

        $response->assertSeeText('Selected agent task')->assertDontSeeText('Other agent task');
        $this->assertSame($agent->id, (int) $response->viewData('assigneeId'));

        $this->get('/crm/follow-ups?status=open&q=&assigned_user_id=&kind=')
            ->assertOk()->assertSeeText('Selected agent task')->assertSeeText('Other agent task');
    }

    public function test_agent_cannot_apply_a_manager_assignee_filter(): void
    {
        $agent = $this->userWithRole('sales_agent');
        $otherAgent = $this->userWithRole('sales_agent');

        $this->actingAs($agent)
            ->get(route('crm.follow-ups.index', ['assigned_user_id' => $otherAgent->id]))
            ->assertForbidden();
    }

    public function test_follow_ups_have_explicit_phone_and_action_kinds_with_action_as_the_legacy_default(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $customer = Customer::factory()->create();

        $this->actingAs($manager)->post(route('crm.customers.interactions.store', $customer), [
            'type' => 'phone',
            'date' => '1405/09/22',
            'time' => '10:00',
            'subject' => 'Call with next step',
            'outcome' => 'successful',
            'next_action' => 'Call about quote',
            'next_kind' => 'phone',
            'next_date' => '1405/09/23',
            'next_time' => '10:00',
        ])->assertRedirect();

        $this->post(route('crm.customers.follow-ups.store', $customer), [
            'title' => 'Standalone action',
            'date' => '1405/09/23',
            'time' => '11:00',
            'priority' => 'normal',
        ])->assertRedirect();

        $phoneLinked = DB::table('customer_follow_ups')->where('title', 'Call about quote')->sole();
        $standalone = DB::table('customer_follow_ups')->where('title', 'Standalone action')->sole();
        $this->assertSame('phone', $phoneLinked->kind);
        $this->assertSame('action', $standalone->kind);

        DB::table('customer_follow_ups')->insert([
            'customer_id' => $customer->id,
            'assigned_user_id' => $manager->id,
            'title' => 'Historical action',
            'due_at' => '2026-12-14 08:00:00',
            'priority' => 'normal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertDatabaseHas('customer_follow_ups', ['title' => 'Historical action', 'kind' => 'action']);
    }

    private function interaction(Customer $customer, User $user, string $type, string $occurredAt, string $subject): void
    {
        DB::table('customer_interactions')->insert([
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'type' => $type,
            'occurred_at' => $occurredAt,
            'subject' => $subject,
            'outcome' => 'successful',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function followUp(Customer $customer, User $assignee, string $title, string $dueAt, ?string $completedAt = null): void
    {
        DB::table('customer_follow_ups')->insert([
            'customer_id' => $customer->id,
            'assigned_user_id' => $assignee->id,
            'title' => $title,
            'due_at' => $dueAt,
            'priority' => 'normal',
            'completed_at' => $completedAt,
            'completed_by' => $completedAt === null ? null : $assignee->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
