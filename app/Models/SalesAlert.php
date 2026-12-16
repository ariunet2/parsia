<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'customer_id', 'rule_key', 'severity', 'title', 'reason', 'supporting_data',
    'assigned_user_id', 'status', 'generated_at', 'converted_follow_up_id',
    'converted_opportunity_id', 'dismissed_at', 'dismissed_by',
])]
class SalesAlert extends Model
{
    protected function casts(): array
    {
        return [
            'supporting_data' => 'array',
            'generated_at' => 'immutable_datetime',
            'dismissed_at' => 'immutable_datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function convertedFollowUp(): BelongsTo
    {
        return $this->belongsTo(CustomerFollowUp::class, 'converted_follow_up_id');
    }

    public function convertedOpportunity(): BelongsTo
    {
        return $this->belongsTo(SalesOpportunity::class, 'converted_opportunity_id');
    }
}
