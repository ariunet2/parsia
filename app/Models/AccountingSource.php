<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['key', 'name'])]
class AccountingSource extends Model
{
    public function accountingIdentities(): HasMany
    {
        return $this->hasMany(CustomerAccountingId::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }

    public function syncRuns(): HasMany
    {
        return $this->hasMany(AccountingSyncRun::class);
    }
}
