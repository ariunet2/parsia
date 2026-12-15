<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISSIONS = [
        'crm.activity.view.all',
        'crm.activity.view.assigned',
        'crm.activity.create.all',
        'crm.activity.create.assigned',
        'crm.activity.complete.all',
        'crm.activity.complete.assigned',
        'crm.activity.assign',
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            DB::table('permissions')->insertOrIgnore(['key' => $permission]);
        }

        $allPermissions = DB::table('permissions')
            ->whereIn('key', [
                'crm.activity.view.all',
                'crm.activity.create.all',
                'crm.activity.complete.all',
                'crm.activity.assign',
            ])
            ->pluck('id');
        $assignedPermissions = DB::table('permissions')
            ->whereIn('key', [
                'crm.activity.view.assigned',
                'crm.activity.create.assigned',
                'crm.activity.complete.assigned',
            ])
            ->pluck('id');

        foreach (['executive', 'sales_manager'] as $roleKey) {
            $roleId = DB::table('roles')->where('key', $roleKey)->value('id');
            foreach ($allPermissions as $permissionId) {
                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }

        $salesAgentId = DB::table('roles')->where('key', 'sales_agent')->value('id');
        foreach ($assignedPermissions as $permissionId) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $salesAgentId,
                'permission_id' => $permissionId,
            ]);
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereIn('key', self::PERMISSIONS)
            ->pluck('id');

        DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('key', self::PERMISSIONS)->delete();
    }
};
