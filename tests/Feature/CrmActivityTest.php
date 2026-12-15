<?php

namespace Tests\Feature;

use App\Crm\Activity\ActivityTime;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_accepts_every_interaction_type_and_outcome_and_creates_a_linked_next_action(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $customer = Customer::factory()->create();
        $types = ['phone', 'sms', 'whatsapp', 'in_person'];
        $outcomes = ['successful', 'no_answer', 'needs_follow_up', 'other'];

        foreach ($types as $typeIndex => $type) {
            foreach ($outcomes as $outcomeIndex => $outcome) {
                $subject = "Contact {$type} {$outcome}";
                $payload = [
                    'type' => $type,
                    'date' => '1405/09/22',
                    'time' => '10:15',
                    'subject' => $subject,
                    'notes' => 'Discussed the current order.',
                    'outcome' => $outcome,
                ];

                if ($typeIndex === 3 && $outcomeIndex === 2) {
                    $payload['date'] = '۱۴۰۵/۰۹/۲۲';
                } elseif ($typeIndex === 3 && $outcomeIndex === 3) {
                    $payload['date'] = '١٤٠٥/٠٩/٢٢';
                }

                if ($typeIndex === 0 && $outcomeIndex === 0) {
                    $payload += [
                        'next_action' => 'Send the updated quotation',
                        'next_date' => '1405/09/23',
                        'next_time' => '12:00',
                        'priority' => 'urgent',
                        'assigned_user_id' => $manager->id,
                    ];
                }

                $this->actingAs($manager)
                    ->post(route('crm.customers.interactions.store', $customer), $payload)
                    ->assertRedirect();
            }
        }

        $this->assertDatabaseCount('customer_interactions', 16);
        $this->assertDatabaseCount('customer_follow_ups', 1);

        $interaction = DB::table('customer_interactions')->where('subject', 'Contact phone successful')->sole();
        $this->assertSame($manager->id, (int) $interaction->user_id);
        $this->assertSame('2026-12-13 06:45:00', CarbonImmutable::parse($interaction->occurred_at, 'UTC')->utc()->toDateTimeString());
        foreach (['needs_follow_up', 'other'] as $outcome) {
            $occurredAt = DB::table('customer_interactions')->where('subject', 'Contact in_person '.$outcome)->value('occurred_at');
            $this->assertSame('2026-12-13 06:45:00', CarbonImmutable::parse($occurredAt, 'UTC')->utc()->toDateTimeString());
        }

        $followUp = DB::table('customer_follow_ups')->sole();
        $this->assertSame($customer->id, (int) $followUp->customer_id);
        $this->assertSame($interaction->id, (int) $followUp->customer_interaction_id);
        $this->assertSame('Send the updated quotation', $followUp->title);
        $this->assertSame('urgent', $followUp->priority);
        $this->assertSame('2026-12-14 08:30:00', CarbonImmutable::parse($followUp->due_at, 'UTC')->utc()->toDateTimeString());
    }

    public function test_standalone_task_and_invalid_or_partial_dates_are_handled_without_partial_writes(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $customer = Customer::factory()->create();

        $this->actingAs($manager)
            ->post(route('crm.customers.follow-ups.store', $customer), [
                'title' => 'Call about delivery',
                'date' => '1405/09/22',
                'time' => '14:00',
                'priority' => 'important',
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('customer_interactions', 0);
        $this->assertDatabaseCount('customer_follow_ups', 1);
        $this->assertDatabaseHas('customer_follow_ups', [
            'customer_id' => $customer->id,
            'customer_interaction_id' => null,
            'title' => 'Call about delivery',
            'due_at' => '2026-12-13 10:30:00',
            'priority' => 'important',
        ]);

        $this->post(route('crm.customers.interactions.store', $customer), [
            'type' => 'phone',
            'date' => '1405/12/30',
            'time' => '10:00',
            'subject' => 'Invalid leap date',
            'outcome' => 'successful',
        ])->assertSessionHasErrors('date');

        $this->post(route('crm.customers.interactions.store', $customer), [
            'type' => 'phone',
            'date' => '1405/09/22',
            'time' => '10:00',
            'subject' => 'Incomplete next action',
            'outcome' => 'successful',
            'next_action' => 'Send a document',
            'next_date' => '1405/09/23',
        ])->assertSessionHasErrors(['next_time' => 'برای ثبت اقدام بعدی، «ساعت اقدام بعدی» را وارد کنید.']);

        $this->assertDatabaseCount('customer_interactions', 0);
        $this->assertDatabaseCount('customer_follow_ups', 1);
    }

    public function test_activity_permissions_enforce_assigned_scope_and_reject_finance_access(): void
    {
        $agent = $this->userWithRole('sales_agent');
        $otherAgent = $this->userWithRole('sales_agent');
        $ownCustomer = Customer::factory()->assignedTo($agent)->create();
        $otherCustomer = Customer::factory()->assignedTo($otherAgent)->create();
        $manager = $this->userWithRole('sales_manager');

        $this->actingAs($agent)
            ->post(route('crm.customers.follow-ups.store', $ownCustomer), [
                'title' => 'Assigned task',
                'date' => '1405/09/23',
                'time' => '09:00',
                'priority' => 'normal',
            ])
            ->assertRedirect();

        $this->post(route('crm.customers.follow-ups.store', $otherCustomer), [
            'title' => 'Out of scope task',
            'date' => '1405/09/23',
            'time' => '09:00',
            'priority' => 'normal',
        ])->assertForbidden();

        $this->post(route('crm.customers.follow-ups.store', $ownCustomer), [
            'title' => 'Cannot assign to another agent',
            'date' => '1405/09/23',
            'time' => '09:00',
            'priority' => 'normal',
            'assigned_user_id' => $otherAgent->id,
        ])->assertForbidden();

        $this->actingAs($agent)->get(route('crm.follow-ups.index', ['status' => 'open']))
            ->assertOk()->assertSeeText('Assigned task')->assertDontSeeText('Out of scope task');

        $this->actingAs($manager)->get(route('crm.follow-ups.index', ['status' => 'open']))
            ->assertOk()->assertSeeText('Assigned task');

        $this->actingAs($manager)->post(route('crm.customers.follow-ups.store', $ownCustomer), [
            'title' => 'Assign to an inaccessible agent',
            'date' => '1405/09/23',
            'time' => '09:00',
            'priority' => 'normal',
            'assigned_user_id' => $otherAgent->id,
        ])->assertSessionHasErrors('assigned_user_id');
        $this->assertDatabaseMissing('customer_follow_ups', ['title' => 'Assign to an inaccessible agent']);

        $finance = $this->userWithRole('finance_specialist');
        $this->actingAs($finance)->get(route('crm.interactions.index'))->assertForbidden();
        $this->get(route('crm.follow-ups.index'))->assertForbidden();
        $this->get(route('crm.customers.show', $ownCustomer))->assertOk()
            ->assertDontSeeText('Assigned task');
        $this->post(route('crm.customers.follow-ups.store', $ownCustomer), [
            'title' => 'Finance write attempt',
            'date' => '1405/09/23',
            'time' => '09:00',
            'priority' => 'normal',
        ])->assertForbidden();
    }

    public function test_manager_can_assign_and_complete_a_task_once_without_overwriting_result(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $assignee = $this->userWithRole('sales_agent');
        $customer = Customer::factory()->assignedTo($assignee)->create();

        $this->actingAs($manager)->post(route('crm.customers.follow-ups.store', $customer), [
            'title' => 'Confirm stock',
            'date' => '1405/09/23',
            'time' => '09:00',
            'priority' => 'important',
            'assigned_user_id' => $assignee->id,
        ])->assertRedirect();

        $followUp = DB::table('customer_follow_ups')->sole();
        $this->assertSame($assignee->id, (int) $followUp->assigned_user_id);

        $completedList = route('crm.follow-ups.index', ['status' => 'completed']);
        $completionUrl = route('crm.customers.follow-ups.complete', [$customer, $followUp->id]);
        $this->actingAs($assignee)
            ->patch($completionUrl, ['result' => 'Stock confirmed'], ['Referer' => $completedList])
            ->assertRedirect($completedList);
        $completedAt = DB::table('customer_follow_ups')->value('completed_at');
        $this->assertNotNull($completedAt);
        $this->assertDatabaseHas('customer_follow_ups', [
            'id' => $followUp->id,
            'completed_by' => $assignee->id,
            'result' => 'Stock confirmed',
        ]);

        $this->patch($completionUrl, ['result' => 'Overwritten'], ['Referer' => route('crm.customers.index')])
            ->assertRedirect(route('crm.customers.show', $customer));
        $this->assertSame($completedAt, DB::table('customer_follow_ups')->value('completed_at'));
        $this->assertDatabaseHas('customer_follow_ups', [
            'id' => $followUp->id,
            'result' => 'Stock confirmed',
        ]);
        $this->get(route('crm.follow-ups.index', ['status' => 'completed']))
            ->assertOk()->assertSeeText('Stock confirmed');

        $otherCustomer = Customer::factory()->create();
        $this->patch(route('crm.customers.follow-ups.complete', [$otherCustomer, $followUp->id]), ['result' => 'Wrong customer'])
            ->assertNotFound();
    }

    public function test_follow_up_filters_separate_today_overdue_planned_completed_and_open_tasks(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-13 12:00:00 UTC'));
        $manager = $this->userWithRole('sales_manager');
        $customer = Customer::factory()->create();

        foreach ([
            ['Today task', '1405/09/22', 'normal'],
            ['Earlier today task', '1405/09/22', 'important'],
            ['Overdue task', '1405/09/21', 'normal'],
            ['Planned task', '1405/09/23', 'important'],
            ['Completed task', '1405/09/22', 'normal'],
        ] as [$title, $date, $priority]) {
            $time = match ($title) {
                'Earlier today task' => '09:00',
                'Today task' => '16:00',
                default => '10:00',
            };
            $this->actingAs($manager)
                ->post(route('crm.customers.follow-ups.store', $customer), [
                    'title' => $title,
                    'date' => $date,
                    'time' => $time,
                    'priority' => $priority,
                ])
                ->assertRedirect();
        }

        DB::table('customer_follow_ups')->where('title', 'Completed task')->update([
            'completed_at' => '2026-12-13 09:00:00',
            'completed_by' => $manager->id,
            'result' => 'Done',
        ]);

        $filters = [
            'today' => ['Today task', 'Earlier today task'],
            'overdue' => ['Overdue task', 'Earlier today task'],
            'planned' => ['Planned task'],
            'completed' => ['Completed task'],
            'open' => ['Today task', 'Earlier today task', 'Overdue task', 'Planned task'],
        ];

        foreach ($filters as $status => $expectedTitles) {
            $response = $this->actingAs($manager)->get(route('crm.follow-ups.index', ['status' => $status]))->assertOk();

            foreach ($expectedTitles as $title) {
                $response->assertSeeText($title);
            }

            foreach (array_diff(['Today task', 'Overdue task', 'Planned task', 'Completed task'], $expectedTitles) as $excludedTitle) {
                $response->assertDontSeeText($excludedTitle);
            }
        }
    }

    public function test_activity_summary_uses_latest_phone_latest_interaction_and_earliest_open_task(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $customer = Customer::factory()->create();

        DB::table('customer_interactions')->insert([
            [
                'customer_id' => $customer->id,
                'user_id' => $manager->id,
                'type' => 'phone',
                'occurred_at' => '2026-12-12 07:00:00',
                'subject' => 'Older phone call',
                'outcome' => 'successful',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'customer_id' => $customer->id,
                'user_id' => $manager->id,
                'type' => 'phone',
                'occurred_at' => '2026-12-13 07:00:00',
                'subject' => 'Most recent phone call',
                'outcome' => 'successful',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'customer_id' => $customer->id,
                'user_id' => $manager->id,
                'type' => 'whatsapp',
                'occurred_at' => '2026-12-13 08:00:00',
                'subject' => 'Most recent communication',
                'outcome' => 'needs_follow_up',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('customer_follow_ups')->insert([
            [
                'customer_id' => $customer->id,
                'assigned_user_id' => $manager->id,
                'title' => 'Earliest overdue action',
                'due_at' => '2026-12-12 06:30:00',
                'priority' => 'normal',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'customer_id' => $customer->id,
                'assigned_user_id' => $manager->id,
                'title' => 'Later planned action',
                'due_at' => '2026-12-14 06:30:00',
                'priority' => 'normal',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->actingAs($manager)->get(route('crm.customers.show', $customer))->assertOk();
        $response->assertSeeText('Most recent communication')
            ->assertSeeText('Earliest overdue action')
            ->assertSeeText(ActivityTime::format(new \DateTimeImmutable('2026-12-13 07:00:00 UTC')));
        preg_match('/<section aria-labelledby="activity-summary-title">(.*?)<\/section>/s', $response->getContent(), $summaryMatches);
        $this->assertNotEmpty($summaryMatches[1] ?? null, 'The customer page should render an activity summary section.');
        $summaryText = html_entity_decode(strip_tags($summaryMatches[1]));
        $this->assertStringContainsString('Earliest overdue action', $summaryText);
        $this->assertStringNotContainsString('Later planned action', $summaryText);
    }

    public function test_activity_visibility_does_not_inherit_broader_customer_scope_from_another_role(): void
    {
        $mixedUser = $this->userWithRole('sales_agent');
        $mixedUser->roles()->attach(Role::where('key', 'finance_specialist')->sole());
        $ownCustomer = Customer::factory()->assignedTo($mixedUser)->create();
        $otherCustomer = Customer::factory()->create();

        foreach ([[$ownCustomer, 'Own scoped interaction'], [$otherCustomer, 'Out of activity scope']] as [$customer, $subject]) {
            DB::table('customer_interactions')->insert([
                'customer_id' => $customer->id,
                'user_id' => $mixedUser->id,
                'type' => 'phone',
                'occurred_at' => '2026-12-13 07:00:00',
                'subject' => $subject,
                'outcome' => 'successful',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($mixedUser)->get(route('crm.interactions.index'))->assertOk()
            ->assertSeeText('Own scoped interaction')
            ->assertDontSeeText('Out of activity scope');

        $finance = $this->userWithRole('finance_specialist');
        $financeCustomer = Customer::factory()->create(['phone' => '555-0909']);
        DB::table('customer_interactions')->insert([
            'customer_id' => $financeCustomer->id,
            'user_id' => $finance->id,
            'type' => 'phone',
            'occurred_at' => '2026-12-13 07:00:00',
            'subject' => 'Finance hidden interaction',
            'outcome' => 'successful',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($finance)->get(route('crm.customers.show', $financeCustomer))->assertOk()
            ->assertDontSeeText('Finance hidden interaction')
            ->assertDontSeeText('555-0909');
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
