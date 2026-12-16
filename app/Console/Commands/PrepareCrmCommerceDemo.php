<?php

namespace App\Console\Commands;

use App\Crm\Reporting\CommerceImporter;
use App\Crm\Reporting\ImportCommerce;
use App\Crm\Reporting\JsonCommerceFeed;
use App\Models\AccountingSource;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PrepareCrmCommerceDemo extends Command
{
    protected $signature = 'crm:demo-commerce';

    protected $description = 'Import local commerce demo data (products, invoices, balances) for BI reports';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('CRM commerce demo data is available only in local or testing environments.');

            return self::FAILURE;
        }

        $counts = Cache::lock('crm:demo:commerce', 120)->block(10, fn () => DB::transaction(function (): array {
            $agents = User::query()->whereNotNull('username')->pluck('id', 'username')->all();
            $source = AccountingSource::firstOrCreate(['key' => 'crm-demo-file'], ['name' => 'CRM JSON fixture']);
            $importer = new ImportCommerce(new CommerceImporter, $agents);

            return $importer->sync(
                new JsonCommerceFeed(resource_path('fixtures/crm/commerce.json')),
                $source,
            );
        }));

        if (array_sum($counts) === 0) {
            throw new RuntimeException('فایل دادهٔ تجاری نمونه خالی است.');
        }

        $this->info(sprintf(
            'Imported %d products, %d suppliers, %d sales documents, %d purchase documents and %d balances.',
            $counts['products'], $counts['suppliers'], $counts['sales'], $counts['purchases'], $counts['balances'],
        ));

        return self::SUCCESS;
    }
}
