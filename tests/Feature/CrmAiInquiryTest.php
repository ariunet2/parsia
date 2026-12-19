<?php

namespace Tests\Feature;

use App\Crm\Reporting\CommerceImporter;
use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\CustomerFollowUp;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmAiInquiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_persian_profit_question_runs_on_real_rows_and_can_become_follow_ups(): void
    {
        $viewer = User::factory()->create();
        $viewer->roles()->attach(Role::where('key', 'sales_manager')->sole());
        $source = AccountingSource::create(['key' => 'ai', 'name' => 'AI']);
        $pistachio = $source->products()->create(['code' => 'PI', 'name' => 'پسته احمدآقایی', 'group_name' => 'آجیل']);
        $almond = $source->products()->create(['code' => 'AL', 'name' => 'بادام', 'group_name' => 'آجیل']);
        $customer = Customer::create(['display_name' => 'فروشگاه الف', 'assigned_user_id' => $viewer->id, 'city' => 'اصفهان']);
        $importer = new CommerceImporter;
        $importer->importSales($source->id, $this->sale('A', $customer, $pistachio, '2026-11-10', 100, 40));
        $importer->importSales($source->id, $this->sale('B', $customer, $almond, '2026-11-11', 50, 10));

        $this->actingAs($viewer)
            ->post(route('crm.bi.ask.run'), ['question' => '۲۰ مشتری برتر را بر اساس سود ناخالص نمایش بده'])
            ->assertOk()
            ->assertSee('فروشگاه الف')
            ->assertSee('سود ناخالص');

        $this->post(route('crm.bi.ask.follow-ups'), [
            'title' => 'تماس مجدد',
            'customers' => [$customer->id],
        ])->assertRedirect();

        $this->assertSame(1, CustomerFollowUp::query()->where('customer_id', $customer->id)->count());
    }

    public function test_unknown_question_does_not_invent_a_report(): void
    {
        $viewer = User::factory()->create();
        $viewer->roles()->attach(Role::where('key', 'sales_manager')->sole());

        $this->actingAs($viewer)
            ->post(route('crm.bi.ask.run'), ['question' => 'هوا چطور است'])
            ->assertOk()
            ->assertSee('تبدیل نکردم');
    }

    /** @return array<string, mixed> */
    private function sale(string $id, Customer $customer, Product $product, string $date, int $amount, int $cost): array
    {
        return [
            'external_id' => $id,
            'number' => $id,
            'invoiced_at' => $date.' 10:00:00',
            'customer_id' => $customer->id,
            'lines' => [[
                'line_no' => 1,
                'product_id' => $product->id,
                'quantity' => 1,
                'unit_price' => $amount,
                'net_amount' => $amount,
                'cost_amount' => $cost,
            ]],
        ];
    }
}
