<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['customer_id', 'accounting_source_id', 'external_id'])]
class CustomerAccountingId extends Model
{
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function accountingSource(): BelongsTo
    {
        return $this->belongsTo(AccountingSource::class);
    }
}
