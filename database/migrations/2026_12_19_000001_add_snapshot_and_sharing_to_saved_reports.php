<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saved_reports', function (Blueprint $table) {
            $table->json('snapshot')->nullable();
            $table->timestampTz('snapshot_at')->nullable();
            $table->string('share_token', 64)->nullable()->unique();
        });

        Schema::create('saved_report_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('saved_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestampsTz();

            $table->unique(['saved_report_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_report_shares');
        Schema::table('saved_reports', function (Blueprint $table) {
            $table->dropUnique(['share_token']);
            $table->dropColumn(['snapshot', 'snapshot_at', 'share_token']);
        });
    }
};
