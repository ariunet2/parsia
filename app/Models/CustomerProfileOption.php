<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['kind', 'name', 'is_active', 'field_type', 'choices', 'is_required'])]
class CustomerProfileOption extends Model
{
    public const KINDS = ['business_type', 'customer_group', 'relationship_status', 'tag', 'field'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'choices' => 'array', 'is_required' => 'boolean'];
    }
}
