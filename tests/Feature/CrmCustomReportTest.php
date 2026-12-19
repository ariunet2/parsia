<?php

namespace Tests\Feature;

use App\Crm\Reporting\CommerceImporter;
use App\Crm\ReportBuilder\ReportExporter;
use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\CustomReport;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class CrmCustomReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_saved_report_reapplies_the_recipients_scope_and_supports_invoice_drilldown(): void
    {
        $owner = $this->user('sales_manager');
        $recipient = $this->user('sales_agent');
        $outsider = $this->user('sales_agent');
        $this->sales($recipient, $outsider);
        $definition = $this->definition();

        $this->actingAs($owner)
            ->postJson(route('crm.reports.preview'), $definition)
            ->assertOk()->assertJsonCount(2, 'data.data');

        $reportId = $this->postJson(route('crm.reports.store'), $definition)
            ->assertSuccessful()->assertJsonPath('success', true)->json('report.id');
        $show = route('crm.reports.show', $reportId);

        $this->postJson(route('crm.reports.share', $reportId), [
            'users' => [$recipient->id],
            'permission' => 'view',
        ])->assertSuccessful();

        $this->actingAs($outsider)->getJson($show)->assertForbidden();
        $buffers = ob_get_level();
        $data = $this->actingAs($recipient)->get($show)->assertOk()->viewData('data');
        $this->assertSame($buffers, ob_get_level());
        $this->assertSame(['Assigned Customer'], array_column($data['data'], 'customer_name'));
        $this->assertEquals(80, $data['data'][0]['total_amount']);
        $this->assertEquals(40, $data['data'][0]['half_amount']);

        $drilldown = $this->getJson(route('crm.reports.drilldown', [
            'report' => $reportId,
            'locator' => json_encode($data['data'][0]['__drilldown'], JSON_THROW_ON_ERROR),
        ]))->assertOk()->assertJsonPath('success', true);
        $this->assertStringContainsString('S1', $drilldown->getContent());
        $this->assertStringContainsString('Sample Product', $drilldown->getContent());
        $this->assertStringNotContainsString('Other Customer', $drilldown->getContent());
        $this->getJson(route('crm.reports.edit', $reportId))->assertForbidden();

        $this->actingAs($owner)->deleteJson(route('crm.reports.share.revoke', [
            'report' => $reportId,
            'user' => $recipient->id,
        ]))->assertSuccessful();
        $this->actingAs($recipient)->getJson($show)->assertForbidden();
    }

    public function test_period_comparison_and_downloads_use_final_sales_and_ordered_columns(): void
    {
        $owner = $this->user('sales_manager');
        $recipient = $this->user('sales_agent');
        $this->sales($recipient, $this->user('sales_agent'));
        $definition = $this->definition();
        $definition['config']['comparison'] = ['mode' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30'];

        $this->actingAs($recipient);
        $data = $this->postJson(route('crm.reports.preview'), $definition)->assertOk()->json('data');
        $change = $data['comparison']['summary']['total_amount'];
        $this->assertEquals(['current' => 80, 'previous' => 40, 'delta' => 40, 'percent' => 100], $change);

        $reportId = $this->actingAs($owner)->postJson(route('crm.reports.store'), $definition)
            ->assertSuccessful()->json('report.id');
        $export = fn (string $format) => route('crm.reports.export', ['report' => $reportId, 'format' => $format]);
        $csv = $this->get($export('csv'))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('مشتری,مبلغ,نصف', $csv);
        $this->assertStringContainsString('Assigned Customer",80,40', $csv);

        $excel = $this->get($export('xlsx'))->assertOk();
        $file = $excel->baseResponse->getFile()->getPathname();
        $workbook = new ZipArchive;
        $this->assertTrue($workbook->open($file));
        try {
            $sheet = $workbook->getFromName('xl/worksheets/sheet1.xml');
            $this->assertIsString($sheet);
            $this->assertStringContainsString('rightToLeft="1"', $sheet);
            $this->assertStringContainsString('<v>80</v>', $sheet);
        } finally {
            $workbook->close();
            unlink($file);
        }

        $this->get($export('pdf'))->assertRedirect(route('crm.reports.show', [
            'report' => $reportId,
            'print' => 1,
            'pdf' => 1,
        ]));
    }

    public function test_restricted_sources_fields_and_public_links_are_unavailable(): void
    {
        $viewer = $this->user('sales_agent');
        $this->actingAs($viewer);
        foreach (['purchases', 'profitability'] as $source) {
            $this->postJson(route('crm.reports.preview'), [
                'data_source' => $source,
                'config' => ['columns' => [['field' => 'total_amount']]],
            ])->assertUnprocessable();
        }

        $this->postJson(route('crm.reports.preview'), [
            'data_source' => 'sales',
            'config' => ['columns' => [['field' => 'gross_profit']]],
        ])->assertUnprocessable();
        $reportId = $this->postJson(route('crm.reports.store'), $this->definition())
            ->assertSuccessful()->json('report.id');
        $this->postJson(route('crm.reports.public-link', $reportId))->assertNotFound();
        $this->get(route('reports.public', 'legacy-example'))->assertNotFound();
    }

    public function test_exports_preserve_database_decimal_strings_and_text_column_types(): void
    {
        $report = new CustomReport;
        $result = [
            'columns' => [
                ['field' => 'net', 'label' => 'Net', 'type' => 'number'],
                ['field' => 'reference', 'label' => 'Reference', 'type' => 'text'],
            ],
            'data' => [
                ['net' => '-125.375000', 'reference' => '-125.375000'],
                ['net' => '123456789012345.67', 'reference' => '000125'],
            ],
        ];
        $exporter = new ReportExporter;
        $csv = $exporter->download($report, $result, 'csv');
        ob_start();
        try {
            $csv->sendContent();
            $this->assertStringContainsString("-125.375000,'-125.375000", ob_get_contents());
        } finally {
            ob_end_clean();
        }

        $excel = $exporter->download($report, $result, 'xlsx');
        $file = $excel->getFile()->getPathname();
        $workbook = new ZipArchive;
        $this->assertTrue($workbook->open($file));
        try {
            $sheet = $workbook->getFromName('xl/worksheets/sheet1.xml');
            $this->assertIsString($sheet);
            $this->assertStringContainsString('<c><v>-125.375</v></c>', $sheet);
            $this->assertStringContainsString('>-125.375000</t>', $sheet);
            $this->assertStringContainsString('>123456789012345.67</t>', $sheet);
        } finally {
            $workbook->close();
            unlink($file);
        }
    }

    private function definition(): array
    {
        return [
            'name' => 'گزارش فروش مشتری',
            'data_source' => 'sales',
            'config' => [
                'columns' => [
                    ['field' => 'customer_name', 'label' => 'مشتری'],
                    ['field' => 'total_amount', 'label' => 'مبلغ', 'aggregation' => 'sum'],
                    ['field' => 'half_amount', 'label' => 'نصف', 'formula' => [
                        'operator' => 'divide', 'left' => 'total_amount', 'right' => 2,
                    ]],
                ],
                'grouping' => [['field' => 'customer_name']],
                'date_range' => ['from' => '2026-12-01', 'to' => '2026-12-07'],
                'filters' => ['operator' => 'and', 'children' => [
                    ['field' => 'product_name', 'operator' => 'equals', 'value' => 'Sample Product'],
                    ['operator' => 'or', 'children' => [
                        ['field' => 'customer_name', 'operator' => 'equals', 'value' => 'Assigned Customer'],
                        ['field' => 'customer_name', 'operator' => 'equals', 'value' => 'Other Customer'],
                    ]],
                ]],
            ],
        ];
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('key', $role)->sole());

        return $user;
    }

    private function sales(User $recipient, User $outsider): void
    {
        $source = AccountingSource::create(['key' => 'custom-report', 'name' => 'Custom Report Test']);
        $product = $source->products()->create(['code' => 'P1', 'name' => 'Sample Product']);
        $assigned = Customer::create(['display_name' => 'Assigned Customer', 'assigned_user_id' => $recipient->id]);
        $other = Customer::create(['display_name' => 'Other Customer', 'assigned_user_id' => $outsider->id]);
        $importer = new CommerceImporter;

        foreach ([
            ['S0', $assigned, '2026-11-15', 40, []],
            ['S1', $assigned, '2026-12-02', 100, []],
            ['S2', $assigned, '2026-12-03', -20, ['document_type' => 'return']],
            ['S3', $other, '2026-12-04', 500, []],
            ['S4', $assigned, '2026-12-05', 900, ['status' => 'cancelled']],
        ] as [$id, $customer, $date, $amount, $attributes]) {
            $importer->importSales($source->id, $attributes + [
                'external_id' => $id,
                'number' => $id,
                'invoiced_at' => $date.' 10:00:00',
                'customer_id' => $customer->id,
                'lines' => [[
                    'line_no' => 1,
                    'product_id' => $product->id,
                    'quantity' => $amount < 0 ? -1 : 1,
                    'unit_price' => abs($amount),
                    'net_amount' => $amount,
                ]],
            ]);
        }
    }
}
