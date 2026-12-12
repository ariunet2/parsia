<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'accounting_source_id',
    'dataset',
    'started_at',
    'finished_at',
    'processed_count',
    'failure_code',
])]
class AccountingSyncRun extends Model
{
    public $timestamps = false;

    public function accountingSource(): BelongsTo
    {
        return $this->belongsTo(AccountingSource::class);
    }

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'processed_count' => 'integer',
        ];
    }
}
