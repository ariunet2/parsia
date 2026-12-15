<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const GRANTS = [
        'crm.pipeline.manage' => ['executive', 'sales_manager'],
        'crm.opportunities.work' => ['executive', 'sales_manager', 'sales_agent'],
    ];

    public function up(): void
    {
        foreach (self::GRANTS as $key => $roles) {
            $permissionId = DB::table('permissions')->insertGetId(['key' => $key]);
            foreach (DB::table('roles')->whereIn('key', $roles)->pluck('id') as $roleId) {
                DB::table('permission_role')->insert(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('key', array_keys(self::GRANTS))->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
