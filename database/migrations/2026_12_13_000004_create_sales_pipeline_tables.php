<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_pipelines', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestampsTz();
        });

        Schema::create('sales_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_pipeline_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('position');
            $table->timestampsTz();
            $table->unique(['sales_pipeline_id', 'position']);
        });

        Schema::create('sales_opportunities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_to')->constrained('users')->restrictOnDelete();
            $table->foreignId('sales_stage_id')->constrained('sales_stages')->restrictOnDelete();
            $table->jsonb('products');
            $table->decimal('value', 18, 2)->nullable();
            $table->unsignedTinyInteger('probability')->nullable();
            $table->timestampTz('follow_up_at')->nullable();
            $table->text('notes')->nullable();
            $table->enum('status', ['open', 'won', 'lost'])->default('open');
            $table->text('result')->nullable();
            $table->text('loss_reason')->nullable();
            $table->timestampsTz();
            $table->index(['assigned_to', 'status']);
            $table->index(['sales_stage_id', 'status']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sales_opportunities ADD CONSTRAINT sales_opportunities_probability_check CHECK (probability IS NULL OR probability BETWEEN 0 AND 100)');
        }

        Schema::create('sales_stage_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_opportunity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_stage_id')->nullable()->constrained('sales_stages')->nullOnDelete();
            $table->string('stage_name');
            $table->timestampTz('entered_at');
            $table->timestampTz('left_at')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['sales_opportunity_id', 'entered_at']);
        });

        $now = now();
        foreach ([
            ['name' => 'فروش اول', 'stage' => 'سرنخ جدید'],
            ['name' => 'فروش مجدد', 'stage' => 'درخواست جدید'],
        ] as $pipeline) {
            $pipelineId = DB::table('sales_pipelines')->insertGetId([
                'name' => $pipeline['name'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('sales_stages')->insert([
                'sales_pipeline_id' => $pipelineId,
                'name' => $pipeline['stage'],
                'position' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_stage_visits');
        Schema::dropIfExists('sales_opportunities');
        Schema::dropIfExists('sales_stages');
        Schema::dropIfExists('sales_pipelines');
    }
};
