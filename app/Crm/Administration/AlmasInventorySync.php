<?php

namespace App\Crm\Administration;

use App\Models\AccountingSource;
use App\Models\AccountingSyncRun;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

class AlmasInventorySync
{
    private const DATASET = 'inventory_003';

    public function __construct(private readonly HttpFactory $http) {}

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
        $trustedBase = rtrim((string) config('almas.trusted_base_url'), '/');
        $configuredBase = rtrim(trim((string) ($settings?->server_url ?? '')), '/');
        $parts = parse_url($trustedBase);
        if ($trustedBase === '' || $parts === false || ! isset($parts['scheme'], $parts['host'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ! hash_equals($trustedBase, $configuredBase)) {
            throw new AlmasSyncFailure('endpoint_not_trusted', 'نشانی سرویس با نشانی مجاز سرور مطابقت ندارد.');
        }

        $authType = (string) ($settings?->auth_type ?? 'none');
        $username = (string) ($settings?->auth_username ?? '');
        $secretCiphertext = $settings?->auth_secret;
        $secret = null;
        if ($secretCiphertext !== null && $secretCiphertext !== '') {
            try {
                $secret = Crypt::decryptString($secretCiphertext);
            } catch (Throwable) {
                throw new AlmasSyncFailure('credentials_unavailable', 'اطلاعات احراز هویت قابل استفاده نیست.');
            }
        }
        if (! in_array($authType, ['none', 'bearer', 'basic'], true)
            || ($authType !== 'none' && (strtolower($parts['scheme']) !== 'https' || $secret === null || $secret === ''))
            || ($authType === 'basic' && $username === '')) {
            throw new AlmasSyncFailure('invalid_auth_configuration', 'تنظیمات احراز هویت معتبر نیست.');
        }

        $headers = ['Accept' => 'application/json'];
        if ($authType === 'bearer') {
            $headers['Authorization'] = 'Bearer '.$secret;
        }

        $uri = $trustedBase.'/Api/GateWay/vw_MojudiKala';
        $query = ['Where' => "CodeAnbar = '".config('almas.warehouse_code', '003')."'"];

        $attempts = max(1, min(3, (int) config('almas.retry_attempts', 3)));
        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $request = $this->http
                    ->withOptions([
                        'allow_redirects' => false,
                        'connect_timeout' => (float) config('almas.connect_timeout_seconds', 5),
                        'verify' => true,
                        'stream' => true,
                    ])
                    ->timeout((float) config('almas.request_timeout_seconds', 15))
                    ->withHeaders($headers);
                if ($authType === 'basic') {
                    $request = $request->withBasicAuth($username, $secret);
                }
                $response = $request->get($uri, $query);
                $status = $response->status();
                if ($status >= 300 && $status < 400) {
                    throw new AlmasSyncFailure('redirect_rejected', 'سرویس Almas پاسخ تغییر مسیر داد و درخواست متوقف شد.');
                }
                if ($status === 429 || $status >= 500) {
                    if ($attempt < $attempts) {
                        usleep(200000 * $attempt);
                        continue;
                    }
                    throw new AlmasSyncFailure('remote_unavailable', 'سرویس Almas موقتاً در دسترس نیست.');
                }
                if ($status < 200 || $status >= 300) {
                    throw new AlmasSyncFailure('remote_rejected', 'سرویس Almas درخواست را نپذیرفت.');
                }

                $limit = max(1024, (int) config('almas.response_limit_bytes', 8 * 1024 * 1024));
                $body = $response->toPsrResponse()->getBody();
                $content = '';
                while (! $body->eof() && strlen($content) <= $limit) {
                    $content .= $body->read(min(65536, $limit + 1 - strlen($content)));
                }
                if (strlen($content) > $limit) {
                    throw new AlmasSyncFailure('response_too_large', 'پاسخ سرویس Almas از حد مجاز بزرگ‌تر است.');
                }
                $decoded = json_decode($content, true, 512, JSON_BIGINT_AS_STRING);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new AlmasSyncFailure('invalid_json', 'پاسخ سرویس Almas قابل خواندن نیست.');
                }
                if (is_array($decoded) && array_is_list($decoded)) {
                    return $decoded;
                }
                if (is_array($decoded)) {
                    foreach (['data', 'Data'] as $key) {
                        if (isset($decoded[$key]) && is_array($decoded[$key]) && array_is_list($decoded[$key])) {
                            return $decoded[$key];
                        }
                    }
                }
                throw new AlmasSyncFailure('invalid_payload', 'ساختار پاسخ سرویس Almas معتبر نیست.');
            } catch (AlmasSyncFailure $failure) {
                throw $failure;
            } catch (Throwable) {
                if ($attempt === $attempts) {
                    throw new AlmasSyncFailure('remote_unavailable', 'ارتباط با سرویس Almas برقرار نشد.');
                }
                usleep(200000 * $attempt);
            }
        }

        throw new AlmasSyncFailure('remote_unavailable', 'ارتباط با سرویس Almas برقرار نشد.');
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
            throw new AlmasSyncFailure('empty_inventory', 'پاسخ Almas هیچ کالایی برای انبار 003 نداشت.');
        }
        return $records;
    }

    /** @return array{success: bool, message: string, code: ?string, processed_count: int} */
    private function result(bool $success, string $message, ?string $code, int $count = 0): array
    {
        return ['success' => $success, 'message' => $message, 'code' => $code, 'processed_count' => $count];
    }
}

class AlmasSyncFailure extends \RuntimeException
{
    public function __construct(public readonly string $safeCode, string $safeMessage)
    {
        parent::__construct($safeMessage);
    }
}
