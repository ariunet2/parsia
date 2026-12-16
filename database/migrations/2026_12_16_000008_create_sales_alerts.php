<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('rule_key', 64);
            $table->string('severity', 16);
            $table->string('title', 255);
            $table->text('reason');
            $table->jsonb('supporting_data');
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->default('open');
            $table->timestampTz('generated_at');
            $table->foreignId('converted_follow_up_id')->nullable()->constrained('customer_follow_ups')->nullOnDelete();
            $table->foreignId('converted_opportunity_id')->nullable()->constrained('sales_opportunities')->nullOnDelete();
            $table->timestampTz('dismissed_at')->nullable();
            $table->foreignId('dismissed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['status', 'severity']);
            $table->index(['assigned_user_id', 'status']);
            $table->index(['customer_id', 'rule_key', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_alerts');
    }
};
