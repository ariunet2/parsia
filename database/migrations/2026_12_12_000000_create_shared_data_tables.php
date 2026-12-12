<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_sources', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name');
            $table->timestampsTz();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('display_name');
            $table->string('phone', 40)->nullable();
            $table->string('city')->nullable();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index('assigned_user_id');
            $table->timestampsTz();
        });

        Schema::create('customer_accounting_ids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('accounting_source_id')->constrained()->restrictOnDelete();
            $table->string('external_id', 128);
            $table->unique(['accounting_source_id', 'external_id']);
            $table->unique(['customer_id', 'accounting_source_id']);
            $table->timestampsTz();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accounting_source_id')->constrained()->restrictOnDelete();
            $table->string('code', 128);
            $table->string('name');
            $table->string('group_code', 128)->nullable();
            $table->string('group_name')->nullable();
            $table->string('unit', 64)->nullable();
            $table->string('barcode', 128)->nullable();
            $table->unique(['accounting_source_id', 'code']);
            $table->unique(['accounting_source_id', 'id']);
            $table->timestampsTz();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accounting_source_id')->constrained()->restrictOnDelete();
            $table->string('code', 128);
            $table->string('name')->nullable();
            $table->unique(['accounting_source_id', 'code']);
            $table->unique(['accounting_source_id', 'id']);
            $table->timestampsTz();
        });

        Schema::create('inventory_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('accounting_source_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->decimal('quantity', 15, 3);
            $table->decimal('consignment_quantity', 18, 3)->nullable();
            $table->timestampTz('observed_at');
            $table->unique(['product_id', 'warehouse_id']);
            $table->index(['accounting_source_id', 'product_id'], 'inventory_source_product_index');
            $table->index(['accounting_source_id', 'warehouse_id'], 'inventory_source_warehouse_index');
            $table->foreign(['accounting_source_id', 'product_id'], 'inventory_source_product_fk')
                ->references(['accounting_source_id', 'id'])->on('products')->restrictOnDelete();
            $table->foreign(['accounting_source_id', 'warehouse_id'], 'inventory_source_warehouse_fk')
                ->references(['accounting_source_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->timestampsTz();
        });

        Schema::create('accounting_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accounting_source_id')->constrained()->restrictOnDelete();
            $table->string('dataset', 64);
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->unsignedBigInteger('processed_count')->default(0);
            $table->string('failure_code', 64)->nullable();
            $table->index(['accounting_source_id', 'dataset', 'started_at'], 'sync_run_source_dataset_start_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_sync_runs');
        Schema::dropIfExists('inventory_balances');
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('products');
        Schema::dropIfExists('customer_accounting_ids');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('accounting_sources');
    }
};
