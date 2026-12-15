<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_interactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 32);
            $table->timestampTz('occurred_at');
            $table->string('subject', 255);
            $table->text('notes')->nullable();
            $table->string('outcome', 32);
            $table->timestampsTz();

            $table->unique(['customer_id', 'id']);
            $table->index(['customer_id', 'occurred_at']);
            $table->index(['user_id', 'occurred_at']);
        });

        Schema::create('customer_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('customer_interaction_id')->nullable();
            $table->foreignId('assigned_user_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 255);
            $table->timestampTz('due_at');
            $table->string('priority', 24);
            $table->timestampTz('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('result')->nullable();
            $table->timestampsTz();

            $table->unique('customer_interaction_id');
            $table->index(['customer_id', 'due_at']);
            $table->index(['assigned_user_id', 'completed_at', 'due_at']);
            $table->foreign(['customer_id', 'customer_interaction_id'], 'followups_customer_interaction_fk')
                ->references(['customer_id', 'id'])
                ->on('customer_interactions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_follow_ups');
        Schema::dropIfExists('customer_interactions');
    }
};
