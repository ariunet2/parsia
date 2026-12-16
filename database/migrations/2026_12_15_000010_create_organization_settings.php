<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->string('currency', 5);
            $table->text('logo')->nullable();
            $table->string('logo_type', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_settings');
    }
};
