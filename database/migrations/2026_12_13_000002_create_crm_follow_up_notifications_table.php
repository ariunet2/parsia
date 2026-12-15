<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_follow_up_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follow_up_id')->constrained('customer_follow_ups')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 24);
            $table->timestampTz('notified_at');
            $table->timestampTz('read_at')->nullable();

            $table->unique(['user_id', 'follow_up_id', 'kind'], 'crm_fu_notifications_user_followup_kind_uniq');
            $table->index(['user_id', 'notified_at', 'id'], 'crm_fu_notifications_user_notified_id_idx');
            $table->index('follow_up_id', 'crm_fu_notifications_followup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_follow_up_notifications');
    }
};
