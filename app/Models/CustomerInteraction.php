<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['customer_id', 'user_id', 'type', 'occurred_at', 'subject', 'notes', 'outcome'])]
class CustomerInteraction extends Model
{
    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function followUp(): HasOne
    {
        return $this->hasOne(CustomerFollowUp::class, 'customer_interaction_id');
    }
}
