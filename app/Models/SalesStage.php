<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['sales_pipeline_id', 'name', 'position'])]
class SalesStage extends Model
{
    protected function casts(): array
    {
        return ['sales_pipeline_id' => 'integer', 'position' => 'integer'];
    }

    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(SalesPipeline::class, 'sales_pipeline_id');
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(SalesOpportunity::class, 'sales_stage_id');
    }
}
