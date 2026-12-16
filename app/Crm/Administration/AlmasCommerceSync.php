<?php

namespace App\Crm\Administration;

use App\Crm\Reporting\AlmasCommerceFeed;
use App\Crm\Reporting\CommerceImporter;
use App\Crm\Reporting\ImportCommerce;
use App\Models\AccountingSource;
use App\Models\AccountingSyncRun;
use App\Models\User;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * همگام‌سازی دادهٔ تجاری (کالا، تأمین‌کننده، فاکتور فروش و خرید و ماندهٔ حساب) از سربرگ Almas.
 * دریافت HTTP بیرون تراکنش انجام می‌شود و نوشتن فقط از طریق ImportCommerce و CommerceImporter است.
 * کارشناس فروش اسناد با نام کاربری تطبیق می‌شود و شناسهٔ بیرونی مشتریان باید پیش‌تر در customer_accounting_ids ثبت شده باشد.
 */
final class AlmasCommerceSync
{
    private const DATASET = 'commerce';

    public function __construct(private readonly HttpFactory $http) {}

    /** @return array{success: bool, message: string, code: ?string, processed_count: int} */
    public function handle(bool $force = false): array
    {
        $lock = Cache::lock('crm:almas:commerce-sync', 120);
        if (! $lock->get()) {
            return $this->result(false, 'همگام‌سازی تجاری دیگری در حال اجرا است.', 'already_running');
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
            return $this->result(true, 'نشانی سرور Almas تنظیم نشده است؛ همگام‌سازی تجاری غیرفعال است.', 'disabled');
        }
        $views = array_filter(config('almas.commerce.views', []), fn ($view): bool => is_string($view) && trim($view) !== '');
        if ($views === []) {
            return $this->result(true, 'هیچ view تجاری Almas در پیکربندی ثبت نشده است؛ همگام‌سازی تجاری غیرفعال است.', 'disabled');
        }

        $source = AccountingSource::query()->firstOrCreate(['key' => 'almas'], ['name' => 'Almas']);
        $interval = max(1, (int) ($settings?->sync_interval_minutes ?? 60));
        $lastRun = AccountingSyncRun::query()
            ->where('accounting_source_id', $source->id)
            ->where('dataset', self::DATASET)
            ->orderByDesc('started_at')
            ->first();

        if (! $force && $lastRun !== null && $lastRun->started_at->addMinutes($interval)->isFuture()) {
            return $this->result(true, 'همگام‌سازی تجاری هنوز موعد اجرا نرسیده است.', 'not_due');
        }

        $run = AccountingSyncRun::query()->create([
            'accounting_source_id' => $source->id,
            'dataset' => self::DATASET,
            'started_at' => now(),
            'processed_count' => 0,
        ]);

        try {
            $rows = (new AlmasCommerceFeed($this->http, $settings))->fetch();

            $agents = User::query()->whereNotNull('username')->pluck('id', 'username')->all();
            $importer = new ImportCommerce(new CommerceImporter, $agents);

            $counts = DB::transaction(function () use ($rows, $source, $importer, $run): array {
                $result = $importer->import($rows, $source);
                $run->forceFill([
                    'finished_at' => now(),
                    'processed_count' => array_sum($result),
                    'failure_code' => null,
                ])->save();

                return $result;
            });

            return $this->result(true, 'دادهٔ تجاری Almas با موفقیت همگام شد.', null, array_sum($counts));
        } catch (AlmasSyncFailure $failure) {
            $run->forceFill(['finished_at' => now(), 'failure_code' => $failure->safeCode])->save();

            return $this->result(false, $failure->getMessage(), $failure->safeCode);
        } catch (Throwable) {
            $run->forceFill(['finished_at' => now(), 'failure_code' => 'sync_failed'])->save();

            return $this->result(false, 'همگام‌سازی تجاری Almas انجام نشد. تنظیمات، نگاشت ستون‌ها و تطبیق شناسهٔ مشتریان را بررسی کنید.', 'sync_failed');
        }
    }

    /** @return array{success: bool, message: string, code: ?string, processed_count: int} */
    private function result(bool $success, string $message, ?string $code, int $count = 0): array
    {
        return ['success' => $success, 'message' => $message, 'code' => $code, 'processed_count' => $count];
    }
}
