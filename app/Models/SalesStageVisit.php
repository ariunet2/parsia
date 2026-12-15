<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'sales_opportunity_id',
    'sales_stage_id',
    'stage_name',
    'entered_at',
    'left_at',
    'changed_by',
])]
class SalesStageVisit extends Model
{
    protected function casts(): array
    {
        return [
            'sales_opportunity_id' => 'integer',
            'sales_stage_id' => 'integer',
            'changed_by' => 'integer',
            'entered_at' => 'immutable_datetime',
            'left_at' => 'immutable_datetime',
        ];
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(SalesOpportunity::class, 'sales_opportunity_id');
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(SalesStage::class, 'sales_stage_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
