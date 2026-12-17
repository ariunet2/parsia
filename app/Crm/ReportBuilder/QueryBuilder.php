<?php

namespace App\Crm\ReportBuilder;

use App\Models\CustomReport;
use App\Models\Sale;
use App\Models\Customer;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

class QueryBuilder
{
    public function build(CustomReport $report): Builder
    {
        $query = $this->getBaseQuery($report->data_source);

        $this->applyColumns($query, $report->getColumns());
        $this->applyFilters($query, $report->getFilters());
        $this->applyGrouping($query, $report->getGrouping());
        $this->applySorting($query, $report->getSorting());

        return $query;
    }

    private function getBaseQuery(string $dataSource): Builder
    {
        return match ($dataSource) {
            'sales' => Sale::query(),
            'customers' => Customer::query(),
            'products' => Product::query(),
            'orders' => \App\Models\Order::query(),
            default => throw new \InvalidArgumentException("منبع داده نامعتبر: {$dataSource}"),
        };
    }

    private function applyColumns(Builder $query, array $columns): void
    {
        if (empty($columns)) {
            return;
        }

        $fields = [];
        foreach ($columns as $column) {
            if (isset($column['formula'])) {
                // Handle calculated columns
                $fields[] = DB::raw("{$column['formula']} as {$column['field']}");
            } else {
                $fields[] = $column['field'];
            }
        }

        $query->select($fields);
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $filter) {
            $field = $filter['field'];
            $operator = $filter['operator'];
            $value = $filter['value'];

            match ($operator) {
                'equals' => $query->where($field, '=', $value),
                'not_equals' => $query->where($field, '!=', $value),
                'contains' => $query->where($field, 'LIKE', "%{$value}%"),
                'not_contains' => $query->where($field, 'NOT LIKE', "%{$value}%"),
                'starts_with' => $query->where($field, 'LIKE', "{$value}%"),
                'ends_with' => $query->where($field, 'LIKE', "%{$value}"),
                'greater_than' => $query->where($field, '>', $value),
                'greater_or_equal' => $query->where($field, '>=', $value),
                'less_than' => $query->where($field, '<', $value),
                'less_or_equal' => $query->where($field, '<=', $value),
                'between' => $query->whereBetween($field, [$value['min'], $value['max']]),
                'in' => $query->whereIn($field, $value),
                'not_in' => $query->whereNotIn($field, $value),
                'is_null' => $query->whereNull($field),
                'is_not_null' => $query->whereNotNull($field),
                default => null,
            };
        }
    }

    private function applyGrouping(Builder $query, array $grouping): void
    {
        if (empty($grouping)) {
            return;
        }

        foreach ($grouping as $group) {
            $query->groupBy($group['field']);
        }
    }

    private function applySorting(Builder $query, array $sorting): void
    {
        foreach ($sorting as $sort) {
            $query->orderBy($sort['field'], $sort['direction'] ?? 'asc');
        }
    }
}
