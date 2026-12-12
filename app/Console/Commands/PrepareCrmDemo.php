<?php

namespace App\Console\Commands;

use App\Crm\Customers\ImportCustomers;
use App\Crm\Customers\JsonCustomerFeed;
use App\Models\AccountingSource;
use App\Models\Customer;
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
                ['admin1', 'manager@crm.test', 'مدیر آزمایشی اول', 'sales_manager', true],
                ['admin2', 'admin2@crm.test', 'مدیر آزمایشی دوم', 'sales_manager', false],
                ['agent1', 'agent.one@crm.test', 'کارشناس آزمایشی اول', 'sales_agent', true],
                ['agent2', 'agent.two@crm.test', 'کارشناس آزمایشی دوم', 'sales_agent', true],
                ['executive1', 'executive1@crm.test', 'مدیرعامل آزمایشی', 'executive', false],
                ['finance1', 'finance1@crm.test', 'کارشناس مالی آزمایشی', 'finance_specialist', false],
            ];
            $users = [];
            $legacy = [];

            foreach ($accounts as [$username, $email, $name, $roleKey, $allowLegacy]) {
                $role = Role::where('key', $roleKey)->sole();
                $user = User::where('email', $email)->first();

                if ($user === null) {
                    $user = User::forceCreate([
                        'name' => $name, 'email' => $email, 'username' => $username,
                        'is_demo' => true, 'password' => '123456',
                    ]);
                    $user->roles()->attach($role);
                } elseif ($user->roles()->pluck('roles.key')->all() !== [$roleKey]) {
                    throw new RuntimeException("Existing demo address has unexpected roles: {$email}");
                } elseif ($allowLegacy && $user->username === null && ! $user->is_demo) {
                    $user->forceFill(['username' => $username, 'is_demo' => true, 'password' => '123456'])->save();
                    $legacy[$username] = $user->id;
                } elseif (! $user->is_demo || $user->username !== $username) {
                    throw new RuntimeException("Existing address is not the expected test account: {$email}");
                }

                $users[$username] = $user->id;
            }

            $existing = [];
            if (isset($legacy['admin1'], $legacy['agent1'], $legacy['agent2'])) {
                foreach ([
                    'demo-001' => ['مشتری نمونه اول', 'تهران', $legacy['agent1']],
                    'demo-002' => ['مشتری نمونه دوم', 'اصفهان', $legacy['agent2']],
                    'demo-003' => ['مشتری نمونه بدون مسئول', 'شیراز', null],
                ] as $externalId => [$name, $city, $agentId]) {
                    $matches = Customer::where('display_name', $name)->where('city', $city)
                        ->where('assigned_user_id', $agentId)->whereDoesntHave('accountingIdentities')->limit(2)->pluck('id');

                    if ($matches->count() === 1) {
                        $existing[$externalId] = $matches->first();
                    }
                }
            }

            $source = AccountingSource::firstOrCreate(['key' => 'crm-demo-file'], ['name' => 'CRM JSON fixture']);

            return $importer->sync(
                new JsonCustomerFeed(resource_path('fixtures/crm/customers.json')),
                $source,
                $users,
                $existing,
            );
        }));

        $this->info("Imported {$count} customers from the CRM JSON fixture.");
        $this->line('Local usernames: admin1, admin2, agent1, agent2, executive1, finance1.');

        return self::SUCCESS;
    }
}
