<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmFollowUpNotification extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'follow_up_id',
        'user_id',
        'kind',
        'notified_at',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'notified_at' => 'immutable_datetime',
            'read_at' => 'immutable_datetime',
        ];
    }

    public function followUp(): BelongsTo
    {
        return $this->belongsTo(CustomerFollowUp::class, 'follow_up_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
