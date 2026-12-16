<?php

namespace App\Crm\Reporting;

use App\Crm\Activity\ActivityTime;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * گزارش فروش بر پایهٔ ردیف‌های فاکتور و برگشت. مبلغ‌ها به تومان‌اند و برگشت فروش با علامت منفی ذخیره شده است.
 * سود ناخالص فقط برای کاربر دارای مجوز سود و فقط از ردیف‌هایی که بها دارند محاسبه می‌شود.
 */
final class SalesReport
{
    public const DIMENSIONS = ['customer', 'product', 'product_group', 'agent', 'region', 'city', 'province'];

    public const GRANULARITIES = ['day', 'month', 'year'];

    private const COLUMNS = [
        'customer' => ['c.id', 'c.display_name'],
        'product' => ['p.id', 'p.name'],
        'product_group' => ['p.group_code', 'p.group_name'],
        'agent' => [ReportFilter::AGENT_EXPRESSION, null],
        'region' => ['c.region', 'c.region'],
        'city' => ['c.city', 'c.city'],
        'province' => ['c.province', 'c.province'],
    ];

    private const CHANGE_METRICS = ['invoice_amount', 'return_amount', 'discount_amount', 'net_sales', 'invoice_count', 'quantity', 'weight_kg', 'gross_profit'];

    public function __construct(private readonly User $user) {}

    /** @return array{current: array<string, mixed>, previous: array<string, mixed>, change: array<string, array<string, float|null>>} */
    public function summary(ReportFilter $filter): array
    {
        $current = $this->totals($filter);
        $previous = $this->totals($filter->previous());
        $change = [];
        foreach (self::CHANGE_METRICS as $metric) {
            if (array_key_exists($metric, $current)) {
                $change[$metric] = self::change((float) $current[$metric], (float) $previous[$metric]);
            }
        }

        return compact('current', 'previous', 'change');
    }

    /** روند فروش به تفکیک روز، ماه یا سال شمسی (به وقت تهران). @return list<array<string, mixed>> */
    public function series(ReportFilter $filter, string $granularity): array
    {
        $key = match ($granularity) {
            'day' => 'i.local_date',
            'month' => '(i.jalali_year * 100 + i.jalali_month)',
            'year' => 'i.jalali_year',
            default => throw new InvalidArgumentException('گام زمانی معتبر نیست.'),
        };

        return $this->grouped($filter, $key, null)
            ->whereNotNull('i.local_date')
            ->orderByRaw('group_key')
            ->get()
            ->map(fn (object $row): array => [
                'key' => (string) $row->group_key,
                'label' => self::bucketLabel($granularity, (string) $row->group_key),
            ] + $this->metrics($row))
            ->all();
    }

    /** فروش به تفکیک مشتری، کالا، گروه کالا، کارشناس یا منطقه، با سهم از کل و مقایسهٔ اختیاری با دورهٔ قبل. @return list<array<string, mixed>> */
    public function breakdown(ReportFilter $filter, string $dimension, int $limit = 100, bool $compare = false): array
    {
        [$key, $label] = self::COLUMNS[$dimension] ?? throw new InvalidArgumentException('بُعد گزارش معتبر نیست.');
        $total = (float) $this->totals($filter)['net_sales'];
        $rows = $this->grouped($filter, $key, $label)
            ->orderByRaw('net_sales DESC')
            ->orderByRaw('group_key')
            ->limit(max(1, min(500, $limit)))
            ->get();
        $agents = $dimension === 'agent'
            ? DB::table('users')->whereIn('id', $rows->pluck('group_key')->filter()->all())->pluck('name', 'id')
            : collect();
        $previous = $compare
            ? $this->grouped($filter->previous(), $key, $label)->get()->keyBy(fn (object $row): string => (string) $row->group_key)
            : collect();

        return $rows->map(function (object $row) use ($dimension, $total, $agents, $previous, $compare): array {
            $item = [
                'key' => $row->group_key,
                'label' => ($dimension === 'agent' ? $agents->get($row->group_key) : ($row->group_label ?? null)) ?? 'نامشخص',
            ] + $this->metrics($row);
            $item['share_percent'] = $total != 0.0 ? round($item['net_sales'] / $total * 100, 1) : null;
            if ($compare) {
                $before = (float) ($previous->get((string) $row->group_key)->net_sales ?? 0);
                $item['previous_net_sales'] = round($before, 2);
                $item['change'] = self::change($item['net_sales'], $before);
            }

            return $item;
        })->all();
    }

    /** @return array<string, mixed> */
    public function totals(ReportFilter $filter): array
    {
        $row = ReportAccess::salesLines($filter, $this->user)->selectRaw(implode(', ', $this->metricColumns()))->first();

        return $this->metrics($row);
    }

    private function grouped(ReportFilter $filter, string $keyExpression, ?string $labelExpression): Builder
    {
        $select = "{$keyExpression} AS group_key".($labelExpression !== null ? ", MAX({$labelExpression}) AS group_label" : '');

        return ReportAccess::salesLines($filter, $this->user)
            ->selectRaw($select.', '.implode(', ', $this->metricColumns()))
            ->groupByRaw($keyExpression);
    }

    /** @return list<string> */
    private function metricColumns(): array
    {
        $columns = [
            "COALESCE(SUM(CASE WHEN i.document_type = 'invoice' THEN l.net_amount END), 0) AS invoice_amount",
            "COALESCE(-SUM(CASE WHEN i.document_type = 'return' THEN l.net_amount END), 0) AS return_amount",
            "COALESCE(SUM(CASE WHEN i.document_type = 'invoice' THEN l.discount_amount END), 0) AS discount_amount",
            'COALESCE(SUM(l.net_amount), 0) AS net_sales',
            "COUNT(DISTINCT CASE WHEN i.document_type = 'invoice' THEN i.id END) AS invoice_count",
            'COALESCE(SUM(l.quantity), 0) AS quantity',
            'COALESCE(SUM(CASE WHEN p.weight_kg IS NOT NULL THEN l.quantity * p.weight_kg END), 0) AS weight_kg',
        ];
        if (ReportAccess::canViewProfit($this->user)) {
            $columns[] = 'COALESCE(SUM(CASE WHEN l.cost_amount IS NOT NULL THEN l.net_amount - l.cost_amount END), 0) AS gross_profit';
            $columns[] = 'COALESCE(SUM(CASE WHEN l.cost_amount IS NOT NULL THEN l.net_amount END), 0) AS profit_base';
        }

        return $columns;
    }

    /** @return array<string, mixed> */
    private function metrics(object $row): array
    {
        $metrics = [
            'invoice_amount' => round((float) $row->invoice_amount, 2),
            'return_amount' => round((float) $row->return_amount, 2),
            'discount_amount' => round((float) $row->discount_amount, 2),
            'net_sales' => round((float) $row->net_sales, 2),
            'invoice_count' => (int) $row->invoice_count,
            'quantity' => round((float) $row->quantity, 3),
            'weight_kg' => round((float) $row->weight_kg, 3),
        ];
        if (ReportAccess::canViewProfit($this->user)) {
            $profit = round((float) $row->gross_profit, 2);
            $base = (float) $row->profit_base;
            $metrics['gross_profit'] = $profit;
            $metrics['margin_percent'] = $base != 0.0 ? round($profit / $base * 100, 2) : null;
        }

        return $metrics;
    }

    /** @return array{amount: float, percent: float|null} */
    private static function change(float $now, float $before): array
    {
        return [
            'amount' => round($now - $before, 2),
            'percent' => $before != 0.0 ? round(($now - $before) / abs($before) * 100, 1) : null,
        ];
    }

    /** برچسب ماه شمسی از کلید سال*۱۰۰+ماه. */
    public static function monthLabel(int $key): string
    {
        return JalaliCalendar::MONTHS[((int) $key % 100) - 1].' '.intdiv((int) $key, 100);
    }

    private static function bucketLabel(string $granularity, string $key): string
    {
        return match ($granularity) {
            'day' => vsprintf('%04d/%02d/%02d', JalaliCalendar::parts(CarbonImmutable::parse($key.' 00:00:00', ActivityTime::TIMEZONE))),
            'month' => self::monthLabel((int) $key),
            default => $key,
        };
    }
}
