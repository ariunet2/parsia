<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_reports', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('data_source'); // sales, customers, products, inventory
            $table->json('config'); // stores columns, filters, grouping, chart settings
            $table->boolean('is_template')->default(false);
            $table->string('template_key')->nullable(); // sales-summary, customer-rfm, etc
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_shared')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('report_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained('custom_reports')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('permission')->default('view'); // view, edit
            $table->timestamps();
            
            $table->unique(['report_id', 'user_id']);
        });

        Schema::create('report_public_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained('custom_reports')->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->timestamp('expires_at')->nullable();
            $table->integer('view_count')->default(0);
            $table->timestamp('last_viewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_public_links');
        Schema::dropIfExists('report_shares');
        Schema::dropIfExists('custom_reports');
    }
};
