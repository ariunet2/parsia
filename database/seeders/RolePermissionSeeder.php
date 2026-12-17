<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolePermissionSeeder extends Seeder
{
    /** @var array<string, string> */
    public const ROLES = [
        'executive' => 'مدیرعامل',
        'sales_manager' => 'مدیر فروش',
        'sales_agent' => 'کارشناس فروش',
        'finance_specialist' => 'کارشناس مالی',
    ];

    /** @var list<string> */
    public const PERMISSIONS = [
        'crm.access',
        'crm.customers.view.assigned',
        'crm.customers.update.assigned',
        'crm.customers.fields.contact.view',
        'crm.customers.view.all',
        'crm.customers.update.all',
        'crm.customers.create',
        'crm.customers.assign',
        'crm.activity.view.all',
        'crm.activity.view.assigned',
        'crm.activity.create.all',
        'crm.activity.create.assigned',
        'crm.activity.complete.all',
        'crm.activity.complete.assigned',
        'crm.activity.assign',
        'crm.pipeline.manage',
        'crm.opportunities.work',
        'crm.sales.fields.purchase_cost.view',
        'crm.sales.fields.profit.view',
        'crm.customers.catalog.manage',
        'crm.reports.view',
        'crm.sales.fields.balance.view',
    ];

    /** @var array<string, list<string>> */
    public const GRANTS = [
        'sales_agent' => [
            'crm.access',
            'crm.customers.view.assigned',
            'crm.customers.update.assigned',
            'crm.customers.fields.contact.view',
            'crm.customers.create',
            'crm.activity.view.assigned',
            'crm.activity.create.assigned',
            'crm.activity.complete.assigned',
            'crm.opportunities.work',
            'crm.reports.view',
        ],
        'sales_manager' => [
            'crm.access',
            'crm.customers.view.assigned',
            'crm.customers.update.assigned',
            'crm.customers.fields.contact.view',
            'crm.customers.view.all',
            'crm.customers.update.all',
            'crm.customers.create',
            'crm.customers.assign',
            'crm.activity.view.all',
            'crm.activity.create.all',
            'crm.activity.complete.all',
            'crm.activity.assign',
            'crm.pipeline.manage',
            'crm.opportunities.work',
            'crm.customers.catalog.manage',
            'crm.reports.view',
            'crm.sales.fields.purchase_cost.view',
            'crm.sales.fields.profit.view',
        ],
        'executive' => [
            'crm.access',
            'crm.customers.view.assigned',
            'crm.customers.update.assigned',
            'crm.customers.fields.contact.view',
            'crm.customers.view.all',
            'crm.customers.update.all',
            'crm.customers.create',
            'crm.customers.assign',
            'crm.activity.view.all',
            'crm.activity.create.all',
            'crm.activity.complete.all',
            'crm.activity.assign',
            'crm.pipeline.manage',
            'crm.opportunities.work',
            'crm.customers.catalog.manage',
            'crm.reports.view',
            'crm.sales.fields.balance.view',
            'crm.sales.fields.purchase_cost.view',
            'crm.sales.fields.profit.view',
        ],
        'finance_specialist' => [
            'crm.access',
            'crm.customers.view.all',
            'crm.sales.fields.purchase_cost.view',
            'crm.sales.fields.profit.view',
            'crm.reports.view',
        ],
    ];

    public function run(): void
    {
        foreach (self::ROLES as $key => $name) {
            $existing = DB::table('roles')->where('key', $key)->first();
            if ($existing === null) {
                DB::table('roles')->insert(['key' => $key, 'name' => $name]);
            } elseif ($existing->name !== $name) {
                DB::table('roles')->where('key', $key)->update(['name' => $name]);
            }
        }

        foreach (self::PERMISSIONS as $permission) {
            DB::table('permissions')->insertOrIgnore(['key' => $permission]);
        }

        $roleIds = DB::table('roles')->whereIn('key', array_keys(self::GRANTS))->pluck('id', 'key');
        $permissionIds = DB::table('permissions')->whereIn('key', self::PERMISSIONS)->pluck('id', 'key');

        foreach (self::GRANTS as $roleKey => $permissions) {
            $roleId = $roleIds[$roleKey] ?? null;
            if ($roleId === null) {
                continue;
            }

            foreach ($permissions as $permissionKey) {
                $permissionId = $permissionIds[$permissionKey] ?? null;
                if ($permissionId === null) {
                    continue;
                }

                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }
    }
}
