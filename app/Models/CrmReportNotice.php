<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmReportNotice extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'custom_report_id', 'title', 'notified_at', 'read_at'];

    protected function casts(): array
    {
        return [
            'notified_at' => 'immutable_datetime',
            'read_at' => 'immutable_datetime',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(CustomReport::class, 'custom_report_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
