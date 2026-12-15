<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'customer_id',
    'assigned_to',
    'sales_stage_id',
    'products',
    'value',
    'probability',
    'follow_up_at',
    'notes',
    'status',
    'result',
    'loss_reason',
])]
class SalesOpportunity extends Model
{
    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'assigned_to' => 'integer',
            'sales_stage_id' => 'integer',
            'products' => 'array',
            'value' => 'decimal:2',
            'probability' => 'integer',
            'follow_up_at' => 'immutable_datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(SalesStage::class, 'sales_stage_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(SalesStageVisit::class, 'sales_opportunity_id')->orderBy('entered_at');
    }
}
