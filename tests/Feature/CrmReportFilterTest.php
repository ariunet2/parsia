<?php

namespace Tests\Feature;

use App\Crm\Reporting\CommerceImporter;
use App\Crm\Reporting\JalaliCalendar;
use App\Crm\Reporting\ReportAccess;
use App\Crm\Reporting\ReportFilter;
use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CrmReportFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_range_is_the_current_jalali_year_up_to_today(): void
    {
        $filter = ReportFilter::fromArray([], CarbonImmutable::parse('2026-12-16 12:00:00', 'UTC'));

        $this->assertSame('2026-03-20 20:30:00', $filter->from->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-16 20:30:00', $filter->to->format('Y-m-d H:i:s'));
        $this->assertSame([1405, 9, 25], JalaliCalendar::parts(CarbonImmutable::parse('2026-12-16 12:00:00', 'UTC')));
    }

    public function test_jalali_and_gregorian_days_are_inclusive_tehran_days(): void
    {
        $jalali = ReportFilter::fromArray(['from' => '۱۴۰۵/۰۹/۲۵', 'to' => '1405/09/25']);
        $gregorian = ReportFilter::fromArray(['from' => '2026-12-16', 'to' => '2026-12-16']);

        foreach ([$jalali, $gregorian] as $filter) {
            $this->assertSame('2026-12-15 20:30:00', $filter->from->format('Y-m-d H:i:s'));
            $this->assertSame('2026-12-16 20:30:00', $filter->to->format('Y-m-d H:i:s'));
        }
    }

    public function test_invalid_dates_and_ranges_are_rejected(): void
    {
        foreach ([['from' => '2026-02-31'], ['from' => 'abc'], ['from' => '2026-12-10', 'to' => '2026-12-01']] as $input) {
            try {
                ReportFilter::fromArray($input);
                $this->fail('Expected a validation error.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_previous_period_has_the_same_length_and_ends_where_the_range_starts(): void
    {
        $filter = ReportFilter::fromArray(['from' => '2026-12-10', 'to' => '2026-12-16']);
        $previous = $filter->previous();

        $this->assertEquals($filter->from, $previous->to);
        $this->assertSame($filter->to->getTimestamp() - $filter->from->getTimestamp(), $previous->to->getTimestamp() - $previous->from->getTimestamp());
    }

    public function test_sales_lines_are_filtered_and_limited_to_visible_customers(): void
    {
        $source = AccountingSource::create(['key' => 'almas', 'name' => 'Almas']);
        $product = $source->products()->create(['code' => '001', 'name' => 'کالا', 'group_code' => 'G1']);
        $agent = $this->userWithRole('sales_agent');
        $manager = $this->userWithRole('sales_manager');
        $mine = Customer::create(['display_name' => 'من', 'city' => 'تهران', 'assigned_user_id' => $agent->id, 'profile' => ['customer_group' => 'عمده‌فروش']]);
        $other = Customer::create(['display_name' => 'دیگری', 'city' => 'شیراز']);
        $importer = new CommerceImporter;
        foreach ([[$mine, 'A', '2026-12-01 10:00:00', '1000'], [$other, 'B', '2026-12-02 10:00:00', '500'], [$mine, 'C', '2025-01-01 10:00:00', '9999']] as [$customer, $id, $date, $net]) {
            $importer->importSales($source->id, [
                'external_id' => $id, 'invoiced_at' => $date, 'customer_id' => $customer->id,
                'lines' => [['line_no' => 1, 'product_id' => $product->id, 'quantity' => '1', 'unit_price' => $net, 'net_amount' => $net]],
            ]);
        }
        $importer->importSales($source->id, [
            'external_id' => 'X', 'status' => 'cancelled', 'invoiced_at' => '2026-12-03 10:00:00', 'customer_id' => $mine->id,
            'lines' => [['line_no' => 1, 'product_id' => $product->id, 'quantity' => '1', 'unit_price' => '7777', 'net_amount' => '7777']],
        ]);

        $range = ['from' => '2026-01-01', 'to' => '2026-12-31'];
        $sum = fn (array $extra, User $user) => (float) ReportAccess::salesLines(ReportFilter::fromArray($range + $extra), $user)->sum('l.net_amount');

        $this->assertSame(1500.0, $sum([], $manager));
        $this->assertSame(1000.0, $sum([], $agent));
        $this->assertSame(500.0, $sum(['city' => 'شیراز'], $manager));
        $this->assertSame(1000.0, $sum(['customer_group' => 'عمده‌فروش', 'product_group' => 'G1'], $manager));
        $this->assertSame(0.0, $sum(['city' => 'شیراز'], $agent));
        $this->assertSame(1000.0, $sum(['agent_id' => $agent->id], $manager));
    }

    private function userWithRole(string $key): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $key)->sole());

        return $user;
    }
}
