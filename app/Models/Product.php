<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'accounting_source_id',
    'code',
    'name',
    'group_code',
    'group_name',
    'unit',
    'barcode',
])]
class Product extends Model
{
    public function accountingSource(): BelongsTo
    {
        return $this->belongsTo(AccountingSource::class);
    }

    public function inventoryBalances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class);
    }
}
