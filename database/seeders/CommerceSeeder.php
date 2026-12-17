<?php

namespace Database\Seeders;

use App\Crm\Reporting\CommerceImporter;
use App\Crm\Reporting\ImportCommerce;
use App\Crm\Reporting\JalaliCalendar;
use App\Models\AccountingSyncRun;
use App\Models\CustomerAccountingId;
use App\Models\InventoryBalance;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CommerceSeeder extends Seeder
{
    public const SOURCE_KEY = CustomerSeeder::SOURCE_KEY;

    /** @var list<string> */
    private const PRODUCT_CODES = [
        'PD-1001', 'PD-1002', 'PD-1003', 'PD-2001',
        'PD-2002', 'PD-3001', 'PD-3002', 'PD-4001',
    ];

    /** @var array<string, array{code: string, name: string, group_code: string, group_name: string, unit: string, weight_kg: float, price: int, cost: int}> */
    private const PRODUCTS = [
        'PD-1001' => ['code' => 'PD-1001', 'name' => 'پسته اکبری ممتاز', 'group_code' => 'nuts', 'group_name' => 'خشکبار و مغزها', 'unit' => 'کیلوگرم', 'weight_kg' => 1.0, 'price' => 850000, 'cost' => 610000],
        'PD-1002' => ['code' => 'PD-1002', 'name' => 'بادام زمینی شور', 'group_code' => 'nuts', 'group_name' => 'خشکبار و مغزها', 'unit' => 'کیلوگرم', 'weight_kg' => 1.0, 'price' => 520000, 'cost' => 340000],
        'PD-1003' => ['code' => 'PD-1003', 'name' => 'آجیل شب یلدا', 'group_code' => 'gifts', 'group_name' => 'هدیه و آجیل', 'unit' => 'بسته', 'weight_kg' => 0.75, 'price' => 750000, 'cost' => 480000],
        'PD-2001' => ['code' => 'PD-2001', 'name' => 'شیرینی نخودچی', 'group_code' => 'sweets', 'group_name' => 'شیرینی و تنقلات', 'unit' => 'بسته', 'weight_kg' => 0.35, 'price' => 420000, 'cost' => 270000],
        'PD-2002' => ['code' => 'PD-2002', 'name' => 'سوهان عسلی', 'group_code' => 'sweets', 'group_name' => 'شیرینی و تنقلات', 'unit' => 'بسته', 'weight_kg' => 0.4, 'price' => 480000, 'cost' => 310000],
        'PD-3001' => ['code' => 'PD-3001', 'name' => 'چای سیاه بهاره', 'group_code' => 'beverages', 'group_name' => 'نوشیدنی و دمنوش', 'unit' => 'بسته', 'weight_kg' => 0.5, 'price' => 610000, 'cost' => 390000],
        'PD-3002' => ['code' => 'PD-3002', 'name' => 'قهوه عربیکا ۲۵۰ گرم', 'group_code' => 'beverages', 'group_name' => 'نوشیدنی و دمنوش', 'unit' => 'بسته', 'weight_kg' => 0.25, 'price' => 780000, 'cost' => 520000],
        'PD-4001' => ['code' => 'PD-4001', 'name' => 'سینی هفت‌سین نوروزی', 'group_code' => 'nowruz', 'group_name' => 'محصولات نوروزی', 'unit' => 'ست', 'weight_kg' => 0.4, 'price' => 320000, 'cost' => 190000],
    ];

    /** @var array<string, string> */
    private const BARCODES = [
        'PD-1001' => '6261111000017',
        'PD-1002' => '6261111000024',
        'PD-1003' => '6261111000031',
        'PD-2001' => '6261111000048',
        'PD-2002' => '6261111000055',
        'PD-3001' => '6261111000062',
        'PD-3002' => '6261111000079',
        'PD-4001' => '6261111000086',
    ];

    /** @var list<array{code: string, name: string}> */
    private const SUPPLIERS = [
        ['code' => 'PSUP-01', 'name' => 'باغداران پسته رفسنجان'],
        ['code' => 'PSUP-02', 'name' => 'کارگاه شیرینی سنتی یزد'],
        ['code' => 'PSUP-03', 'name' => 'واردکننده چای و قهوه شمال'],
    ];

    /** @var list<array{code: string, name: string}> */
    private const WAREHOUSES = [
        ['code' => 'WH-TEH', 'name' => 'انبار مرکزی تهران'],
        ['code' => 'WH-SHZ', 'name' => 'انبار شیراز'],
        ['code' => 'WH-MSH', 'name' => 'انبار مشهد'],
    ];

    public function run(): void
    {
        $source = CustomerSeeder::source();
        $now = CarbonImmutable::now('UTC');
        $today = $now->startOfDay();
        $agentMap = User::query()->whereNotNull('username')->pluck('id', 'username')->all();
        $customerExternalIds = CustomerAccountingId::query()
            ->where('accounting_source_id', $source->id)
            ->pluck('external_id', 'customer_id');

        if ($customerExternalIds->isEmpty()) {
            return;
        }

        $sales = $this->salesDocuments($now, $today);
        $purchases = $this->purchaseDocuments($now, $today);
        $balances = [];
        $balanceAmounts = [1250000, -450000, 0, 2300000, -120000, 890000];
        for ($index = 0; $index < 24; $index++) {
            $balances[] = [
                'customer' => sprintf('PD-C%03d', $index + 1),
                'amount' => round($balanceAmounts[$index % count($balanceAmounts)] + ($index * 50000), 2),
                'observed_at' => $now->subDays(1 + ($index % 4))->setTime(10, 0)->format('Y-m-d H:i:s'),
            ];
        }

        $payload = [
            'products' => array_map(fn (array $product): array => [
                'code' => $product['code'],
                'name' => $product['name'],
                'group_code' => $product['group_code'],
                'group_name' => $product['group_name'],
                'unit' => $product['unit'],
                'weight_kg' => $product['weight_kg'],
            ], array_values(self::PRODUCTS)),
            'suppliers' => self::SUPPLIERS,
            'sales' => $sales,
            'purchases' => $purchases,
            'balances' => $balances,
        ];

        $counts = (new ImportCommerce(new CommerceImporter, $agentMap))->import($payload, $source);

        foreach (self::BARCODES as $code => $barcode) {
            DB::table('products')
                ->where('accounting_source_id', $source->id)
                ->where('code', $code)
                ->update(['barcode' => $barcode, 'updated_at' => now()]);
        }

        $warehouseIds = [];
        foreach (self::WAREHOUSES as $warehouse) {
            $model = Warehouse::query()->updateOrCreate(
                ['accounting_source_id' => $source->id, 'code' => $warehouse['code']],
                ['name' => $warehouse['name']],
            );
            $warehouseIds[$warehouse['code']] = $model->id;
        }

        $productIds = DB::table('products')
            ->where('accounting_source_id', $source->id)
            ->pluck('id', 'code');
        foreach (self::PRODUCT_CODES as $productIndex => $productCode) {
            $productId = $productIds[$productCode] ?? null;
            if ($productId === null) {
                continue;
            }
            foreach (array_values($warehouseIds) as $warehouseIndex => $warehouseId) {
                InventoryBalance::query()->updateOrCreate(
                    ['product_id' => $productId, 'warehouse_id' => $warehouseId],
                    [
                        'accounting_source_id' => $source->id,
                        'quantity' => 20 + (($productIndex + 1) * 7) + ($warehouseIndex * 5) - (($productIndex % 3) * 4),
                        'consignment_quantity' => $warehouseIndex === 1 ? 5 + $productIndex : null,
                        'observed_at' => $now->subDay()->format('Y-m-d H:i:s'),
                    ],
                );
            }
        }

        $processed = $counts['products'] + $counts['suppliers'] + $counts['sales'] + $counts['purchases'] + $counts['balances'];
        AccountingSyncRun::query()->updateOrCreate(
            [
                'accounting_source_id' => $source->id,
                'dataset' => 'commerce',
                'started_at' => $today->subDay()->setTime(2, 0),
            ],
            [
                'finished_at' => $today->subDay()->setTime(2, 5),
                'processed_count' => $processed,
                'failure_code' => null,
            ],
        );
        AccountingSyncRun::query()->updateOrCreate(
            [
                'accounting_source_id' => $source->id,
                'dataset' => 'customers',
                'started_at' => $today->subDay()->setTime(3, 0),
            ],
            [
                'finished_at' => null,
                'processed_count' => 0,
                'failure_code' => 'connection_timeout',
            ],
        );
    }

    /** @return list<array<string, mixed>> */
    private function salesDocuments(CarbonImmutable $now, CarbonImmutable $today): array
    {
        $sales = [];

        // Purchase delay alerts: four invoices with even intervals; the last purchase is long overdue.
        foreach ([340, 290, 240, 190] as $index => $daysAgo) {
            $sales[] = $this->sale(
                'PS-DELAY-C01-'.($index + 1),
                0,
                $today->subDays($daysAgo)->setTime(10, 0),
                [$this->line('PD-4001', 3)],
            );
        }
        foreach ([250, 200, 150, 100] as $index => $daysAgo) {
            $sales[] = $this->sale(
                'PS-DELAY-C02-'.($index + 1),
                1,
                $today->subDays($daysAgo)->setTime(10, 0),
                [$this->line('PD-3001', 2)],
            );
        }

        // Sales drop alerts: previous 30-day window versus current 30-day window.
        $sales[] = $this->sale('PS-DROP-C03-PREV-1', 2, $today->subDays(55)->setTime(11, 0), [$this->line('PD-1003', 4)]);
        $sales[] = $this->sale('PS-DROP-C03-PREV-2', 2, $today->subDays(40)->setTime(11, 0), [$this->line('PD-1003', 4)]);
        $sales[] = $this->sale('PS-DROP-C03-CUR', 2, $today->subDays(20)->setTime(11, 0), [$this->line('PD-2001', 2, 40000)]);
        $sales[] = $this->sale('PS-DROP-C04-PREV-1', 3, $today->subDays(55)->setTime(12, 0), [$this->line('PD-1003', 4)]);
        $sales[] = $this->sale('PS-DROP-C04-PREV-2', 3, $today->subDays(40)->setTime(12, 0), [$this->line('PD-1003', 2)]);
        $sales[] = $this->sale('PS-DROP-C04-CUR', 3, $today->subDays(20)->setTime(12, 0), [$this->line('PD-3001', 4, 0, 650000)]);

        // Complementary product alerts: pair PD-1001/PD-1002 is bought together by four customers.
        $sales[] = $this->sale('PS-COMP-C13-RECENT', 12, $today->subDays(5)->setTime(10, 0), [$this->line('PD-1001', 2)]);
        $sales[] = $this->sale('PS-COMP-C13-OLD', 12, $today->subDays(420)->setTime(10, 0), [$this->line('PD-2001', 3)]);
        $sales[] = $this->sale('PS-COMP-C14-RECENT', 13, $today->subDays(4)->setTime(10, 0), [$this->line('PD-1002', 3)]);

        // Seasonal customer: all trailing sales fall in months 11 and 12 (Ramadan / Nowruz windows).
        [$currentYear] = JalaliCalendar::parts($now);
        $previousYear = $currentYear - 1;
        $seasonalMonth11 = JalaliCalendar::monthStart($previousYear, 11)->addDays(9)->setTime(9, 0);
        $seasonalMonth12 = JalaliCalendar::monthStart($previousYear, 12)->addDays(14)->setTime(9, 0);
        $sales[] = $this->sale('PS-SEASONAL-C15-11', 14, $seasonalMonth11, [$this->line('PD-1003', 20)]);
        $sales[] = $this->sale('PS-SEASONAL-C15-12', 14, $seasonalMonth12, [$this->line('PD-4001', 40)]);

        // Recent repurchases for the historical campaign measurement window.
        $sales[] = $this->sale('PS-CAMPAIGN-01-C17', 16, $today->subDays(6)->setTime(13, 0), [$this->line('PD-1003', 5, 250000)]);
        $sales[] = $this->sale('PS-CAMPAIGN-01-C18', 17, $today->subDays(4)->setTime(13, 0), [$this->line('PD-3001', 4)]);

        // A final return document with negative lines.
        $sales[] = $this->sale(
            'PS-RET-01',
            17,
            $today->subDays(12)->setTime(14, 0),
            [$this->line('PD-2001', -2)],
            ['document_type' => 'return'],
        );

        // A cancelled invoice that must stay out of every report.
        $sales[] = $this->sale(
            'PS-CANCEL-S-01',
            18,
            $today->subDays(10)->setTime(15, 0),
            [$this->line('PD-2002', 5)],
            ['status' => 'cancelled'],
        );

        // Monthly sales for the previous and current Jalali years.
        $genericCustomers = [4, 5, 6, 7, 8, 9, 10, 11, 16, 17, 18, 19, 20, 21, 22, 23];
        foreach ($genericCustomers as $customerIndex) {
            for ($offset = 0; $offset <= 24; $offset++) {
                if (($customerIndex + $offset) % 4 !== 0) {
                    continue;
                }

                $day = 4 + (($customerIndex * 3 + $offset * 2) % 18);
                $hour = 9 + ($customerIndex % 8);
                $moment = $this->monthMoment($now, $offset, $day, $hour);
                $monthKey = $this->targetMonthKey($now, $offset);
                $externalId = sprintf('PS-S-%s-C%02d', $monthKey, $customerIndex + 1);

                if ($customerIndex >= 4 && $customerIndex <= 7) {
                    $lines = [
                        $this->line('PD-1001', 1 + ($customerIndex % 2)),
                        $this->line('PD-1002', 1 + ($offset % 2)),
                        $this->line('PD-2001', 2 + ($customerIndex % 3)),
                    ];
                } elseif ($customerIndex >= 8 && $customerIndex <= 11) {
                    $lines = [
                        $this->line('PD-1001', 2 + ($offset % 2)),
                        $this->line('PD-2001', 2 + ($customerIndex % 3)),
                    ];
                } else {
                    $firstProduct = self::PRODUCT_CODES[2 + (($customerIndex + $offset) % 6)];
                    $secondProduct = self::PRODUCT_CODES[2 + (($customerIndex + $offset + 3) % 6)];
                    $lines = [
                        $this->line($firstProduct, 2 + (($customerIndex + $offset) % 4), $offset % 3 === 0 ? 20000 : 0),
                        $this->line($secondProduct, 1 + ($customerIndex % 3)),
                    ];
                }

                $sales[] = $this->sale($externalId, $customerIndex, $moment, $lines);
            }
        }

        return $sales;
    }

    /** @return list<array<string, mixed>> */
    private function purchaseDocuments(CarbonImmutable $now, CarbonImmutable $today): array
    {
        $purchases = [];

        for ($offset = 0; $offset <= 23; $offset++) {
            $monthKey = $this->targetMonthKey($now, $offset);
            for ($documentIndex = 0; $documentIndex < 2; $documentIndex++) {
                $moment = $this->monthMoment($now, $offset, 4 + ($documentIndex * 15), 10 + $documentIndex);
                $supplierCode = sprintf('PSUP-%02d', (($offset + $documentIndex) % 3) + 1);
                $lines = [];

                for ($lineIndex = 0; $lineIndex < 2; $lineIndex++) {
                    $code = self::PRODUCT_CODES[($offset * 2 + $documentIndex * 3 + $lineIndex * 2) % 8];
                    $product = self::PRODUCTS[$code];
                    $unitPrice = (int) round($product['cost'] * (0.88 + ((($offset + $documentIndex) % 5) * 0.03)));
                    $quantity = 10 + (($offset + $documentIndex * 2 + $lineIndex * 3) % 15);
                    $discount = ($offset + $documentIndex) % 4 === 0 ? 10000 : 0;
                    $lines[] = [
                        'code' => $code,
                        'qty' => $quantity,
                        'price' => $unitPrice,
                        'discount' => $discount,
                    ];
                }

                $purchases[] = $this->purchase(
                    sprintf('PS-P-%s-%d', $monthKey, $documentIndex + 1),
                    $supplierCode,
                    $moment,
                    $lines,
                );
            }
        }

        $purchases[] = $this->purchase(
            'PS-RET-P-01',
            'PSUP-01',
            $today->subDays(9)->setTime(11, 0),
            [$this->line('PD-1001', -2, 0, 560000)],
            ['document_type' => 'return'],
        );
        $purchases[] = $this->purchase(
            'PS-CANCEL-P-01',
            'PSUP-02',
            $today->subDays(8)->setTime(11, 0),
            [$this->line('PD-2002', 4, 0, 310000)],
            ['status' => 'cancelled'],
        );

        return $purchases;
    }

    /** @return array{code: string, qty: int|float, price?: int|float, discount?: int|float} */
    private function line(string $code, int|float $quantity, int|float $discount = 0, int|float|null $price = null): array
    {
        $line = ['code' => $code, 'qty' => $quantity, 'discount' => $discount];
        if ($price !== null) {
            $line['price'] = $price;
        }

        return $line;
    }

    /** @param list<array{code: string, qty: int|float, price?: int|float, discount?: int|float}> $specs */
    private function buildLines(array $specs, bool $sales): array
    {
        $lines = [];
        foreach (array_values($specs) as $index => $spec) {
            $product = self::PRODUCTS[$spec['code']];
            $quantity = $spec['qty'];
            $unitPrice = $spec['price'] ?? $product['price'];
            $discount = $spec['discount'] ?? 0;
            $net = round($quantity * $unitPrice - $discount, 2);

            $line = [
                'line_no' => $index + 1,
                'product' => $spec['code'],
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount_amount' => $discount,
                'net_amount' => $net,
            ];
            if ($sales) {
                $line['cost_amount'] = round($quantity * $product['cost'], 2);
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /** @param list<array{code: string, qty: int|float, price?: int|float, discount?: int|float}> $lines */
    private function sale(string $externalId, int $customerIndex, CarbonImmutable $at, array $lines, array $options = []): array
    {
        return [
            'external_id' => $externalId,
            'number' => $this->documentNumber($externalId),
            'customer' => sprintf('PD-C%03d', $customerIndex + 1),
            'agent' => 'agent_'.(($customerIndex % 6) + 1),
            'invoiced_at' => $at->utc()->format('Y-m-d H:i:s'),
            'document_type' => $options['document_type'] ?? 'invoice',
            'status' => $options['status'] ?? 'final',
            'lines' => $this->buildLines($lines, true),
        ];
    }

    /** @param list<array{code: string, qty: int|float, price?: int|float, discount?: int|float}> $lines */
    private function purchase(string $externalId, string $supplierCode, CarbonImmutable $at, array $lines, array $options = []): array
    {
        return [
            'external_id' => $externalId,
            'number' => $this->documentNumber($externalId),
            'supplier' => $supplierCode,
            'invoiced_at' => $at->utc()->format('Y-m-d H:i:s'),
            'document_type' => $options['document_type'] ?? 'invoice',
            'status' => $options['status'] ?? 'final',
            'lines' => $this->buildLines($lines, false),
        ];
    }

    private function documentNumber(string $externalId): string
    {
        return 'P-'.substr($externalId, 3);
    }

    private function monthMoment(CarbonImmutable $now, int $offset, int $day, int $hour, int $minute = 0): CarbonImmutable
    {
        [$currentYear, $currentMonth] = JalaliCalendar::parts($now);
        $start = JalaliCalendar::monthStart($currentYear, $currentMonth - $offset);
        $moment = $start->addDays($day - 1)->setTime($hour, $minute, 0);

        if ($moment >= $now) {
            $moment = $now->subDays(1 + ($day % 3))->setTime($hour, $minute, 0);
        }

        return $moment->utc();
    }

    private function targetMonthKey(CarbonImmutable $now, int $offset): string
    {
        [$currentYear, $currentMonth] = JalaliCalendar::parts($now);
        $start = JalaliCalendar::monthStart($currentYear, $currentMonth - $offset);
        [$year, $month] = JalaliCalendar::parts($start->addHours(12));

        return sprintf('%04d%02d', $year, $month);
    }
}
