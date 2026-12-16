<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accounting_source_id')->constrained()->restrictOnDelete();
            $table->string('code', 128);
            $table->string('name');
            $table->unique(['accounting_source_id', 'code']);
            $table->unique(['accounting_source_id', 'id']);
            $table->timestampsTz();
        });

        Schema::create('sales_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accounting_source_id')->constrained()->restrictOnDelete();
            $table->string('external_id', 128);
            $table->string('document_type', 16)->default('invoice');
            $table->string('status', 16)->default('final');
            $table->string('number', 64)->nullable();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('invoiced_at');
            $table->unique(['accounting_source_id', 'external_id']);
            $table->unique(['accounting_source_id', 'id']);
            $table->index(['customer_id', 'invoiced_at']);
            $table->index('invoiced_at');
            $table->index(['assigned_user_id', 'invoiced_at']);
            $table->timestampsTz();
        });

        Schema::create('sales_invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('accounting_source_id');
            $table->unsignedBigInteger('sales_invoice_id');
            $table->unsignedInteger('line_no');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('net_amount', 18, 2);
            $table->decimal('cost_amount', 18, 2)->nullable();
            $table->unique(['sales_invoice_id', 'line_no']);
            $table->index('product_id');
            $table->foreign(['accounting_source_id', 'sales_invoice_id'], 'sales_lines_source_invoice_fk')
                ->references(['accounting_source_id', 'id'])->on('sales_invoices')->restrictOnDelete();
            $table->foreign(['accounting_source_id', 'product_id'], 'sales_lines_source_product_fk')
                ->references(['accounting_source_id', 'id'])->on('products')->restrictOnDelete();
            $table->timestampsTz();
        });

        Schema::create('purchase_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('accounting_source_id');
            $table->string('external_id', 128);
            $table->string('document_type', 16)->default('invoice');
            $table->string('status', 16)->default('final');
            $table->string('number', 64)->nullable();
            $table->unsignedBigInteger('supplier_id');
            $table->timestampTz('invoiced_at');
            $table->unique(['accounting_source_id', 'external_id']);
            $table->unique(['accounting_source_id', 'id']);
            $table->index(['supplier_id', 'invoiced_at']);
            $table->index('invoiced_at');
            $table->foreign('accounting_source_id')->references('id')->on('accounting_sources')->restrictOnDelete();
            $table->foreign(['accounting_source_id', 'supplier_id'], 'purchase_source_supplier_fk')
                ->references(['accounting_source_id', 'id'])->on('suppliers')->restrictOnDelete();
            $table->timestampsTz();
        });

        Schema::create('purchase_invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('accounting_source_id');
            $table->unsignedBigInteger('purchase_invoice_id');
            $table->unsignedInteger('line_no');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('net_amount', 18, 2);
            $table->unique(['purchase_invoice_id', 'line_no']);
            $table->index('product_id');
            $table->foreign(['accounting_source_id', 'purchase_invoice_id'], 'purchase_lines_source_invoice_fk')
                ->references(['accounting_source_id', 'id'])->on('purchase_invoices')->restrictOnDelete();
            $table->foreign(['accounting_source_id', 'product_id'], 'purchase_lines_source_product_fk')
                ->references(['accounting_source_id', 'id'])->on('products')->restrictOnDelete();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_invoice_lines');
        Schema::dropIfExists('purchase_invoices');
        Schema::dropIfExists('sales_invoice_lines');
        Schema::dropIfExists('sales_invoices');
        Schema::dropIfExists('suppliers');
    }
};
