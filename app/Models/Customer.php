<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'display_name', 'phone', 'city', 'assigned_user_id', 'first_name', 'last_name',
    'company_name', 'mobile', 'address', 'province', 'region', 'profile',
])]
class Customer extends Model
{
    use HasFactory;

    #[Scope]
    protected function visibleTo(Builder $query, User $user): Builder
    {
        return match (true) {
            ! $user->hasPermission('crm.access') => $query->whereRaw('1 = 0'),
            $user->hasPermission('crm.customers.view.all') => $query,
            $user->hasPermission('crm.customers.view.assigned') => $query->where($this->qualifyColumn('assigned_user_id'), $user->id),
            default => $query->whereRaw('1 = 0'),
        };
    }

    protected function casts(): array
    {
        return ['assigned_user_id' => 'integer', 'profile' => 'array'];
    }

    public function getCustomerCodeAttribute(): ?string
    {
        return $this->exists ? sprintf('C-%06d', $this->getKey()) : null;
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CustomerNote::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function accountingIdentities(): HasMany
    {
        return $this->hasMany(CustomerAccountingId::class);
    }
}
