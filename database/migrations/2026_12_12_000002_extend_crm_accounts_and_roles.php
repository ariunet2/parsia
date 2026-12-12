<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 64)->nullable()->unique();
            $table->boolean('is_demo')->default(false);
        });

        $manager = DB::table('roles')->where('key', 'sales_manager')->value('id');
        $roles = [
            'executive' => 'مدیرعامل',
            'finance_specialist' => 'کارشناس مالی',
        ];

        foreach ($roles as $key => $name) {
            $role = DB::table('roles')->insertGetId(['key' => $key, 'name' => $name]);
            $grants = match ($key) {
                'executive' => DB::table('permission_role')->where('role_id', $manager)->pluck('permission_id'),
                'finance_specialist' => DB::table('permissions')->whereIn('key', [
                    'crm.access',
                    'crm.customers.view.all',
                ])->pluck('id'),
            };

            foreach ($grants as $permission) {
                DB::table('permission_role')->insert(['role_id' => $role, 'permission_id' => $permission]);
            }
        }
    }

    public function down(): void
    {
        DB::table('roles')->whereIn('key', ['executive', 'finance_specialist'])->delete();

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'is_demo']);
        });
    }
};
