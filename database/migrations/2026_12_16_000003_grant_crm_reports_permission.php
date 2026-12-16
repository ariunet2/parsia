<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const KEY = 'crm.reports.view';

    private const ROLES = ['executive', 'sales_manager', 'sales_agent'];

    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore(['key' => self::KEY]);
        $permissionId = DB::table('permissions')->where('key', self::KEY)->value('id');
        foreach (DB::table('roles')->whereIn('key', self::ROLES)->pluck('id') as $roleId) {
            DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }
    }

    public function down(): void
    {
        $id = DB::table('permissions')->where('key', self::KEY)->value('id');
        DB::table('permission_role')->where('permission_id', $id)->delete();
        DB::table('permissions')->where('id', $id)->delete();
    }
};
