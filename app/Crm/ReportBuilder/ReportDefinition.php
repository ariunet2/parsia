<?php

namespace App\Crm\ReportBuilder;

use App\Models\User;
use Illuminate\Validation\ValidationException;

class ReportDefinition
{
    private const SOURCES = ['sales', 'purchases', 'customers', 'products', 'profitability'];

    public static function normalize(string $source, array $config, User $viewer): array
    {
        if ($source === 'orders') {
            self::invalid('data_source', 'این گزارش ذخیره‌شده از منبع قدیمی سفارش‌ها استفاده می‌کند. با یکی از منابع موجود گزارش جدیدی بسازید.');
        }

        self::allow($source, self::SOURCES, 'data_source');
        self::allow($config['version'] ?? 1, [1], 'version');
        if (! array_key_exists('version', $config)) {
            $config = self::legacyTemplate($source, $config);
        }

        $catalog = app(FieldCatalog::class);
        if (! $catalog->allows($source, $viewer)) {
            self::invalid('data_source', 'این منبع گزارش برای کاربر در دسترس نیست.');
        }
        $field = static function (mixed $key) use ($catalog, $source, $viewer): array {
            if (! is_string($key) || ! ($metadata = $catalog->field($source, $viewer, $key))) {
                self::invalid('field', 'یکی از فیلدهای گزارش برای این منبع یا کاربر در دسترس نیست.');
            }

            return $metadata;
        };

        $groups = [];
        foreach (self::rows($config['grouping'] ?? [], 'grouping', 12) as $group) {
            $key = self::fieldKey($group['field'] ?? null, $source === 'sales');
            if (! $field($key)['groupable']) {
                self::invalid('grouping', 'گروه‌بندی بر اساس این فیلد در دسترس نیست.');
            }
            $groups[$key] = ['field' => $key];
        }

        $columns = [];
        $columnKeys = [];
        $types = [];
        $aggregate = false;
        foreach (self::rows($config['columns'] ?? [], 'columns', 30) as $column) {
            $key = self::fieldKey($column['field'] ?? null);
            $canonicalKey = strtolower($key);
            if (isset($columnKeys[$canonicalKey])) {
                self::invalid('columns', 'فیلد هر ستون باید یکتا باشد.');
            }
            $columnKeys[$canonicalKey] = true;
            $aggregation = self::allow($column['aggregation'] ?? 'none', ['none', 'sum', 'avg', 'min', 'max', 'count'], 'columns');
            $normalized = ['field' => $key, 'aggregation' => $aggregation];
            if (array_key_exists('formula', $column)) {
                if (! preg_match('/^[A-Za-z][A-Za-z0-9_]{0,62}$/D', $key) || $aggregation !== 'none') {
                    self::invalid('columns', 'ستون محاسباتی باید کلید ساده‌ای داشته باشد و نمی‌تواند از تجمیع استفاده کند.');
                }
                $formula = self::object($column['formula'], 'columns');
                $normalized['formula'] = [
                    'operator' => self::allow($formula['operator'] ?? null, ['add', 'subtract', 'multiply', 'divide'], 'columns'),
                    'left' => $formula['left'] ?? null,
                    'right' => $formula['right'] ?? null,
                ];
                $types[$key] = 'number';
                $metadata = [];
            } else {
                $metadata = $field($key);
                $type = $metadata['type'];
                if (! in_array($aggregation, $metadata['aggregations'], true) || (($metadata['legacy'] ?? false) && $aggregation !== 'none')) {
                    self::invalid('columns', 'این نوع تجمیع برای فیلد انتخاب‌شده در دسترس نیست.');
                }
                $types[$key] = $aggregation === 'count' ? 'number' : $type;
                $aggregate = $aggregate || $aggregation !== 'none';
            }
            $label = $column['label'] ?? $metadata['label'] ?? $key;
            if (! is_string($label) || mb_strlen($label) > 160) {
                self::invalid('columns', 'عنوان ستون می‌تواند حداکثر ۱۶۰ نویسه داشته باشد.');
            }

            $columns[$key] = ['label' => $label] + $normalized;
        }
        if ($columns === []) {
            self::invalid('columns', 'حداقل یک ستون گزارش را انتخاب کنید.');
        }

        $selected = static function (mixed $key) use ($columns): string {
            $key = self::fieldKey($key);
            if (! isset($columns[$key])) {
                self::invalid('field', 'یکی از ستون‌های انتخاب‌شده را به‌عنوان فیلد تعیین کنید.');
            }

            return $key;
        };
        foreach ($groups as $key => $group) {
            if (! isset($columns[$key]) || isset($columns[$key]['formula']) || $columns[$key]['aggregation'] !== 'none') {
                self::invalid('grouping', 'برای گروه‌بندی، ستونی را انتخاب کنید که تجمیع ندارد.');
            }
        }
        foreach ($columns as $key => $column) {
            if (isset($column['formula'])) {
                foreach (['left', 'right'] as $side) {
                    $operand = $column['formula'][$side];
                    if ((is_int($operand) || is_float($operand)) && is_finite((float) $operand)) {
                        continue;
                    }
                    if (! is_string($operand) || ! isset($types[$operand]) || ! self::numeric($types[$operand]) || isset($columns[$operand]['formula'])) {
                        self::invalid('columns', 'ورودی‌های فرمول باید عدد یا یکی از ستون‌های عددی انتخاب‌شده باشند.');
                    }
                }
            } elseif (($aggregate || $groups !== []) && $column['aggregation'] === 'none' && ! isset($groups[$key])) {
                self::invalid('grouping', 'همهٔ ستون‌های انتخاب‌شدهٔ بدون تجمیع را گروه‌بندی کنید.');
            }
        }

        $sorting = [];
        foreach (self::rows($config['sorting'] ?? [], 'sorting', 12) as $sort) {
            $key = $selected($sort['field'] ?? null);
            $sorting[$key] = [
                'field' => $key,
                'direction' => self::allow($sort['direction'] ?? 'asc', ['asc', 'desc'], 'sorting'),
            ];
        }

        $filters = self::object($config['filters'] ?? [], 'filters');
        if (array_is_list($filters)) {
            $filters = ['operator' => 'and', 'children' => $filters];
        }
        $remaining = 50;
        $chart = null;
        if (isset($config['chart'])) {
            $options = self::object($config['chart'], 'chart');
            $y = $selected($options['y_axis'] ?? null);
            if (! self::numeric($types[$y])) {
                self::invalid('chart', 'برای محور مقادیر نمودار، ستونی عددی انتخاب کنید.');
            }
            $chart = [
                'type' => self::allow($options['type'] ?? null, ['bar', 'line', 'pie'], 'chart'),
                'x_axis' => $selected($options['x_axis'] ?? null),
                'y_axis' => $y,
            ];
        }

        $formats = [];
        foreach (self::rows($config['conditional_formats'] ?? [], 'conditional_formats', 30) as $format) {
            $key = $selected($format['field'] ?? null);
            $formats[] = ['field' => $key] + self::condition($format, $types[$key], 'conditional_formats') + [
                'style' => self::allow($format['style'] ?? null, ['positive', 'warning', 'negative'], 'conditional_formats'),
            ];
        }

        $dates = self::dates($config['date_range'] ?? [], 'date_range');
        $comparison = null;
        if (isset($config['comparison'])) {
            if (! isset($dates['from'], $dates['to'])) {
                self::invalid('comparison', 'برای مقایسه، تاریخ آغاز و پایان بازهٔ اصلی گزارش را انتخاب کنید.');
            }
            $options = self::object($config['comparison'], 'comparison');
            $mode = self::allow($options['mode'] ?? null, ['previous_period', 'custom'], 'comparison');
            $comparison = ['mode' => $mode];
            if ($mode === 'custom') {
                $comparison += self::dates($options, 'comparison');
                if (! isset($comparison['from'], $comparison['to'])) {
                    self::invalid('comparison', 'تاریخ آغاز و پایان بازهٔ مقایسه را انتخاب کنید.');
                }
            }
        }

        return [
            'version' => 1,
            'columns' => array_values($columns),
            'grouping' => array_values($groups),
            'sorting' => array_values($sorting),
            'filters' => self::filterTree($filters, $field, $remaining),
            'date_range' => $dates,
            'comparison' => $comparison,
            'chart' => $chart,
            'conditional_formats' => $formats,
        ];
    }

    private static function legacyTemplate(string $source, array $config): array
    {
        $columns = $config['columns'] ?? null;
        if (! is_array($columns) || ! array_is_list($columns)) {
            return $config;
        }

        $fields = array_column($columns, 'field');
        if (($config['grouping'] ?? []) === []) {
            if ($source === 'sales' && $fields === ['customer_name', 'product_name', 'quantity', 'unit_price', 'total_amount', 'discount', 'created_at']
                && array_column($columns, 'aggregation') === ['none', 'none', 'sum', 'avg', 'sum', 'sum', 'none']) {
                $config['grouping'] = [['field' => 'customer_name'], ['field' => 'product_name'], ['field' => 'created_at']];
            } elseif ($source === 'customers' && $fields === ['name', 'email', 'phone', 'city', 'total_purchases', 'last_purchase_date']
                && ($columns[4]['aggregation'] ?? null) === 'sum' && count(array_column($columns, 'aggregation')) === 1) {
                $config['columns'][4]['aggregation'] = 'none';
            }
        }

        if ($source === 'sales' && $fields === ['created_at', 'total_amount']
            && ($config['grouping'] ?? null) === [['field' => 'DATE(created_at)']]
            && ($config['chart']['type'] ?? null) === 'area') {
            $config['chart']['type'] = 'line';
        }

        return $config;
    }

    private static function filterTree(array $group, callable $field, int &$remaining, int $depth = 1): array
    {
        if ($depth > 5) {
            self::invalid('filters', 'گروه‌های فیلتر می‌توانند حداکثر پنج سطح تودرتو داشته باشند.');
        }
        $operator = self::allow($group['operator'] ?? null, ['and', 'or'], 'filters');
        $children = [];
        foreach (self::rows($group['children'] ?? null, 'filters', 50) as $node) {
            if (--$remaining < 0) {
                self::invalid('filters', 'در مجموع حداکثر ۵۰ فیلتر و گروه تودرتو وارد کنید.');
            }
            if (array_key_exists('children', $node)) {
                $children[] = self::filterTree($node, $field, $remaining, $depth + 1);
            } else {
                $key = self::fieldKey($node['field'] ?? null);
                $metadata = $field($key);
                if (! $metadata['filterable']) {
                    self::invalid('filters', 'فیلتر بر اساس این فیلد در دسترس نیست.');
                }

                $children[] = ['field' => $key] + self::condition($node, $metadata['type'], 'filters');
            }
        }
        if ($depth > 1 && $children === []) {
            self::invalid('filters', 'هر گروه فیلتر تودرتو باید حداقل یک شرط داشته باشد.');
        }

        return ['operator' => $operator, 'children' => $children];
    }

    private static function condition(array $item, string $type, string $path): array
    {
        $operators = ['equals', 'not_equals', 'in', 'not_in', 'is_null', 'is_not_null'];
        if (self::numeric($type) || in_array($type, ['date', 'datetime'], true)) {
            array_push($operators, 'greater_than', 'greater_or_equal', 'less_than', 'less_or_equal', 'between');
        } elseif (in_array($type, ['text', 'string'], true)) {
            array_push($operators, 'contains', 'not_contains', 'starts_with', 'ends_with');
        }

        $operator = self::allow($item['operator'] ?? null, $operators, $path);
        $value = $item['value'] ?? null;
        if (in_array($operator, ['is_null', 'is_not_null'], true)) {
            $value = null;
        } elseif (in_array($operator, ['in', 'not_in'], true)) {
            if (! is_array($value) || ! array_is_list($value) || $value === [] || count($value) > 100) {
                self::invalid($path, 'بین ۱ تا ۱۰۰ مقدار انتخاب کنید.');
            }
            $value = array_map(fn ($entry) => self::scalar($entry, $type, $path), $value);
        } elseif ($operator === 'between') {
            $range = self::object($value, $path);
            $value = [
                'min' => self::scalar($range['min'] ?? null, $type, $path),
                'max' => self::scalar($range['max'] ?? null, $type, $path),
            ];
            if ($value['min'] > $value['max']) {
                self::invalid($path, 'کران بالا باید بزرگ‌تر یا برابر کران پایین باشد.');
            }
        } else {
            $value = self::scalar($value, $type, $path);
        }

        return ['operator' => $operator, 'value' => $value];
    }

    private static function scalar(mixed $value, string $type, string $path): mixed
    {
        if (self::numeric($type)) {
            if ((is_int($value) || is_float($value) || (is_string($value) && strlen($value) <= 64 && is_numeric($value))) && is_finite((float) $value)) {
                return is_string($value) ? trim($value) : $value;
            }
        } elseif (in_array($type, ['date', 'datetime'], true)) {
            return self::date($value, $path);
        } elseif (in_array($type, ['bool', 'boolean'], true)) {
            if (in_array($value, [true, false, 1, 0, '1', '0'], true)) {
                return (bool) $value;
            }
        } elseif (is_string($value) && mb_strlen($value) <= 500) {
            return $value;
        }

        self::invalid($path, 'مقداری متناسب با نوع فیلد انتخاب‌شده وارد کنید.');
    }

    private static function dates(mixed $range, string $path): array
    {
        $range = self::object($range, $path);
        $dates = [];
        foreach (['from', 'to'] as $key) {
            if (isset($range[$key]) && $range[$key] !== '') {
                $dates[$key] = self::date($range[$key], $path);
            }
        }
        if (isset($dates['from'], $dates['to']) && $dates['from'] > $dates['to']) {
            self::invalid($path, 'تاریخ پایان باید برابر یا بعد از تاریخ آغاز باشد.');
        }

        return $dates;
    }

    private static function date(mixed $value, string $path): string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            self::invalid($path, 'تاریخ معتبری با قالب YYYY-MM-DD وارد کنید.');
        }

        return $value;
    }

    private static function numeric(string $type): bool
    {
        return in_array($type, ['number', 'integer', 'decimal', 'float', 'currency'], true);
    }

    private static function fieldKey(mixed $key, bool $allowLegacySalesDay = false): string
    {
        if (! is_string($key)) {
            self::invalid('field', 'یک فیلد معتبر برای گزارش انتخاب کنید.');
        }

        return $allowLegacySalesDay && $key === 'DATE(created_at)' ? 'created_at' : $key;
    }

    private static function rows(mixed $value, string $path, int $limit): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > $limit) {
            self::invalid($path, "حداکثر {$limit} مورد انتخاب کنید.");
        }

        foreach ($value as $item) {
            self::object($item, $path);
        }

        return $value;
    }

    private static function object(mixed $value, string $path): array
    {
        if (! is_array($value)) {
            self::invalid($path, 'ساختار تنظیمات گزارش معتبر نیست.');
        }

        return $value;
    }

    private static function allow(mixed $value, array $allowed, string $path): mixed
    {
        if (! in_array($value, $allowed, true)) {
            self::invalid($path, 'یکی از گزینه‌های موجود گزارش را انتخاب کنید.');
        }

        return $value;
    }

    private static function invalid(string $path, string $message): never
    {
        throw ValidationException::withMessages([$path === 'data_source' ? $path : "config.{$path}" => $message]);
    }
}
