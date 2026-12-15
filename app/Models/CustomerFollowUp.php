<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['customer_id', 'customer_interaction_id', 'assigned_user_id', 'title', 'kind', 'due_at', 'priority', 'completed_at', 'completed_by', 'result'])]
class CustomerFollowUp extends Model
{
    protected function casts(): array
    {
        return [
            'due_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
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

    public function interaction(): BelongsTo
    {
        return $this->belongsTo(CustomerInteraction::class, 'customer_interaction_id');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function status(): string
    {
        if ($this->completed_at !== null) {
            return 'completed';
        }

        return $this->due_at !== null && $this->due_at->lessThan(Carbon::now('UTC')) ? 'overdue' : 'open';
    }
}
