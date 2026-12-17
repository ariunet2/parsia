<?php

namespace App\Crm\Alerts;

use App\Crm\Reporting\JalaliCalendar;
use App\Crm\Reporting\ReportFilter;
use App\Crm\Reporting\SeasonalAnalysis;
use App\Models\SalesAlert;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * موتور هشدار فروش: تأخیر در چرخهٔ معمول خرید، افت خرید نسبت به دورهٔ مشابه،
 * پیشنهاد محصول مکمل و فرصت مناسبتی. هر اجرا هشدارهای باز همان قاعده و مشتری
 * را در همان ردیف به‌روز می‌کند؛ هشدارهای تاریخ‌گذشته تا کنار گذاشتن یا تبدیل
 * توسط کاربر باقی می‌مانند. مسئول هر هشدار کارشناس واگذارشدهٔ مشتری است.
 */
final class SalesAlertEngine
{
    /** سقف هشدار هر قاعده در هر اجرا برای مهار حجم. */
    private const PER_RULE_LIMIT = 50;

    /** @return array{created: int, updated: int} */
    public function handle(): array
    {
        $rules = (new AlertRules)->rules();
        $candidates = array_merge(
            $rules['purchase_delay']['enabled'] ? $this->purchaseDelays($rules['purchase_delay']) : [],
            $rules['sales_drop']['enabled'] ? $this->salesDrops($rules['sales_drop']) : [],
            $rules['complementary_product']['enabled'] ? $this->complementaryProducts($rules['complementary_product']) : [],
            $rules['seasonal_opportunity']['enabled'] ? $this->seasonalOpportunities($rules['seasonal_opportunity']) : [],
        );

        $created = 0;
        $updated = 0;
        $now = now();
        foreach ($candidates as $candidate) {
            $existing = SalesAlert::query()
                ->where('customer_id', $candidate['customer_id'])
                ->where('rule_key', $candidate['rule_key'])
                ->where('status', 'open')
                ->first();

            if ($existing !== null) {
                $existing->forceFill([
                    'severity' => $candidate['severity'],
                    'title' => $candidate['title'],
                    'reason' => $candidate['reason'],
                    'supporting_data' => $candidate['supporting_data'],
                    'assigned_user_id' => $candidate['assigned_user_id'],
                    'generated_at' => $now,
                ])->save();
                $updated++;
            } else {
                SalesAlert::query()->create($candidate + ['status' => 'open', 'generated_at' => $now]);
                $created++;
            }
        }

        return ['created' => $created, 'updated' => $updated];
    }

    /**
     * تأخیر در چرخهٔ معمول خرید: میانگین فاصلهٔ فاکتورها در پنجره با حداقل
     * تعداد فاکتور، ضرب در ضریب؛ روزهای گذشت از آخرین خرید.
     *
     * @param  array<string, int|float|bool>  $rule
     * @return list<array<string, mixed>>
     */
    private function purchaseDelays(array $rule): array
    {
        $windowAt = $this->windowAt((int) $rule['window_days']);
        $rows = DB::table('sales_invoices as i')
            ->join('customers as c', 'c.id', '=', 'i.customer_id')
            ->where('i.status', 'final')
            ->where('i.invoiced_at', '>=', $windowAt)
            ->selectRaw('c.id AS customer_id, MAX(c.display_name) AS display_name, MAX(c.assigned_user_id) AS assigned_user_id,
                COUNT(DISTINCT i.id) AS invoice_count, MAX(i.invoiced_at) AS last_at')
            ->groupByRaw('c.id')
            ->get();

        $dates = DB::table('sales_invoices as i')
            ->where('i.status', 'final')
            ->where('i.invoiced_at', '>=', $windowAt)
            ->selectRaw('i.customer_id, i.invoiced_at')
            ->orderBy('i.customer_id')->orderBy('i.invoiced_at')
            ->get()
            ->groupBy('customer_id');

        $candidates = [];
        foreach ($rows as $row) {
            if ((int) $row->invoice_count < (int) $rule['min_invoices']) {
                continue;
            }
            $days = [];
            $previous = null;
            foreach ($dates->get($row->customer_id) ?? [] as $invoice) {
                if ($previous !== null) {
                    $days[] = abs(Carbon::parse($previous)->diffInDays(Carbon::parse($invoice->invoiced_at)));
                }
                $previous = $invoice->invoiced_at;
            }
            if ($days === []) {
                continue;
            }
            $cycle = array_sum($days) / count($days);
            $sinceLast = abs(Carbon::parse($row->last_at)->diffInDays(Carbon::now('UTC')));
            if ($sinceLast <= $cycle * (float) $rule['cycle_multiplier']) {
                continue;
            }

            $candidates[] = [
                'customer_id' => (int) $row->customer_id,
                'rule_key' => 'purchase_delay',
                'severity' => $sinceLast > $cycle * (float) $rule['cycle_multiplier'] * 2 ? 'critical' : 'important',
                'title' => 'تأخیر در چرخهٔ خرید '.$row->display_name,
                'reason' => sprintf(
                    'میانگین فاصلهٔ خرید این مشتری %s روز و %s روز از آخرین فاکتور می‌گذرد.',
                    round($cycle, 1), round($sinceLast, 1),
                ),
                'supporting_data' => [
                    'cycle_days' => round($cycle, 1),
                    'last_purchase_at' => (string) $row->last_at,
                    'days_since_last_purchase' => round($sinceLast, 1),
                    'invoice_count' => (int) $row->invoice_count,
                ],
                'assigned_user_id' => $row->assigned_user_id,
            ];
        }

        return array_slice($candidates, 0, self::PER_RULE_LIMIT);
    }

    /**
     * افت خرید: مقایسهٔ دورهٔ اخیر با دورهٔ هم‌طول قبل با حداقل فروش و درصد افت.
     *
     * @param  array<string, int|float|bool>  $rule
     * @return list<array<string, mixed>>
     */
    private function salesDrops(array $rule): array
    {
        $days = max(7, (int) $rule['period_days']);
        $now = CarbonImmutable::now('UTC')->startOfDay();
        $currentFrom = $now->subDays($days);
        $previousFrom = $now->subDays($days * 2);

        $sales = fn (string $from, string $to) => DB::table('sales_invoice_lines as l')
            ->join('sales_invoices as i', 'i.id', '=', 'l.sales_invoice_id')
            ->join('customers as c', 'c.id', '=', 'i.customer_id')
            ->where('i.status', 'final')
            ->where('i.invoiced_at', '>=', $from)->where('i.invoiced_at', '<', $to)
            ->selectRaw('c.id AS customer_id, MAX(c.display_name) AS display_name, MAX(c.assigned_user_id) AS assigned_user_id,
                COALESCE(SUM(l.net_amount), 0) AS net_sales')
            ->groupByRaw('c.id')
            ->get()
            ->keyBy('customer_id');

        $previous = $sales($previousFrom->format('Y-m-d H:i:s'), $currentFrom->format('Y-m-d H:i:s'));
        $current = $sales($currentFrom->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s'));

        $candidates = [];
        foreach ($previous as $customerId => $before) {
            if ((float) $before->net_sales < (float) $rule['min_sales']) {
                continue;
            }
            $nowSales = (float) ($current->get($customerId)?->net_sales ?? 0);
            $beforeSales = (float) $before->net_sales;
            $drop = (float) round(($beforeSales - $nowSales) / $beforeSales * 100, 1);
            if ($drop < (float) $rule['percent']) {
                continue;
            }

            $candidates[] = [
                'customer_id' => (int) $customerId,
                'rule_key' => 'sales_drop',
                'severity' => $drop >= 2 * (float) $rule['percent'] ? 'critical' : 'important',
                'title' => 'افت خرید '.$before->display_name,
                'reason' => sprintf('خرید %s٪ نسبت به دورهٔ مشابه کاهش یافته است.', $drop),
                'supporting_data' => [
                    'current_net_sales' => round($nowSales, 2),
                    'previous_net_sales' => round($beforeSales, 2),
                    'drop_percent' => $drop,
                    'period_days' => $days,
                ],
                'assigned_user_id' => $before->assigned_user_id,
            ];
        }

        return array_slice($candidates, 0, self::PER_RULE_LIMIT);
    }

    /**
     * پیشنهاد محصول مکمل: زوج کالاهای هم‌خریدار با حداقل مشتری مشترک و اطمینان،
     * برای مشتریانی که اخیر کالای نخست را خریده‌اند و کالای مکمل را در پنجره نخریده‌اند.
     *
     * @param  array<string, int|float|bool>  $rule
     * @return list<array<string, mixed>>
     */
    private function complementaryProducts(array $rule): array
    {
        $windowAt = $this->windowAt((int) $rule['window_days']);
        $recentFrom = CarbonImmutable::now('UTC')->startOfDay()->subDays((int) $rule['recent_days'])->format('Y-m-d H:i:s');

        $pairs = DB::table(DB::raw($this->basketSql($windowAt).' AS basket_a'))
            ->join(DB::raw($this->basketSql($windowAt).' AS basket_b'), 'basket_b.customer_id', '=', 'basket_a.customer_id')
            ->whereColumn('basket_a.product_id', '<', 'basket_b.product_id')
            ->selectRaw('basket_a.product_id AS product_a, basket_b.product_id AS product_b, COUNT(DISTINCT basket_a.customer_id) AS joint_customers')
            ->groupByRaw('basket_a.product_id, basket_b.product_id')
            ->get()
            ->filter(fn (object $pair): bool => (int) $pair->joint_customers >= (int) $rule['min_joint_customers']);

        if ($pairs->isEmpty()) {
            return [];
        }

        $windowBuyers = DB::table('sales_invoice_lines as l')
            ->join('sales_invoices as i', 'i.id', '=', 'l.sales_invoice_id')
            ->where('i.status', 'final')
            ->where('i.invoiced_at', '>=', $windowAt)
            ->selectRaw('DISTINCT i.customer_id, l.product_id')
            ->get()
            ->groupBy('product_id');

        $recentBuyers = DB::table('sales_invoice_lines as l')
            ->join('sales_invoices as i', 'i.id', '=', 'l.sales_invoice_id')
            ->where('i.status', 'final')
            ->where('i.invoiced_at', '>=', $recentFrom)
            ->selectRaw('DISTINCT i.customer_id, l.product_id')
            ->get()
            ->groupBy('product_id');

        $productIds = $pairs->flatMap(fn (object $pair): array => [(int) $pair->product_a, (int) $pair->product_b])->unique();
        $products = DB::table('products')->whereIn('id', $productIds)->pluck('name', 'id');
        $customerIds = $recentBuyers->flatten()->pluck('customer_id')->unique();
        $customers = DB::table('customers')->whereIn('id', $customerIds)->get()->keyBy('id');

        $candidates = [];
        foreach ($pairs as $pair) {
            $aBuyers = collect($windowBuyers->get($pair->product_a) ?? [])->pluck('customer_id');
            $bBuyers = collect($windowBuyers->get($pair->product_b) ?? [])->pluck('customer_id');
            $directions = [
                ['main' => (int) $pair->product_a, 'complement' => (int) $pair->product_b, 'confidence' => $aBuyers->count() > 0 ? (int) $pair->joint_customers / $aBuyers->count() : 0.0, 'complementBuyers' => $bBuyers],
                ['main' => (int) $pair->product_b, 'complement' => (int) $pair->product_a, 'confidence' => $bBuyers->count() > 0 ? (int) $pair->joint_customers / $bBuyers->count() : 0.0, 'complementBuyers' => $aBuyers],
            ];

            foreach ($directions as $direction) {
                if ($direction['confidence'] < (float) $rule['min_confidence']) {
                    continue;
                }
                foreach ($recentBuyers->get($direction['main']) ?? [] as $recent) {
                    $customerId = (int) $recent->customer_id;
                    if ($direction['complementBuyers']->contains($customerId)) {
                        continue;
                    }
                    $customer = $customers->get($customerId);
                    if ($customer === null) {
                        continue;
                    }

                    $candidates[] = [
                        'customer_id' => $customerId,
                        'rule_key' => 'complementary_product',
                        'severity' => 'info',
                        'title' => 'پیشنهاد محصول مکمل برای '.$customer->display_name,
                        'reason' => sprintf(
                            'خریداران «%s» اغلب «%s» را هم می‌خرند (اطمینان %s٪) و این مشتری آن را نخریده است.',
                            $products[$direction['main']] ?? $direction['main'], $products[$direction['complement']] ?? $direction['complement'], round($direction['confidence'] * 100),
                        ),
                        'supporting_data' => [
                            'main_product_id' => $direction['main'],
                            'main_product_name' => $products[$direction['main']] ?? null,
                            'complementary_product_id' => $direction['complement'],
                            'complementary_product_name' => $products[$direction['complement']] ?? null,
                            'confidence' => round($direction['confidence'], 2),
                            'joint_customers' => (int) $pair->joint_customers,
                        ],
                        'assigned_user_id' => $customer->assigned_user_id,
                    ];
                }
            }
        }

        return array_slice($candidates, 0, self::PER_RULE_LIMIT);
    }

    /**
     * فرصت مناسبتی: مشتری فصلی هر پنجرهٔ مناسبتی با سهم کافی که به فصل نزدیک است.
     *
     * @param  array<string, int|float|bool>  $rule
     * @return list<array<string, mixed>>
     */
    private function seasonalOpportunities(array $rule): array
    {
        $now = CarbonImmutable::now('UTC');
        $filter = ReportFilter::fromArray([], $now);
        $seasonal = (new SeasonalAnalysis(null))->rows($filter, 500);

        $candidates = [];
        foreach ($seasonal as $row) {
            foreach ($row['occasions'] as $occasion) {
                if ((float) $occasion['share'] < (float) $rule['min_share']) {
                    continue;
                }
                $startsIn = $this->daysUntilOccasion($occasion['months'], $now);
                if ($startsIn === null || $startsIn < 0 || $startsIn > (int) $rule['days_before']) {
                    continue;
                }

                $customer = DB::table('customers')->where('id', $row['key'])->first();
                $candidates[] = [
                    'customer_id' => (int) $row['key'],
                    'rule_key' => 'seasonal_opportunity',
                    'severity' => 'important',
                    'title' => 'فرصت مناسبتی '.$occasion['name'].' برای '.$row['label'],
                    'reason' => sprintf(
                        'سهم %s٪ خرید این مشتری در پنجرهٔ %s است و %s روز تا فصل باقی مانده است.',
                        round($occasion['share'] * 100), $occasion['name'], $startsIn,
                    ),
                    'supporting_data' => [
                        'occasion_key' => $occasion['key'],
                        'occasion_name' => $occasion['name'],
                        'occasion_share' => $occasion['share'],
                        'days_until_occasion' => $startsIn,
                        'peak_month' => $row['peak_month'],
                        'peak_month_label' => $row['peak_month_label'],
                    ],
                    'assigned_user_id' => $customer?->assigned_user_id,
                ];
            }
        }

        return array_slice($candidates, 0, self::PER_RULE_LIMIT);
    }

    /** روزهای باقی‌مانده تا نزدیک‌ترین ماه پنجرهٔ مناسبتی؛ منفی یعنی داخل فصل. */
    private function daysUntilOccasion(array $months, CarbonImmutable $now): ?int
    {
        $days = [];
        foreach ($months as $month) {
            $year = JalaliCalendar::parts($now)[0];
            foreach ([$year, $year + 1] as $candidateYear) {
                $start = JalaliCalendar::monthStart($candidateYear, (int) $month);
                if ($start >= $now->subMonths(2) && $start <= $now->addMonths(13)) {
                    $days[] = (int) ceil($now->diffInSeconds($start) / 86400);
                }
            }
        }

        return $days === [] ? null : min($days);
    }

    private function windowAt(int $days): string
    {
        return CarbonImmutable::now('UTC')->subDays(max(30, $days))->format('Y-m-d H:i:s');
    }

    /** زیرکوئری جفت‌های مشتری-کالا در پنجرهٔ خرید. */
    private function basketSql(string $windowAt): string
    {
        return "(SELECT DISTINCT i.customer_id, l.product_id FROM sales_invoice_lines l JOIN sales_invoices i ON i.id = l.sales_invoice_id WHERE i.status = 'final' AND i.invoiced_at >= '{$windowAt}')";
    }
}
