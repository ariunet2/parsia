<?php

namespace App\Crm\ReportBuilder;

use App\Crm\Reporting\ReportAccess;
use App\Crm\Reporting\ReportFilter;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class QueryBuilder
{
    private const AGGREGATES = ['sum' => 'SUM', 'avg' => 'AVG', 'min' => 'MIN', 'max' => 'MAX', 'count' => 'COUNT'];

    public function __construct(private FieldCatalog $catalog) {}

    public function base(string $source, User $viewer, ReportFilter $range, array $filters): Builder
    {
        $fields = $this->catalog->definitions($source, $viewer);
        abort_if($fields === [], 403);

        $base = match ($source) {
            'sales', 'profitability' => ReportAccess::salesLines($range, $viewer),
            'purchases' => ReportAccess::purchaseLines($range, $viewer),
            'customers' => $this->customers($viewer, $range),
            'products' => $this->products($viewer, $range),
        };

        foreach ($fields as $field => $definition) {
            $base->selectRaw($definition['expression'].' AS '.$this->identifier($field));
        }
        if ($source === 'profitability') {
            $base->selectRaw('CASE WHEN l.cost_amount IS NOT NULL THEN l.net_amount END AS __profit_base');
        }

        $query = DB::query()->fromSub($base, 'report_fields');
        $this->applyFilters($query, $filters, $fields);

        return $query;
    }

    private function customers(User $viewer, ReportFilter $range): Builder
    {
        $totals = ReportAccess::salesLines($range, $viewer)
            ->selectRaw("c.id AS entity_id, SUM(l.net_amount) AS total, MAX(CASE WHEN i.document_type = 'invoice' THEN i.local_date END) AS last_purchase")
            ->groupBy('c.id');

        return ReportAccess::restrictCustomers(DB::table('customers as c'), $viewer)
            ->leftJoinSub($totals, 'facts', 'facts.entity_id', '=', 'c.id');
    }

    private function products(User $viewer, ReportFilter $range): Builder
    {
        $totals = ReportAccess::salesLines($range, $viewer)
            ->selectRaw('p.id AS entity_id, SUM(l.net_amount) AS total, SUM(l.quantity) AS quantity')
            ->groupBy('p.id');
        $stock = DB::table('inventory_balances')
            ->selectRaw('product_id, SUM(quantity) AS stock')
            ->groupBy('product_id');

        return DB::table('products as p')
            ->leftJoinSub($totals, 'facts', 'facts.entity_id', '=', 'p.id')
            ->leftJoinSub($stock, 'inventory', 'inventory.product_id', '=', 'p.id');
    }

    public function rows(Builder $base, array $columns, array $groups): Builder
    {
        $selection = clone $base;
        $projected = [];
        foreach ($columns as $column) {
            if (isset($column['formula'])) {
                continue;
            }

            $field = $column['field'];
            $selection->selectRaw($this->columnExpression($column).' AS '.$this->identifier($field));
            $projected[] = $field;
        }

        foreach ($groups as $field) {
            $selection->groupBy($field);
            if (! in_array($field, $projected, true)) {
                $selection->addSelect($field);
            }
        }

        $detail = $groups === [] && array_filter($columns, static fn (array $column) => $column['aggregation'] !== 'none') === [];
        if ($detail) {
            $selection->selectRaw($this->identifier('id').' AS '.$this->identifier('__row_id'));
        }

        $rows = DB::query()->fromSub($selection, 'report_results');
        foreach ($columns as $column) {
            if (! isset($column['formula'])) {
                $rows->addSelect($column['field']);
                continue;
            }

            [$expression, $bindings] = $this->formula($column['formula']);
            $rows->selectRaw("$expression AS ".$this->identifier($column['field']), $bindings);
        }

        return $rows->addSelect($detail ? ['__row_id'] : array_values(array_diff($groups, $projected)));
    }

    public function summary(Builder $base, array $columns): array
    {
        $query = clone $base;
        $hasAggregate = false;
        foreach ($columns as $column) {
            if ($column['aggregation'] === 'none' || isset($column['formula'])) {
                continue;
            }

            $query->selectRaw($this->columnExpression($column).' AS '.$this->identifier($column['field']));
            $hasAggregate = true;
        }

        return $hasAggregate ? (array) $query->first() : [];
    }

    public function restrictGroup(Builder $query, array $predicates, array $numericFields): void
    {
        foreach ($predicates as $field => $value) {
            if ($value !== null && isset($numericFields[$field])) {
                $query->whereRaw($this->identifier($field).' = CAST(? AS NUMERIC)', [$value]);
            } else {
                $query->where($field, $value);
            }
        }
    }

    public function detail(Builder $base, array $fields, int $limit): array
    {
        return $base->select($fields)->orderBy('id')->limit($limit)->get()->map(static fn (object $row) => (array) $row)->all();
    }

    private function columnExpression(array $column): string
    {
        $field = $this->identifier($column['field']);
        $aggregation = $column['aggregation'];
        if ($aggregation === 'none') {
            return $field;
        }

        return match ($column['field']) {
            'invoice_count' => "COUNT(DISTINCT $field)",
            'margin_percent' => '100.0 * SUM(gross_profit) / NULLIF(SUM(__profit_base), 0)',
            default => self::AGGREGATES[$aggregation]."($field)",
        };
    }

    private function applyFilters(Builder $query, array $group, array $fields): void
    {
        if (($group['children'] ?? []) === []) {
            return;
        }

        $query->where(function (Builder $nested) use ($group, $fields): void {
            $boolean = $group['operator'];
            foreach ($group['children'] as $node) {
                if (isset($node['children'])) {
                    $nested->where(fn (Builder $child) => $this->applyFilters($child, $node, $fields), null, null, $boolean);
                    continue;
                }

                $this->applyPredicate($nested, $node, $boolean, $fields[$node['field']]['type'] === 'number');
            }
        });
    }

    private function applyPredicate(Builder $query, array $node, string $boolean, bool $numeric): void
    {
        $field = $node['field'];
        $value = $node['value'] ?? null;
        $identifier = $this->identifier($field);
        $parameter = $numeric ? 'CAST(? AS NUMERIC)' : '?';
        switch ($node['operator']) {
            case 'between':
                $query->whereRaw("$identifier BETWEEN $parameter AND $parameter", [$value['min'], $value['max']], $boolean);
                return;
            case 'in':
            case 'not_in':
                $operator = $node['operator'] === 'in' ? 'IN' : 'NOT IN';
                $parameters = implode(', ', array_fill(0, count($value), $parameter));
                $query->whereRaw("$identifier $operator ($parameters)", $value, $boolean);
                return;
            case 'is_null':
            case 'is_not_null':
                $query->whereNull($field, $boolean, $node['operator'] === 'is_not_null');
                return;
            case 'contains':
            case 'not_contains':
            case 'starts_with':
            case 'ends_with':
                $value = strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']);
                $pattern = match ($node['operator']) {
                    'starts_with' => $value.'%',
                    'ends_with' => '%'.$value,
                    default => '%'.$value.'%',
                };
                $comparison = $node['operator'] === 'not_contains' ? 'NOT LIKE' : 'LIKE';
                $query->whereRaw("$identifier $comparison ? ESCAPE '!'", [$pattern], $boolean);
                return;
        }

        $operator = match ($node['operator']) {
            'equals' => '=',
            'not_equals' => '!=',
            'greater_than' => '>',
            'greater_or_equal' => '>=',
            'less_than' => '<',
            'less_or_equal' => '<=',
            default => throw ValidationException::withMessages(['config.filters' => 'عملگر فیلتر نامعتبر است.']),
        };

        $query->whereRaw("$identifier $operator $parameter", [$value], $boolean);
    }

    private function formula(array $formula): array
    {
        $bindings = [];
        $operands = [];
        foreach (['left', 'right'] as $side) {
            $value = $formula[$side];
            if (is_string($value)) {
                $operands[] = $this->identifier($value);
            } else {
                $operands[] = 'CAST(? AS NUMERIC)';
                $bindings[] = $value;
            }
        }

        [$left, $right] = $operands;
        $expression = match ($formula['operator']) {
            'add' => "($left + $right)",
            'subtract' => "($left - $right)",
            'multiply' => "($left * $right)",
            'divide' => "(1.0 * $left / NULLIF($right, 0))",
        };

        return [$expression, $bindings];
    }

    private function identifier(string $field): string
    {
        return DB::connection()->getQueryGrammar()->wrap($field);
    }
}
