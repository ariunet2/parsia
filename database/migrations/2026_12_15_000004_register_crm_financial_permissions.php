<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const KEYS = ['crm.sales.fields.purchase_cost.view', 'crm.sales.fields.profit.view'];

    public function up(): void
    {
        foreach (self::KEYS as $key) {
            DB::table('permissions')->insertOrIgnore(['key' => $key]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('key', self::KEYS)->delete();
    }
};
