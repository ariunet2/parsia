<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_almas_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->text('server_url')->nullable();
            $table->unsignedSmallInteger('sync_interval_minutes')->default(60);
            $table->string('auth_type', 16)->default('none');
            $table->string('auth_username')->nullable();
            $table->text('auth_secret')->nullable();
        });

        DB::table('crm_almas_settings')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_almas_settings');
    }
};
