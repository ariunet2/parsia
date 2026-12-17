<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public const PASSWORD = '123456';

    /** @var list<array{phone: string, username: string, name: string, role: string}> */
    public const ACCOUNTS = [
        ['phone' => '09100100100', 'username' => 'ceo', 'name' => 'رضا پارسیا', 'role' => 'executive'],
        ['phone' => '09100100200', 'username' => 'deputy_ceo', 'name' => 'سارا محمدی', 'role' => 'executive'],
        ['phone' => '09100100300', 'username' => 'sales_manager_1', 'name' => 'امیر کریمی', 'role' => 'sales_manager'],
        ['phone' => '09100100400', 'username' => 'sales_manager_2', 'name' => 'مهسا رحیمی', 'role' => 'sales_manager'],
        ['phone' => '09100100500', 'username' => 'finance_1', 'name' => 'حسین نادری', 'role' => 'finance_specialist'],
        ['phone' => '09100100600', 'username' => 'finance_2', 'name' => 'فاطمه قاسمی', 'role' => 'finance_specialist'],
        ['phone' => '09100100700', 'username' => 'agent_1', 'name' => 'علی رضایی', 'role' => 'sales_agent'],
        ['phone' => '09100100800', 'username' => 'agent_2', 'name' => 'مریم احمدی', 'role' => 'sales_agent'],
        ['phone' => '09100100900', 'username' => 'agent_3', 'name' => 'محمد حسینی', 'role' => 'sales_agent'],
        ['phone' => '09100101000', 'username' => 'agent_4', 'name' => 'زهرا کریمی', 'role' => 'sales_agent'],
        ['phone' => '09100101100', 'username' => 'agent_5', 'name' => 'رضا صادقی', 'role' => 'sales_agent'],
        ['phone' => '09100101200', 'username' => 'agent_6', 'name' => 'نگار موسوی', 'role' => 'sales_agent'],
    ];

    public function run(): void
    {
        $roleIds = DB::table('roles')->whereIn('key', array_column(self::ACCOUNTS, 'role'))->pluck('id', 'key');

        foreach (self::ACCOUNTS as $account) {
            $user = User::query()->firstOrNew(['phone' => $account['phone']]);
            $user->forceFill([
                'name' => $account['name'],
                'username' => $account['username'],
                'is_demo' => true,
                'disabled_at' => null,
            ]);

            if (! $user->exists || ! Hash::check(self::PASSWORD, (string) $user->password)) {
                $user->forceFill(['password' => self::PASSWORD]);
            }

            $user->save();

            $roleId = $roleIds[$account['role']] ?? null;
            if ($roleId !== null) {
                $user->roles()->sync([$roleId]);
            }
        }
    }
}
