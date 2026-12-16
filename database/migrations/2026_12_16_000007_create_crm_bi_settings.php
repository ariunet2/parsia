<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_bi_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->jsonb('alert_rules')->nullable();
            $table->timestampsTz();
        });

        DB::table('crm_bi_settings')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_bi_settings');
    }
};
