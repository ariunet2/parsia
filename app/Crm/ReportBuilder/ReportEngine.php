<?php

namespace App\Crm\ReportBuilder;

use App\Crm\Reporting\ReportFilter;
use App\Models\CustomReport;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReportEngine
{
    private const MAX_ROWS = 10000;
    private const MAX_COMPARISON_GROUPS = 100;

    public function __construct(
        private QueryBuilder $queries,
        private ChartGenerator $charts,
        private FieldCatalog $catalog,
    ) {}

    public function execute(CustomReport $report, User $viewer, int $limit = 100, ?array $sort = null, int $page = 1): array
    {
        [$source, $config, $range] = $this->definition($report, $viewer);
        $limit = max(1, min(self::MAX_ROWS, $limit));
        $groups = array_column($config['grouping'], 'field');
        $columns = $this->columns($source, $viewer, $config['columns']);
        $base = $this->queries->base($source, $viewer, $range, $config['filters']);
        $query = $this->queries->rows($base, $columns, $groups);
        $rowCount = DB::query()->fromSub(clone $query, 'counted_report')->count();
        $sorting = $config['sorting'];
        if ($sort !== null) {
            if (! in_array($sort['field'] ?? null, array_column($columns, 'field'), true)
                || ! in_array($sort['direction'] ?? null, ['asc', 'desc'], true)) {
                throw ValidationException::withMessages(['sort' => 'یک ستون گزارش و جهت مرتب‌سازی را انتخاب کنید.']);
            }
            $sorting = [$sort, ...array_filter($sorting, static fn (array $rule) => $rule['field'] !== $sort['field'])];
        }
        $this->sort($query, $sorting, $groups);
        if ($groups === [] && ! $this->isAggregate($columns)) {
            $query->orderBy('__row_id');
        }
        $lastPage = $rowCount === 0 ? 1 : intdiv($rowCount - 1, $limit) + 1;
        $requestedPage = min(max($page, 1), $lastPage);
        $pageQuery = (clone $query)->offset(($requestedPage - 1) * $limit)->limit($limit);
        $data = $pageQuery->get()->map(fn (object $row) => $this->row($row, $groups))->all();
        $summary = $this->queries->summary($base, $columns);
        $chart = null;
        if ($config['chart'] !== null) {
            $chartData = $requestedPage === 1
                ? collect(array_slice($data, 0, 100))
                : $query->limit(min($limit, 100))->get();
            $chart = $this->charts->generate(
                $chartData,
                $config['chart'] + ['series_label' => array_column($columns, 'label', 'field')[$config['chart']['y_axis']]],
            );
        }
        $result = [
            'data' => $data,
            'columns' => $columns,
            'summary' => $summary,
            'chart' => $chart,
            'row_count' => $rowCount,
            'truncated' => $rowCount > $limit,
            'page' => $requestedPage,
            'per_page' => $limit,
            'has_more' => $requestedPage < $lastPage,
            'conditional_formats' => $config['conditional_formats'],
        ];

        if ($config['comparison'] !== null) {
            $previous = $config['comparison']['mode'] === 'previous_period'
                ? $range->previous()
                : ReportFilter::fromArray(array_intersect_key($config['comparison'], ['from' => true, 'to' => true]));
            $previousBase = $this->queries->base($source, $viewer, $previous, $config['filters']);
            $result['comparison'] = $this->compare($base, $previousBase, $columns, $groups, $summary);
        }

        return $result;
    }

    public function drilldown(CustomReport $report, User $viewer, array $locator, int $limit = 100): array
    {
        [$source, $config, $range] = $this->definition($report, $viewer);
        $groups = array_column($config['grouping'], 'field');
        $limit = max(1, min(self::MAX_ROWS, $limit));
        $predicates = $this->predicates($source, $viewer, $groups, $locator, $this->isAggregate($config['columns']));
        $fields = array_values(array_filter($this->catalog->fields($source, $viewer), static fn (array $field) => in_array('none', $field['aggregations'], true)));
        $base = $this->queries->base($source, $viewer, $range, $config['filters']);
        if (isset($predicates['id']) && in_array($source, ['sales', 'purchases', 'profitability'], true)) {
            $invoice = (clone $base)->select('invoice_id')->where('id', $predicates['id']);
            $base->whereIn('invoice_id', $invoice);
        } else {
            $this->queries->restrictGroup($base, $predicates, $this->numericFields($fields));
        }
        $count = (clone $base)->count();

        return [
            'data' => $this->queries->detail($base, array_column($fields, 'field'), $limit),
            'columns' => array_map(static fn (array $field) => array_intersect_key($field, ['field' => true, 'label' => true, 'type' => true]) + ['aggregation' => 'none'], $fields),
            'row_count' => $count,
            'truncated' => $count > $limit,
        ];
    }

    private function definition(CustomReport $report, User $viewer): array
    {
        $source = $report->data_source;
        abort_unless(is_string($source) && $this->catalog->allows($source, $viewer), 403);
        $config = ReportDefinition::normalize($source, $report->config ?? [], $viewer);

        return [$source, $config, ReportFilter::fromArray($config['date_range'])];
    }

    private function columns(string $source, User $viewer, array $columns): array
    {
        foreach ($columns as &$column) {
            $column['type'] = isset($column['formula']) || $column['aggregation'] === 'count'
                ? 'number'
                : $this->catalog->field($source, $viewer, $column['field'])['type'];
        }

        return $columns;
    }

    private function isAggregate(array $columns): bool
    {
        return array_filter($columns, static fn (array $column) => $column['aggregation'] !== 'none') !== [];
    }

    private function sort(Builder $query, array $sorting, array $groups): void
    {
        foreach ($sorting as $rule) {
            $query->orderBy($rule['field'], $rule['direction']);
        }
        foreach ($groups as $field) {
            $query->orderBy($field);
        }
    }

    private function row(object $record, array $groups): array
    {
        $row = (array) $record;
        $locator = array_key_exists('__row_id', $row)
            ? ['id' => (int) $row['__row_id']]
            : ['group' => array_intersect_key($row, array_fill_keys($groups, true))];
        unset($row['__row_id']);

        return $row + ['__drilldown' => $locator];
    }

    private function predicates(string $source, User $viewer, array $groups, array $locator, bool $aggregate): array
    {
        if ($groups === [] && ! $aggregate && array_keys($locator) === ['id'] && is_int($locator['id']) && $locator['id'] > 0) {
            return $locator;
        }
        if (($groups !== [] || $aggregate) && array_keys($locator) === ['group'] && is_array($locator['group'])) {
            $predicates = $locator['group'];
            if (count($predicates) === count($groups) && array_diff($groups, array_keys($predicates)) === []) {
                foreach ($predicates as $key => $value) {
                    $type = $this->catalog->field($source, $viewer, $key)['type'];
                    if ($value !== null && ($type === 'number' ? ! (is_numeric($value) && is_finite((float) $value)) : ! is_string($value))
                        || is_string($value) && strlen($value) > 1024) {
                        throw ValidationException::withMessages(['locator' => 'شناسهٔ ردیف گزارش معتبر نیست.']);
                    }
                }

                return $predicates;
            }
        }

        throw ValidationException::withMessages(['locator' => 'شناسهٔ ردیف گزارش معتبر نیست.']);
    }

    private function compare(Builder $current, Builder $previous, array $columns, array $groups, array $summary): array
    {
        $previousSummary = $this->queries->summary($previous, $columns);
        $result = ['summary' => $this->changes($summary, $previousSummary), 'rows' => [], 'truncated' => false];
        if ($groups === [] || $summary === []) {
            return $result;
        }

        $sides = [];
        foreach ([$current, $previous] as $base) {
            $query = $this->queries->rows($base, $columns, $groups);
            $this->sort($query, [], $groups);
            $records = $query->limit(self::MAX_COMPARISON_GROUPS + 1)->get();
            $result['truncated'] = $result['truncated'] || $records->count() > self::MAX_COMPARISON_GROUPS;
            $sides[] = $this->indexGroups($records->take(self::MAX_COMPARISON_GROUPS), $groups);
        }
        [$now, $before] = $sides;
        if ($result['truncated']) {
            $now += $this->comparisonMatches($current, $columns, $groups, array_diff_key($before, $now));
            $before += $this->comparisonMatches($previous, $columns, $groups, array_diff_key($now, $before));
        }
        foreach ($now + $before as $key => $record) {
            $result['rows'][] = [
                'group' => $record['group'],
                'metrics' => $this->changes($now[$key]['values'] ?? [], $before[$key]['values'] ?? [], array_keys($summary)),
            ];
        }

        return $result;
    }

    private function indexGroups(iterable $records, array $groups): array
    {
        $indexed = [];
        foreach ($records as $record) {
            $values = (array) $record;
            $group = [];
            foreach ($groups as $field) {
                $group[$field] = $values[$field];
            }
            $indexed[serialize($group)] = ['group' => $group, 'values' => $values];
        }

        return $indexed;
    }

    private function comparisonMatches(Builder $base, array $columns, array $groups, array $missing): array
    {
        if ($missing === []) {
            return [];
        }
        $numeric = $this->numericFields($columns);
        $matched = (clone $base)->where(function (Builder $conditions) use ($missing, $numeric): void {
            foreach ($missing as $record) {
                $conditions->orWhere(fn (Builder $tuple) => $this->queries->restrictGroup($tuple, $record['group'], $numeric));
            }
        });

        return $this->indexGroups($this->queries->rows($matched, $columns, $groups)->get(), $groups);
    }

    private function numericFields(array $columns): array
    {
        return array_fill_keys(array_column(array_filter($columns, static fn (array $column) => $column['type'] === 'number'), 'field'), true);
    }

    private function changes(array $current, array $previous, ?array $fields = null): array
    {
        $changes = [];
        foreach ($fields ?? array_keys($current) as $field) {
            $now = $current[$field] ?? null;
            $before = $previous[$field] ?? null;
            $delta = is_numeric($now) && is_numeric($before) ? $now - $before : null;
            $changes[$field] = [
                'current' => $now,
                'previous' => $before,
                'delta' => $delta,
                'percent' => $delta !== null && (float) $before !== 0.0 ? $delta / abs((float) $before) * 100 : null,
            ];
        }

        return $changes;
    }
}
