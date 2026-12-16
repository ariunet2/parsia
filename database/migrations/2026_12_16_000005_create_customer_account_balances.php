<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_account_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accounting_source_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->decimal('balance_amount', 18, 2);
            $table->timestampTz('observed_at');
            $table->timestampsTz();
            $table->unique(['accounting_source_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_account_balances');
    }
};
