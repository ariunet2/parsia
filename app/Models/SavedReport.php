<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['user_id', 'name', 'report_type', 'filters', 'snapshot', 'snapshot_at', 'share_token'])]
class SavedReport extends Model
{
    protected function casts(): array
    {
        return ['filters' => 'array', 'snapshot' => 'array', 'snapshot_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sharedWith(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'saved_report_shares')->withTimestamps();
    }
}
