<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'accounting_source_id',
    'product_id',
    'warehouse_id',
    'quantity',
    'consignment_quantity',
    'observed_at',
])]
class InventoryBalance extends Model
{
    public function accountingSource(): BelongsTo
    {
        return $this->belongsTo(AccountingSource::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'consignment_quantity' => 'decimal:3',
            'observed_at' => 'immutable_datetime',
        ];
    }
}
