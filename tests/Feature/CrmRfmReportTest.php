<?php

namespace Tests\Feature;

use App\Crm\Reporting\CommerceImporter;
use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmRfmReportTest extends TestCase
{
    use RefreshDatabase;

    /** مشتریان: یک ارزشمند، یک وفادار، یک مستعد رشد، یک پایدار، یک ازدست‌رفته، یک بدون خرید و یک فصلی (یلدایی). */
    public function test_segments_are_assigned_with_scores_and_suggested_actions(): void
    {
        $this->seedCustomers();

        $response = $this->actingAs($this->userWithRole('sales_manager'))
            ->getJson(route('crm.bi.reports.rfm', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonStructure(['segments']);

        $rows = collect($response->json('rows'))->keyBy('label');

        $valuable = $rows['مشتری یک'];
        $this->assertSame(5, $valuable['r']);
        $this->assertSame(5, $valuable['f']);
        $this->assertSame(5, $valuable['m']);
        $this->assertSame('valuable', $valuable['segment']);
        $this->assertSame('خدمات ویژه و افزایش تنوع سبد', $valuable['suggested_action']);

        $this->assertSame('loyal', $rows['مشتری دو']['segment']);
        $this->assertSame('معرفی محصول مکمل', $rows['مشتری دو']['suggested_action']);
        $this->assertSame('growth', $rows['مشتری سه']['segment']);
        $this->assertSame('regular', $rows['مشتری چهار']['segment']);
        $this->assertSame('lost', $rows['مشتری پنج']['segment']);
        $this->assertSame('lost', $rows['مشتری شش']['segment']);
        $this->assertSame('seasonal', $rows['مشتری فصلی']['segment']);
        $this->assertSame('تماس پیش از فصل خرید', $rows['مشتری فصلی']['suggested_action']);
    }

    public function test_segment_counts_view(): void
    {
        $this->seedCustomers();

        $this->actingAs($this->userWithRole('sales_manager'))
            ->getJson(route('crm.bi.reports.rfm', ['view' => 'counts', 'from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk()
            ->assertJsonPath('counts.valuable', 1)
            ->assertJsonPath('counts.loyal', 1)
            ->assertJsonPath('counts.growth', 1)
            ->assertJsonPath('counts.regular', 1)
            ->assertJsonPath('counts.seasonal', 1)
            ->assertJsonPath('counts.lost', 2);
    }

    public function test_seasonal_view_marks_peak_month_and_occasion_shares(): void
    {
        $this->seedCustomers();

        $response = $this->actingAs($this->userWithRole('sales_manager'))
            ->getJson(route('crm.bi.reports.rfm', ['view' => 'seasonal', 'from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertOk();

        $rows = collect($response->json('rows'))->keyBy('label');
        $seasonal = $rows['مشتری فصلی'];
        $this->assertTrue($seasonal['is_seasonal']);
        $this->assertSame(9, $seasonal['peak_month']);
        $this->assertSame('آذر', $seasonal['peak_month_label']);
        $this->assertEquals(1.0, $seasonal['peak_share']);
        $occasions = collect($seasonal['occasions'])->keyBy('key');
        $this->assertEquals(1.0, $occasions['yalda']['share']);
        $this->assertEquals(0.0, $occasions['nowruz']['share']);

        $this->assertFalse($rows['مشتری چهار']['is_seasonal']);
        $this->assertEquals(0.357, $rows['مشتری چهار']['peak_share']);
    }

    public function test_occasions_view_lists_configured_windows(): void
    {
        $this->seedCustomers();

        $response = $this->actingAs($this->userWithRole('sales_manager'))
            ->getJson(route('crm.bi.reports.rfm', ['view' => 'occasions']))
            ->assertOk();

        $occasions = collect($response->json('occasions'))->keyBy('key');
        $this->assertSame('یلدا', $occasions['yalda']['name']);
        $this->assertSame([9], $occasions['yalda']['months']);
        $this->assertSame([12, 1], $occasions['nowruz']['months']);
        $this->assertSame([11, 12], $occasions['ramadan']['months']);
    }

    private function seedCustomers(): void
    {
        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $product = $source->products()->create(['code' => 'A', 'name' => 'کالا آ']);
        $importer = new CommerceImporter;

        $import = function (Customer $customer, string $externalId, string $at, float $net) use ($importer, $source, $product): void {
            $importer->importSales($source->id, [
                'external_id' => $externalId, 'invoiced_at' => $at, 'customer_id' => $customer->id,
                'lines' => [['line_no' => 1, 'product_id' => $product->id, 'quantity' => 1, 'unit_price' => $net, 'discount_amount' => 0, 'net_amount' => $net]],
            ]);
        };

        $one = Customer::create(['display_name' => 'مشتری یک']);
        $two = Customer::create(['display_name' => 'مشتری دو']);
        $three = Customer::create(['display_name' => 'مشتری سه']);
        $four = Customer::create(['display_name' => 'مشتری چهار']);
        $five = Customer::create(['display_name' => 'مشتری پنج']);
        $six = Customer::create(['display_name' => 'مشتری شش']);
        $seasonal = Customer::create(['display_name' => 'مشتری فصلی']);

        // فروش دورهٔ گزارش (آذر ۱۴۰۵): تازگی، تکرار و ارزش هر مشتری متمایز است.
        foreach (['2026-12-02', '2026-12-07', '2026-12-12', '2026-12-19', '2026-12-29'] as $index => $at) {
            $import($one, "1-{$index}", $at.' 10:00:00', 11000000);
        }
        foreach (['2026-12-04', '2026-12-09', '2026-12-17', '2026-12-27'] as $index => $at) {
            $import($two, "2-{$index}", $at.' 10:00:00', 5000000);
        }
        foreach (['2026-12-05', '2026-12-15', '2026-12-25'] as $index => $at) {
            $import($three, "3-{$index}", $at.' 10:00:00', 35000000 / 3);
        }
        foreach (['2026-12-08', '2026-12-23'] as $index => $at) {
            $import($four, "4-{$index}", $at.' 10:00:00', 6000000);
        }
        $import($five, '5-0', '2026-12-02 10:00:00', 15000000);
        foreach (['2026-12-05', '2026-12-15'] as $index => $at) {
            $import($seasonal, "7-{$index}", $at.' 10:00:00', 2500000);
        }

        // خریدهای خارج از فصل برای متمایز شدن مشتریان فصلی از سایرین (پنجرهٔ ۲۴ ماهه).
        $import($one, '1-off-1', '2026-06-15 10:00:00', 30000000);
        $import($one, '1-off-2', '2026-03-10 10:00:00', 30000000);
        $import($two, '2-off-1', '2026-06-16 10:00:00', 15000000);
        $import($two, '2-off-2', '2026-03-11 10:00:00', 10000000);
        $import($three, '3-off-1', '2026-06-17 10:00:00', 20000000);
        $import($three, '3-off-2', '2026-03-12 10:00:00', 20000000);
        $import($four, '4-off-1', '2026-06-18 10:00:00', 15000000);
        $import($four, '4-off-2', '2026-03-13 10:00:00', 15000000);
        $import($five, '5-off-1', '2026-06-19 10:00:00', 9000000);
        $import($five, '5-off-2', '2026-03-14 10:00:00', 9000000);
        // مشتری فصلی فقط در آذر می‌خرد؛ آذر سال قبل هم.
        $import($seasonal, '7-prev', '2025-12-10 10:00:00', 5000000);
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
