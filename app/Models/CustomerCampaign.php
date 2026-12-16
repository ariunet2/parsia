<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'created_by', 'due_on', 'measure_days', 'notes'])]
class CustomerCampaign extends Model
{
    protected function casts(): array
    {
        return ['due_on' => 'date', 'measure_days' => 'integer'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(CustomerCampaignTarget::class, 'customer_campaign_id');
    }
}
