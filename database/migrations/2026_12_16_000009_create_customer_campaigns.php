<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->date('due_on');
            $table->unsignedSmallInteger('measure_days')->default(30);
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->index('created_by');
        });

        Schema::create('customer_campaign_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_campaign_id')->constrained('customer_campaigns')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('follow_up_id')->nullable()->constrained('customer_follow_ups')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['customer_campaign_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_campaign_targets');
        Schema::dropIfExists('customer_campaigns');
    }
};
