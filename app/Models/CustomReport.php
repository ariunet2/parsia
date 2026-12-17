<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomReport extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'data_source',
        'config',
        'is_template',
        'template_key',
        'user_id',
        'is_shared',
    ];

    protected $casts = [
        'config' => 'array',
        'is_template' => 'boolean',
        'is_shared' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shares(): HasMany
    {
        return $this->hasMany(ReportShare::class, 'report_id');
    }

    public function publicLinks(): HasMany
    {
        return $this->hasMany(ReportPublicLink::class, 'report_id');
    }

    public function getColumns(): array
    {
        return $this->config['columns'] ?? [];
    }

    public function getFilters(): array
    {
        return $this->config['filters'] ?? [];
    }

    public function getGrouping(): array
    {
        return $this->config['grouping'] ?? [];
    }

    public function getChartConfig(): ?array
    {
        return $this->config['chart'] ?? null;
    }

    public function getSorting(): array
    {
        return $this->config['sorting'] ?? [];
    }
}
