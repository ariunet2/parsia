<?php

namespace App\Crm\Administration;

use App\Models\AccountingSource;
use App\Models\AccountingSyncRun;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class AlmasInventorySync
{
    private const DATASET = 'inventory_003';

    private readonly AlmasGateway $gateway;

    public function __construct(private readonly HttpFactory $http)
    {
        $this->gateway = new AlmasGateway($http);
    }

    /** @return array{success: bool, message: string, code: ?string, processed_count: int} */
    public function handle(bool $force = false): array
    {
        $lock = Cache::lock('crm:almas:inventory-sync', 120);
        if (! $lock->get()) {
            return $this->result(false, 'همگام‌سازی دیگری در حال اجرا است.', 'already_running');
        }

        try {
            return $this->run($force);
        } finally {
            $lock->release();
        }
    }

    /** @return array{success: bool, message: string, code: ?string, processed_count: int} */
    private function run(bool $force): array
    {
        $settings = DB::table('crm_almas_settings')->where('id', 1)->first();
        if (! is_string($settings?->server_url) || trim($settings->server_url) === '') {
            return $this->result(true, 'نشانی سرور Almas تنظیم نشده است؛ همگام‌سازی موجودی غیرفعال است.', 'disabled');
        }
        $source = AccountingSource::query()->firstOrCreate(['key' => 'almas'], ['name' => 'Almas']);
        $interval = max(1, (int) ($settings?->sync_interval_minutes ?? 60));
        $lastRun = AccountingSyncRun::query()
            ->where('accounting_source_id', $source->id)
            ->where('dataset', self::DATASET)
            ->orderByDesc('started_at')
            ->first();

        if (! $force && $lastRun !== null && $lastRun->started_at->addMinutes($interval)->isFuture()) {
            return $this->result(true, 'همگام‌سازی هنوز موعد اجرا نرسیده است.', 'not_due');
        }

        $run = AccountingSyncRun::query()->create([
            'accounting_source_id' => $source->id,
            'dataset' => self::DATASET,
            'started_at' => now(),
            'processed_count' => 0,
        ]);

        try {
            $rows = $this->fetchRows($settings);
            $records = $this->normalizeRows($rows);

            DB::transaction(function () use ($source, $records, $run): void {
                $now = now();
                $warehouse = DB::table('warehouses')
                    ->where('accounting_source_id', $source->id)
                    ->where('code', config('almas.warehouse_code', '003'))
                    ->first();
                if ($warehouse === null) {
                    $warehouseId = DB::table('warehouses')->insertGetId([
                        'accounting_source_id' => $source->id,
                        'code' => config('almas.warehouse_code', '003'),
                        'name' => 'Almas 003',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } else {
                    $warehouseId = $warehouse->id;
                    DB::table('warehouses')->where('id', $warehouseId)->update(['updated_at' => $now]);
                }

                $codes = array_column($records, 'code');
                foreach (array_chunk($records, 500) as $chunk) {
                    $products = array_map(static fn (array $record): array => [
                        'accounting_source_id' => $source->id,
                        'code' => $record['code'],
                        'name' => $record['name'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], $chunk);
                    DB::table('products')->upsert(
                        $products,
                        ['accounting_source_id', 'code'],
                        ['name', 'updated_at']
                    );
                }

                $productIds = DB::table('products')
                    ->where('accounting_source_id', $source->id)
                    ->whereIn('code', $codes)
                    ->pluck('id', 'code');

                $balances = [];
                foreach ($records as $record) {
                    $balances[] = [
                        'accounting_source_id' => $source->id,
                        'product_id' => $productIds[$record['code']],
                        'warehouse_id' => $warehouseId,
                        'quantity' => $record['quantity'],
                        'consignment_quantity' => null,
                        'observed_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    if (count($balances) === 500) {
                        DB::table('inventory_balances')->upsert(
                            $balances,
                            ['product_id', 'warehouse_id'],
                            ['accounting_source_id', 'quantity', 'consignment_quantity', 'observed_at', 'updated_at']
                        );
                        $balances = [];
                    }
                }
                if ($balances !== []) {
                    DB::table('inventory_balances')->upsert(
                        $balances,
                        ['product_id', 'warehouse_id'],
                        ['accounting_source_id', 'quantity', 'consignment_quantity', 'observed_at', 'updated_at']
                    );
                }

                $run->forceFill([
                    'finished_at' => $now,
                    'processed_count' => count($records),
                    'failure_code' => null,
                ])->save();
            });

            return $this->result(true, 'موجودی Almas با موفقیت همگام شد.', null, count($records));
        } catch (AlmasSyncFailure $failure) {
            $run->forceFill(['finished_at' => now(), 'failure_code' => $failure->safeCode])->save();
            return $this->result(false, $failure->getMessage(), $failure->safeCode);
        } catch (Throwable) {
            $run->forceFill(['finished_at' => now(), 'failure_code' => 'sync_failed'])->save();
            return $this->result(false, 'همگام‌سازی Almas انجام نشد. تنظیمات و دسترسی سرویس را بررسی کنید.', 'sync_failed');
        }
    }

    /** @return array<int, mixed> */
    private function fetchRows(?object $settings): array
    {
        $warehouseCode = (string) config('almas.warehouse_code', '003');

        return $this->gateway->rows($settings, 'Api/GateWay/vw_MojudiKala', ['Where' => "CodeAnbar = '{$warehouseCode}'"]);
    }

    /** @param array<int, mixed> $rows @return array<int, array{code: string, name: string, quantity: string}> */
    private function normalizeRows(array $rows): array
    {
        $warehouseCode = (string) config('almas.warehouse_code', '003');
        $records = [];
        $seen = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                throw new AlmasSyncFailure('invalid_row', 'یکی از ردیف‌های پاسخ سرویس Almas معتبر نیست.');
            }
            if (! isset($row['CodeAnbar']) || ! is_scalar($row['CodeAnbar'])) {
                throw new AlmasSyncFailure('invalid_row', 'کد انبار در پاسخ سرویس Almas موجود نیست.');
            }
            if ((string) $row['CodeAnbar'] !== $warehouseCode) {
                continue;
            }
            $code = isset($row['Code']) && is_scalar($row['Code']) ? trim((string) $row['Code']) : '';
            $name = isset($row['NameKala']) && is_string($row['NameKala']) ? trim(strip_tags($row['NameKala'])) : '';
            $quantityRaw = $row['Mojudi'] ?? null;
            if ($code === '' || strlen($code) > 128 || $name === '' || mb_strlen($name) > 255
                || ! is_numeric($quantityRaw) || ! is_finite((float) $quantityRaw)) {
                throw new AlmasSyncFailure('invalid_row', 'اطلاعات یکی از کالاهای پاسخ سرویس Almas معتبر نیست.');
            }
            $quantity = max(0.0, (float) $quantityRaw);
            if ($quantity > 999999999999.999) {
                throw new AlmasSyncFailure('invalid_row', 'موجودی یکی از کالاهای پاسخ Almas از محدوده مجاز خارج است.');
            }
            if (isset($seen[$code])) {
                throw new AlmasSyncFailure('duplicate_product', 'کد کالای تکراری در پاسخ سرویس Almas وجود دارد.');
            }
            $seen[$code] = true;
            $records[] = ['code' => $code, 'name' => $name, 'quantity' => number_format($quantity, 3, '.', '')];
        }

        if ($records === []) {
            throw new AlmasSyncFailure('empty_inventory', 'پاسخ Almas هیچ کالایی برای انبار ۰۰۳ نداشت.');
        }
        return $records;
    }

    /** @return array{success: bool, message: string, code: ?string, processed_count: int} */
    private function result(bool $success, string $message, ?string $code, int $count = 0): array
    {
        return ['success' => $success, 'message' => $message, 'code' => $code, 'processed_count' => $count];
    }
}
