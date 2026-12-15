<?php

namespace App\Console\Commands;

use App\Crm\Customers\ImportCustomers;
use App\Crm\Customers\JsonCustomerFeed;
use App\Models\AccountingSource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PrepareCrmDemo extends Command
{
    protected $signature = 'crm:demo';

    protected $description = 'Create local CRM demo users and assigned customers';

    public function handle(ImportCustomers $importer): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('CRM demo data is available only in local or testing environments.');

            return self::FAILURE;
        }

        $count = Cache::lock('crm:demo:prepare', 120)->block(10, fn () => DB::transaction(function () use ($importer): int {
            $accounts = [
                ['admin1', '09000000001', 'مدیر آزمایشی اول', 'sales_manager'],
                ['admin2', '09000000002', 'مدیر آزمایشی دوم', 'sales_manager'],
                ['agent1', '09000000003', 'کارشناس آزمایشی اول', 'sales_agent'],
                ['agent2', '09000000004', 'کارشناس آزمایشی دوم', 'sales_agent'],
                ['executive1', '09000000005', 'مدیرعامل آزمایشی', 'executive'],
                ['finance1', '09000000006', 'کارشناس مالی آزمایشی', 'finance_specialist'],
            ];
            $users = [];

            foreach ($accounts as [$username, $phone, $name, $roleKey]) {
                $role = Role::where('key', $roleKey)->sole();
                $user = User::where('username', $username)->first();

                if ($user === null) {
                    $user = User::forceCreate([
                        'name' => $name, 'phone' => $phone, 'username' => $username,
                        'is_demo' => true, 'password' => '123456',
                    ]);
                    $user->roles()->attach($role);
                } elseif ($user->roles()->pluck('roles.key')->all() !== [$roleKey]) {
                    throw new RuntimeException("Existing demo account has unexpected roles: {$phone}");
                } elseif (! $user->is_demo || $user->username !== $username) {
                    throw new RuntimeException("Existing account is not the expected test account: {$phone}");
                }

                $users[$username] = $user->id;
            }

            $source = AccountingSource::firstOrCreate(['key' => 'crm-demo-file'], ['name' => 'CRM JSON fixture']);

            return $importer->sync(
                new JsonCustomerFeed(resource_path('fixtures/crm/customers.json')),
                $source,
                $users,
            );
        }));

        $this->info("Imported {$count} customers from the CRM JSON fixture.");
        $this->line('Default local phones: 09000000001 through 09000000006.');

        return self::SUCCESS;
    }
}
