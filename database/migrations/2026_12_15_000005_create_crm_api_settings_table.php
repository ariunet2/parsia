<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_api_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->boolean('enabled');
        });

        DB::table('crm_api_settings')->insert(['id' => 1, 'enabled' => true]);
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_api_settings');
    }
};
