<?php

namespace App\Crm\Ai;

use App\Crm\Activity\ActivityTime;
use App\Crm\ReportBuilder\ReportDefinition;
use App\Crm\ReportBuilder\ReportEngine;
use App\Crm\Reporting\JalaliCalendar;
use App\Crm\Reporting\ReportAccess;
use App\Crm\Reporting\ReportFilter;
use App\Models\CustomReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** اجرای قصد روی دادهٔ واقعی و موتور مشترک گزارش‌ساز. */
final class InquiryRunner
{
    public function __construct(
        private ReportEngine $engine,
        private PersianQuestion $questions,
    ) {}

    /** @return array<string, mixed> */
    public function answer(User $viewer, string $question): array
    {
        $plan = $this->questions->plan($question);
        if (! $plan['understood']) {
            return ['plan' => $plan, 'blocks' => []];
        }

        $blocks = match ($plan['kind']) {
            'report' => $this->report($viewer, $plan),
            'drop' => $this->drop($viewer),
            'single_group' => [$this->table('single_group', $plan['title'], $plan['note'], $this->singleGroup($viewer, $plan), 'یافته قطعی')],
            'margin_shift' => [$this->table('margin_shift', $plan['title'], $plan['note'], $this->marginShift($viewer, $plan), 'یافته قطعی')],
            'yalda' => [$this->table('yalda', $plan['title'], $plan['note'], $this->yalda($viewer, (int) $plan['year']), 'یافته قطعی')],
            'unit_price' => [$this->table('unit_price', $plan['title'], $plan['note'], $this->unitPrice($viewer, $plan), 'یافته قطعی')],
            'agents' => [$this->table('agents', $plan['title'], $plan['note'], $this->agents($viewer, $plan), 'یافته قطعی')],
            'monthly' => [$this->table('monthly', $plan['title'], $plan['note'], $this->monthly($viewer, (int) $plan['year']), 'یافته قطعی')],
            'quiet_buyers' => [$this->table('quiet_buyers', $plan['title'], $plan['note'], $this->quietBuyers($viewer, (int) $plan['threshold']), 'یافته قطعی')],
            default => [],
        };

        return ['plan' => $plan, 'blocks' => $blocks];
    }

    /** @param array<string, mixed> $plan @return list<array<string, mixed>> */
    private function report(User $viewer, array $plan): array
    {
        if (! app(\App\Crm\ReportBuilder\FieldCatalog::class)->allows($plan['source'], $viewer)) {
            return [$this->message('این گزارش به سود یا خرید نیاز دارد و برای سطح دسترسی شما بسته است.')];
        }

        try {
            $config = ReportDefinition::normalize($plan['source'], $plan['config'], $viewer);
        } catch (ValidationException $exception) {
            return [$this->message($exception->getMessage())];
        }

        $report = new CustomReport([
            'name' => $plan['title'],
            'description' => $plan['note'],
            'data_source' => $plan['source'],
            'config' => $config,
        ]);
        $result = $this->engine->execute($report, $viewer, (int) $plan['limit']);

        return [[
            'type' => 'report',
            'title' => $plan['title'],
            'note' => $plan['note'],
            'level' => 'یافته قطعی',
            'source' => $plan['source'],
            'config' => $config,
            'result' => $result,
            'customers' => $this->customerIds($result['data'] ?? []),
        ]];
    }

    /** @return list<array<string, mixed>> */
    private function drop(User $viewer): array
    {
        $now = CarbonImmutable::now('UTC');
        [$year, $month, $day] = JalaliCalendar::parts($now);
        $current = ReportFilter::fromArray([
            'from' => $this->day(JalaliCalendar::monthStart($year, $month)),
            'to' => $this->day($now),
        ], $now);
        $previousStart = JalaliCalendar::monthStart($year, $month - 1);
        $previous = ReportFilter::fromArray([
            'from' => $this->day($previousStart),
            'to' => $this->day($previousStart->addDays(max($day - 1, 0))),
        ], $now);
        $nowSales = $this->totals($viewer, $current);
        $beforeSales = $this->totals($viewer, $previous);
        $delta = $nowSales['amount'] - $beforeSales['amount'];
        $lost = $this->customerShift($viewer, $current, $previous);

        $factors = [
            $this->factor('تعداد مشتریان فعال', $nowSales['customers'], $beforeSales['customers'], 'یافته قطعی', 'شمارش مشتریانی که در هر بازه حداقل یک فروش غیربرگشتی داشته‌اند.'),
            $this->factor('تعداد فاکتور', $nowSales['invoices'], $beforeSales['invoices'], 'یافته قطعی', 'سندهای فروش نهایی، بدون برگشت و ابطال.'),
            $this->factor('میانگین مبلغ فاکتور', $nowSales['average_invoice'], $beforeSales['average_invoice'], 'الگوی آماری', 'میانگین است و به‌تنهایی علت افت را ثابت نمی‌کند.'),
            $this->factor('وزن فروش', $nowSales['weight'], $beforeSales['weight'], 'یافته قطعی', 'فقط ردیف‌هایی که وزن کالا ثبت شده در این عدد هستند.'),
            $this->factor('قیمت هر کیلو', $nowSales['price_per_kg'], $beforeSales['price_per_kg'], 'الگوی آماری', 'مبلغ خالص تقسیم بر وزن. تغییر قیمت لزوماً تصمیم تجاری نیست.'),
        ];

        return [
            [
                'type' => 'factors',
                'title' => 'اجزای تغییر فروش',
                'note' => 'بازهٔ ماه جاری تا امروز در برابر همین تعداد روز از ماه قبل. تغییر مبلغ: '.$this->money($delta).'.',
                'level' => 'یافته قطعی',
                'factors' => $factors,
                'action' => $delta < 0
                    ? 'مشتریانی که ماه قبل خریده‌اند و این ماه هنوز نخریده‌اند را به فهرست پیگیری بفرستید.'
                    : 'فروش این بازه کمتر از ماه قبل نیست. اگر به‌دنبال علت دیگری هستید، بازه را در سؤال نام ببرید.',
            ],
            $this->table('drop_customers', 'مشتریان بدون تکرار خرید', 'خرید ماه قبل منهای مشتریانی که در ماه جاری هم خریده‌اند.', $lost, 'یافته قطعی'),
            $this->table('drop_products', 'کالاها', 'تغییر مبلغ خالص به تفکیک کالا.', $this->groupedDelta($viewer, $current, $previous, 'p.name', 'کالا'), 'یافته قطعی'),
            $this->table('drop_regions', 'شهرها', 'تغییر مبلغ خالص به تفکیک شهر مشتری.', $this->groupedDelta($viewer, $current, $previous, 'c.city', 'شهر'), 'الگوی آماری'),
            $this->table('drop_agents', 'کارشناس‌ها', 'تغییر مبلغ خالص به تفکیک کارشناس مسئول.', $this->groupedDelta($viewer, $current, $previous, 'agent.agent_name', 'کارشناس'), 'الگوی آماری'),
            $this->message('فرضیه: اگر افت تعداد مشتری بخش اصلی کاهش مبلغ است، تماس دوباره محتمل‌تر از تغییر قیمت است. این فرضیه با دادهٔ فعلی اثبات نمی‌شود.'),
        ];
    }

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, customers: list<int>} */
    private function singleGroup(User $viewer, array $plan): array
    {
        $lines = $this->lines($viewer, $plan['date_range'] ?? []);
        $rows = (clone $lines)
            ->where('i.document_type', 'invoice')
            ->groupBy('c.id', 'c.display_name')
            ->havingRaw('COUNT(DISTINCT p.group_name) = 1')
            ->selectRaw('c.id as customer_id, c.display_name as customer_name, MIN(p.group_name) as product_group, SUM(l.net_amount) as amount')
            ->orderByDesc('amount')
            ->limit(100)
            ->get();

        return $this->rows($rows, ['customer_name' => 'مشتری', 'product_group' => 'تنها گروه', 'amount' => 'مبلغ']);
    }

    /** @param array<string, mixed> $plan @return array{columns: list<string>, rows: list<array<string, mixed>>, customers: list<int>} */
    private function marginShift(User $viewer, array $plan): array
    {
        if (! ReportAccess::canViewProfit($viewer)) {
            return ['columns' => ['توضیح'], 'rows' => [['توضیح' => 'حاشیهٔ سود برای سطح دسترسی شما بسته است.']], 'customers' => []];
        }
        $current = $this->productProfit($viewer, $plan['date_range']);
        $previous = $this->productProfit($viewer, $plan['comparison']);
        $rows = [];
        foreach ($current as $name => $now) {
            $before = $previous[$name] ?? null;
            if ($before === null || $before['amount'] <= 0 || $now['amount'] <= $before['amount']) {
                continue;
            }
            if ($now['margin'] === null || $before['margin'] === null || $now['margin'] >= $before['margin']) {
                continue;
            }
            $rows[] = [
                'کالا' => $name,
                'فروش امسال' => $now['amount'],
                'فروش پارسال' => $before['amount'],
                'حاشیه امسال' => $now['margin'],
                'حاشیه پارسال' => $before['margin'],
            ];
        }

        return ['columns' => ['کالا', 'فروش امسال', 'فروش پارسال', 'حاشیه امسال', 'حاشیه پارسال'], 'rows' => $rows, 'customers' => []];
    }

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, customers: list<int>} */
    private function yalda(User $viewer, int $year): array
    {
        $lastAzar = ['from' => $this->day(JalaliCalendar::monthStart($year - 1, 9)), 'to' => $this->day(JalaliCalendar::monthStart($year - 1, 10)->subSecond())];
        $thisYear = ['from' => $this->day(JalaliCalendar::yearStart($year)), 'to' => $this->day(CarbonImmutable::now('UTC'))];
        $past = $this->lines($viewer, $lastAzar)->where('i.document_type', 'invoice')->select('c.id')->distinct();
        $current = $this->lines($viewer, $thisYear)->where('i.document_type', 'invoice')->select('c.id')->distinct();
        $rows = DB::query()->fromSub(
            $this->lines($viewer, $lastAzar)->where('i.document_type', 'invoice')->whereIn('c.id', $past)->whereNotIn('c.id', $current)
                ->groupBy('c.id', 'c.display_name')
                ->selectRaw('c.id as customer_id, c.display_name as customer_name, SUM(l.net_amount) as amount'),
            'quiet'
        )->orderByDesc('amount')->limit(100)->get();

        return $this->rows($rows, ['customer_name' => 'مشتری', 'amount' => 'خرید آذر پارسال']);
    }

    /** @param array<string, mixed> $plan @return array{columns: list<string>, rows: list<array<string, mixed>>, customers: list<int>} */
    private function unitPrice(User $viewer, array $plan): array
    {
        [$year, $month] = JalaliCalendar::parts(CarbonImmutable::now('UTC'));
        $from = JalaliCalendar::monthStart($year, $month - ((int) $plan['months'] - 1));
        $rows = $this->lines($viewer, ['from' => $this->day($from), 'to' => $this->day(CarbonImmutable::now('UTC'))])
            ->where('i.document_type', 'invoice')
            ->where('p.name', 'like', '%'.$plan['product'].'%')
            ->groupBy('p.name')
            ->selectRaw('p.name as product_name, SUM(l.net_amount) as amount, SUM(l.quantity * p.weight_kg) as weight')
            ->get()
            ->map(function (object $row): array {
                $weight = (float) $row->weight;

                return [
                    'کالا' => $row->product_name,
                    'مبلغ' => $row->amount,
                    'وزن' => $row->weight,
                    'قیمت هر کیلو' => $weight > 0 ? round(((float) $row->amount) / $weight) : 'وزن ثبت نشده',
                ];
            })->all();

        return ['columns' => ['کالا', 'مبلغ', 'وزن', 'قیمت هر کیلو'], 'rows' => $rows, 'customers' => []];
    }

    /** @param array<string, mixed> $plan @return array{columns: list<string>, rows: list<array<string, mixed>>, customers: list<int>} */
    private function agents(User $viewer, array $plan): array
    {
        $profit = ReportAccess::canViewProfit($viewer)
            ? 'SUM(l.net_amount - COALESCE(l.cost_amount, 0))'
            : 'NULL';
        $rows = $this->lines($viewer, $plan['date_range'])
            ->leftJoin('users as u', 'u.id', '=', DB::raw('COALESCE(i.assigned_user_id, c.assigned_user_id)'))
            ->where('i.document_type', 'invoice')
            ->groupBy('u.id', 'u.name')
            ->selectRaw("COALESCE(u.name, 'بدون کارشناس') as agent_name, SUM(l.net_amount) as amount, {$profit} as profit")
            ->orderByDesc('amount')
            ->get();
        $total = (float) $rows->sum('amount');
        $mapped = $rows->map(fn (object $row): array => [
            'کارشناس' => $row->agent_name,
            'فروش' => $row->amount,
            'سهم فروش' => $total > 0 ? round(((float) $row->amount) / $total * 100, 1) : 0,
            'سود ناخالص' => $row->profit,
        ])->all();

        return ['columns' => ['کارشناس', 'فروش', 'سهم فروش', 'سود ناخالص'], 'rows' => $mapped, 'customers' => []];
    }

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, customers: list<int>} */
    private function monthly(User $viewer, int $year): array
    {
        $rows = [];
        foreach (range(1, 12) as $month) {
            $current = $this->totals($viewer, ReportFilter::fromArray($this->monthBounds($year, $month)));
            $previous = $this->totals($viewer, ReportFilter::fromArray($this->monthBounds($year - 1, $month)));
            if ($current['amount'] == 0.0 && $previous['amount'] == 0.0) {
                continue;
            }
            $percent = $previous['amount'] != 0.0 ? round(($current['amount'] - $previous['amount']) / abs($previous['amount']) * 100, 1) : null;
            $rows[] = [
                'ماه' => JalaliCalendar::MONTHS[$month - 1],
                'امسال' => $current['amount'],
                'پارسال' => $previous['amount'],
                'درصد رشد' => $percent === null ? 'پارسال صفر بوده' : $percent,
            ];
        }

        return ['columns' => ['ماه', 'امسال', 'پارسال', 'درصد رشد'], 'rows' => $rows, 'customers' => []];
    }

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, customers: list<int>} */
    private function quietBuyers(User $viewer, int $threshold): array
    {
        $now = CarbonImmutable::now(ActivityTime::TIMEZONE)->startOfDay();
        $recentFrom = $now->subDays(30);
        $windowFrom = $now->subDays(120);
        $window = ['from' => $windowFrom->format('Y-m-d'), 'to' => $recentFrom->subDay()->format('Y-m-d')];
        $recent = ['from' => $recentFrom->format('Y-m-d'), 'to' => $now->format('Y-m-d')];
        $recentIds = $this->lines($viewer, $recent)->where('i.document_type', 'invoice')->select('c.id');
        $rows = $this->lines($viewer, $window)
            ->where('i.document_type', 'invoice')
            ->whereNotIn('c.id', $recentIds)
            ->groupBy('c.id', 'c.display_name')
            ->havingRaw('SUM(l.net_amount) >= ?', [$threshold])
            ->selectRaw('c.id as customer_id, c.display_name as customer_name, SUM(l.net_amount) as amount, MAX(i.local_date) as last_purchase')
            ->orderByDesc('amount')
            ->limit(100)
            ->get();

        return $this->rows($rows, ['customer_name' => 'مشتری', 'amount' => 'خرید بازه', 'last_purchase' => 'آخرین خرید']);
    }

    /** @param array<string, mixed> $range @return array<string, array{amount: float, margin: ?float}> */
    private function productProfit(User $viewer, array $range): array
    {
        return $this->lines($viewer, $range)
            ->where('i.document_type', 'invoice')
            ->groupBy('p.name')
            ->selectRaw('p.name as product_name, SUM(l.net_amount) as amount, SUM(l.net_amount - l.cost_amount) as profit, SUM(CASE WHEN l.cost_amount IS NULL THEN 0 ELSE l.net_amount END) as priced')
            ->get()
            ->mapWithKeys(function (object $row): array {
                $priced = (float) $row->priced;

                return [$row->product_name => [
                    'amount' => (float) $row->amount,
                    'margin' => $priced > 0 ? round(((float) $row->profit) / $priced * 100, 1) : null,
                ]];
            })->all();
    }

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, customers: list<int>} */
    private function customerShift(User $viewer, ReportFilter $current, ReportFilter $previous): array
    {
        $nowIds = $this->buyerIds($viewer, $current);
        $rows = ReportAccess::salesLines($previous, $viewer)
            ->where('i.document_type', 'invoice')
            ->when($nowIds !== [], fn ($query) => $query->whereNotIn('c.id', $nowIds))
            ->groupBy('c.id', 'c.display_name')
            ->selectRaw('c.id as customer_id, c.display_name as customer_name, SUM(l.net_amount) as amount')
            ->orderByDesc('amount')
            ->limit(100)
            ->get();

        return $this->rows($rows, ['customer_name' => 'مشتری', 'amount' => 'خرید ماه قبل']);
    }

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, customers: list<int>} */
    private function groupedDelta(User $viewer, ReportFilter $current, ReportFilter $previous, string $expression, string $label): array
    {
        $side = function (ReportFilter $filter) use ($viewer, $expression): array {
            $query = ReportAccess::salesLines($filter, $viewer)->where('i.document_type', 'invoice');
            if ($expression === 'agent.agent_name') {
                $query->leftJoin('users as u', 'u.id', '=', DB::raw(ReportFilter::AGENT_EXPRESSION));
                $expression = "COALESCE(u.name, 'بدون کارشناس')";
            }

            return $query->groupBy(DB::raw($expression))
                ->selectRaw($expression.' as label, SUM(l.net_amount) as amount')
                ->pluck('amount', 'label')
                ->all();
        };
        $now = $side($current);
        $before = $side($previous);
        $rows = [];
        foreach (array_unique([...array_keys($now), ...array_keys($before)]) as $name) {
            $rows[] = [
                $label => $name ?: 'نامشخص',
                'این ماه' => (float) ($now[$name] ?? 0),
                'ماه قبل' => (float) ($before[$name] ?? 0),
                'تغییر' => (float) ($now[$name] ?? 0) - (float) ($before[$name] ?? 0),
            ];
        }
        usort($rows, static fn (array $a, array $b): int => $a['تغییر'] <=> $b['تغییر']);

        return ['columns' => [$label, 'این ماه', 'ماه قبل', 'تغییر'], 'rows' => array_slice($rows, 0, 15), 'customers' => []];
    }

    /** @return array{amount: float, customers: int, invoices: int, average_invoice: float, weight: float, price_per_kg: ?float} */
    private function totals(User $viewer, ReportFilter $filter): array
    {
        $row = ReportAccess::salesLines($filter, $viewer)
            ->where('i.document_type', 'invoice')
            ->selectRaw('COALESCE(SUM(l.net_amount), 0) as amount, COUNT(DISTINCT c.id) as customers, COUNT(DISTINCT i.id) as invoices, COALESCE(SUM(l.quantity * p.weight_kg), 0) as weight')
            ->first();
        $amount = (float) $row->amount;
        $invoices = (int) $row->invoices;
        $weight = (float) $row->weight;

        return [
            'amount' => $amount,
            'customers' => (int) $row->customers,
            'invoices' => $invoices,
            'average_invoice' => $invoices > 0 ? $amount / $invoices : 0.0,
            'weight' => $weight,
            'price_per_kg' => $weight > 0 ? $amount / $weight : null,
        ];
    }

    /** @return list<int> */
    private function buyerIds(User $viewer, ReportFilter $filter): array
    {
        return ReportAccess::salesLines($filter, $viewer)
            ->where('i.document_type', 'invoice')
            ->distinct()
            ->pluck('c.id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /** @param array<string, mixed> $range */
    private function lines(User $viewer, array $range): \Illuminate\Database\Query\Builder
    {
        return ReportAccess::salesLines(ReportFilter::fromArray($range), $viewer);
    }

    /** @param array<string, string> $labels @return array{columns: list<string>, rows: list<array<string, mixed>>, customers: list<int>} */
    private function rows(\Illuminate\Support\Collection $records, array $labels): array
    {
        $customers = [];
        $rows = [];
        foreach ($records as $record) {
            $record = (array) $record;
            if (isset($record['customer_id'])) {
                $customers[] = (int) $record['customer_id'];
            }
            $row = [];
            foreach ($labels as $key => $label) {
                $row[$label] = $record[$key] ?? null;
            }
            $rows[] = $row;
        }

        return ['columns' => array_values($labels), 'rows' => $rows, 'customers' => $customers];
    }

    /** @param list<array<string, mixed>> $data @return list<int> */
    private function customerIds(array $data): array
    {
        return array_values(array_unique(array_map('intval', array_filter(array_column($data, 'customer_id')))));
    }

    /** @return array<string, mixed> */
    private function factor(string $label, float|int|null $current, float|int|null $previous, string $level, string $reason): array
    {
        $delta = is_numeric($current) && is_numeric($previous) ? (float) $current - (float) $previous : null;

        return compact('label', 'current', 'previous', 'delta', 'level', 'reason');
    }

    /** @param array{columns: list<string>, rows: list<array<string, mixed>>, customers: list<int>} $table @return array<string, mixed> */
    private function table(string $key, string $title, string $note, array $table, string $level): array
    {
        return ['type' => 'table', 'key' => $key, 'title' => $title, 'note' => $note, 'level' => $level] + $table;
    }

    /** @return array<string, mixed> */
    private function message(string $text): array
    {
        return ['type' => 'note', 'title' => 'توضیح', 'note' => $text, 'level' => 'فرضیه'];
    }

    /** @return array{from: string, to: string} */
    private function monthBounds(int $year, int $month): array
    {
        return [
            'from' => $this->day(JalaliCalendar::monthStart($year, $month)),
            'to' => $this->day(JalaliCalendar::monthStart($year, $month + 1)->subSecond()),
        ];
    }

    private function day(CarbonImmutable $moment): string
    {
        return $moment->setTimezone(ActivityTime::TIMEZONE)->format('Y-m-d');
    }

    private function money(float $value): string
    {
        return number_format($value, 0, '.', ',');
    }
}
