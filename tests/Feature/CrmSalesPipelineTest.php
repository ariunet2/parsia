<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Role;
use App\Models\SalesOpportunity;
use App\Models\SalesPipeline;
use App\Models\SalesStage;
use App\Models\SalesStageVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmSalesPipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_create_pipeline_reorder_stages_and_delete_a_stage_with_open_opportunities(): void
    {
        $manager = $this->userWithRole('sales_manager');
        $agent = $this->userWithRole('sales_agent');
        $customer = Customer::factory()->assignedTo($agent)->create();

        $this->actingAs($manager)->post(route('crm.pipeline.store'), ['name' => 'Renewals'])
            ->assertRedirect();

        $pipeline = SalesPipeline::where('name', 'Renewals')->sole();
        $this->post(route('crm.pipeline.stages.store'), ['pipeline_id' => $pipeline->id, 'name' => 'Qualified'])
            ->assertRedirect(route('crm.pipeline.index', ['pipeline_id' => $pipeline->id]));
        $this->post(route('crm.pipeline.stages.store'), ['pipeline_id' => $pipeline->id, 'name' => 'Proposal'])
            ->assertRedirect(route('crm.pipeline.index', ['pipeline_id' => $pipeline->id]));
        $stages = SalesStage::where('sales_pipeline_id', $pipeline->id)->orderBy('position')->get();
        $this->assertCount(2, $stages);

        $this->put(route('crm.pipeline.stages.order'), [
            'pipeline_id' => $pipeline->id,
            'stages' => [$stages[1]->id, $stages[0]->id],
        ])->assertRedirect(route('crm.pipeline.index', ['pipeline_id' => $pipeline->id]));
        $this->assertSame([$stages[1]->id, $stages[0]->id], SalesStage::where('sales_pipeline_id', $pipeline->id)
            ->orderBy('position')->pluck('id')->all());

        $opportunity = SalesOpportunity::create([
            'customer_id' => $customer->id,
            'assigned_to' => $agent->id,
            'sales_stage_id' => $stages[1]->id,
            'products' => ['Annual support'],
            'status' => 'open',
        ]);
        $this->delete(route('crm.pipeline.stages.destroy', $stages[1]), ['destination_stage_id' => $stages[0]->id])
            ->assertRedirect(route('crm.pipeline.index', ['pipeline_id' => $pipeline->id]));

        $this->assertDatabaseMissing('sales_stages', ['id' => $stages[1]->id]);
        $this->assertSame($stages[0]->id, (int) $opportunity->fresh()->sales_stage_id);
    }

    public function test_agent_can_create_move_and_close_an_opportunity_with_a_reason_and_stage_history(): void
    {
        $agent = $this->userWithRole('sales_agent');
        $customer = Customer::factory()->assignedTo($agent)->create();
        [$pipeline, $firstStage, $secondStage] = $this->pipelineWithStages('New business', ['Lead', 'Proposal']);

        $this->actingAs($agent)->post(route('crm.opportunities.store'), [
            'pipeline_id' => $pipeline->id,
            'customer_id' => $customer->id,
            'sales_stage_id' => $firstStage->id,
            'assigned_to' => $agent->id,
            'products' => ['CRM package', 'Onboarding'],
            'value' => '12000.00',
            'probability' => 40,
            'follow_up_at' => now()->addDay()->toDateTimeString(),
            'notes' => 'Initial discovery completed.',
        ])->assertRedirect();

        $opportunity = SalesOpportunity::where('customer_id', $customer->id)->sole();
        $this->assertSame(['CRM package', 'Onboarding'], $opportunity->products);
        $this->assertDatabaseHas('sales_stage_visits', [
            'sales_opportunity_id' => $opportunity->id,
            'sales_stage_id' => $firstStage->id,
            'changed_by' => $agent->id,
            'left_at' => null,
        ]);

        $this->patch(route('crm.opportunities.move', $opportunity), ['sales_stage_id' => $secondStage->id])
            ->assertRedirect(route('crm.opportunities.show', $opportunity));
        $this->assertSame($secondStage->id, (int) $opportunity->fresh()->sales_stage_id);
        $this->assertDatabaseHas('sales_stage_visits', [
            'sales_opportunity_id' => $opportunity->id,
            'sales_stage_id' => $firstStage->id,
            'changed_by' => $agent->id,
        ]);
        $this->assertDatabaseHas('sales_stage_visits', [
            'sales_opportunity_id' => $opportunity->id,
            'sales_stage_id' => $secondStage->id,
            'changed_by' => $agent->id,
            'left_at' => null,
        ]);
        $this->assertNotNull(SalesStageVisit::where('sales_opportunity_id', $opportunity->id)
            ->where('sales_stage_id', $firstStage->id)->value('left_at'));

        $this->patch(route('crm.opportunities.update', $opportunity), [
            'status' => 'lost',
            'result' => 'Selected a different vendor.',
        ])->assertSessionHasErrors('loss_reason');
        $this->assertSame('open', $opportunity->fresh()->status);

        $this->patch(route('crm.opportunities.update', $opportunity), [
            'status' => 'lost',
            'result' => 'Selected a different vendor.',
            'loss_reason' => 'Budget moved to another project.',
        ])->assertRedirect(route('crm.opportunities.show', $opportunity));
        $this->assertDatabaseHas('sales_opportunities', [
            'id' => $opportunity->id,
            'status' => 'lost',
            'loss_reason' => 'Budget moved to another project.',
            'result' => 'Selected a different vendor.',
        ]);
    }

    public function test_pipeline_scope_finance_denial_and_board_forecast_metrics(): void
    {
        $this->freezeSecond();

        $manager = $this->userWithRole('sales_manager');
        $agent = $this->userWithRole('sales_agent');
        $otherAgent = $this->userWithRole('sales_agent');
        $finance = $this->userWithRole('finance_specialist');
        $ownCustomer = Customer::factory()->assignedTo($agent)->create();
        $otherCustomer = Customer::factory()->assignedTo($otherAgent)->create();
        [$pipeline, $firstStage, $secondStage] = $this->pipelineWithStages('New business', ['Lead', 'Proposal']);
        $own = $this->opportunity($ownCustomer, $agent, $firstStage, [
            'products' => ['Plan A'], 'value' => 1000, 'probability' => 50,
            'follow_up_at' => now()->subMinute(),
        ]);
        $other = $this->opportunity($otherCustomer, $otherAgent, $firstStage, ['products' => ['Plan B']]);
        $won = $this->opportunity($ownCustomer, $agent, $secondStage, [
            'products' => ['Plan C'], 'value' => 2000, 'probability' => 25, 'status' => 'won',
        ]);
        $now = now('UTC');
        $this->stageVisit($own, $firstStage, $now->copy()->subHours(2), $now->copy()->subHour());
        $this->stageVisit($own, $secondStage, $now->copy()->subHour());
        $this->stageVisit($other, $firstStage, $now->copy()->subMinutes(30));
        $this->stageVisit($won, $secondStage, $now->copy()->subHours(4), $now->copy()->subHours(3));

        $agentBoard = $this->actingAs($agent)->get(route('crm.pipeline.index', ['pipeline_id' => $pipeline->id]));
        $agentBoard->assertOk()->assertSeeText($ownCustomer->display_name)->assertDontSeeText($otherCustomer->display_name);
        $agentBoard->assertViewHas('metrics', function (array $metrics): bool {
            return (int) $metrics['open_count'] === 1
                && (float) $metrics['open_value'] === 1000.0
                && (float) $metrics['weighted_forecast'] === 500.0
                && (float) $metrics['won_value'] === 2000.0
                && (int) $metrics['overdue_count'] === 1;
        });
        $agentStageMetrics = $agentBoard->viewData('stage_metrics');
        $this->assertSame(1, $agentStageMetrics[$firstStage->id]['entered_count']);
        $this->assertSame(1, $agentStageMetrics[$firstStage->id]['converted_count']);
        $this->assertSame(100.0, $agentStageMetrics[$firstStage->id]['conversion_rate']);
        $this->assertSame(3600, $agentStageMetrics[$firstStage->id]['average_dwell_seconds']);
        $this->assertSame(2, $agentStageMetrics[$secondStage->id]['entered_count']);
        $this->assertSame(0, $agentStageMetrics[$secondStage->id]['converted_count']);
        $this->assertSame(0.0, $agentStageMetrics[$secondStage->id]['conversion_rate']);
        $this->assertSame(3600, $agentStageMetrics[$secondStage->id]['average_dwell_seconds']);
        $this->get(route('crm.opportunities.show', $own))->assertOk();
        $this->get(route('crm.opportunities.show', $other))->assertForbidden();
        $this->patch(route('crm.opportunities.move', $other), ['sales_stage_id' => $secondStage->id])->assertForbidden();

        $managerBoard = $this->actingAs($manager)->get(route('crm.pipeline.index', ['pipeline_id' => $pipeline->id]));
        $managerBoard->assertOk()->assertSeeText($otherCustomer->display_name);
        $managerBoard->assertViewHas('metrics', function (array $metrics): bool {
            return (int) $metrics['open_count'] === 2
                && (float) $metrics['open_value'] === 1000.0
                && (float) $metrics['weighted_forecast'] === 500.0
                && (float) $metrics['won_value'] === 2000.0
                && (int) $metrics['overdue_count'] === 1;
        });
        $managerStageMetrics = $managerBoard->viewData('stage_metrics');
        $this->assertSame(2, $managerStageMetrics[$firstStage->id]['entered_count']);
        $this->assertSame(1, $managerStageMetrics[$firstStage->id]['converted_count']);
        $this->assertSame(50.0, $managerStageMetrics[$firstStage->id]['conversion_rate']);
        $this->assertSame(2700, $managerStageMetrics[$firstStage->id]['average_dwell_seconds']);
        $this->assertSame(2, $managerStageMetrics[$secondStage->id]['entered_count']);
        $this->assertSame(0, $managerStageMetrics[$secondStage->id]['converted_count']);
        $this->assertSame(0.0, $managerStageMetrics[$secondStage->id]['conversion_rate']);
        $this->assertSame(3600, $managerStageMetrics[$secondStage->id]['average_dwell_seconds']);
        $this->assertDatabaseHas('sales_opportunities', ['id' => $own->id, 'status' => 'open']);

        $this->actingAs($finance)->get(route('crm.pipeline.index'))->assertForbidden();
        $this->post(route('crm.opportunities.store'), [
            'pipeline_id' => $pipeline->id,
            'customer_id' => $ownCustomer->id,
            'sales_stage_id' => $firstStage->id,
            'products' => ['Finance must not create'],
        ])->assertForbidden();
        $this->assertDatabaseMissing('sales_opportunities', ['products' => '["Finance must not create"]']);
    }

    private function pipelineWithStages(string $name, array $stageNames): array
    {
        $pipeline = SalesPipeline::create(['name' => $name]);
        $stages = [];
        foreach ($stageNames as $position => $stageName) {
            $stages[] = SalesStage::create([
                'sales_pipeline_id' => $pipeline->id,
                'name' => $stageName,
                'position' => $position + 1,
            ]);
        }

        return [$pipeline, ...$stages];
    }

    private function opportunity(Customer $customer, User $assignee, SalesStage $stage, array $attributes = []): SalesOpportunity
    {
        return SalesOpportunity::create(array_merge([
            'customer_id' => $customer->id,
            'assigned_to' => $assignee->id,
            'sales_stage_id' => $stage->id,
            'products' => ['Plan'],
            'status' => 'open',
        ], $attributes));
    }

    private function stageVisit(SalesOpportunity $opportunity, SalesStage $stage, $enteredAt, $leftAt = null): SalesStageVisit
    {
        return SalesStageVisit::create([
            'sales_opportunity_id' => $opportunity->id,
            'sales_stage_id' => $stage->id,
            'stage_name' => $stage->name,
            'entered_at' => $enteredAt,
            'left_at' => $leftAt,
            'changed_by' => $opportunity->assigned_to,
        ]);
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
