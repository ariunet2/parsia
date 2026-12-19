<?php

namespace App\Crm\Ai;

use App\Crm\Activity\ActivityTime;
use App\Crm\Reporting\JalaliCalendar;
use Carbon\CarbonImmutable;

/** سؤال فارسی را به یک قصد محدود و قابل‌اجرا روی دادهٔ داخلی تبدیل می‌کند. SQL آزاد تولید نمی‌شود. */
final class PersianQuestion
{
    public const EXAMPLES = [
        'فروش پسته در آبان امسال را با آبان سال گذشته مقایسه کن.',
        '۲۰ مشتری برتر را بر اساس سود ناخالص نمایش بده، نه مبلغ فروش.',
        'کالاهایی که فروششان افزایش یافته اما حاشیه سودشان کاهش یافته را مشخص کن.',
        'مشتریان خریدار قبل از یلدای سال گذشته که امسال هنوز خرید نکرده‌اند را پیدا کن.',
        'میانگین قیمت فروش هر کیلو بادام در شش ماه گذشته را نمایش بده.',
        'سهم هر کارشناس از فروش و سود ناخالص را محاسبه کن.',
        'مشتریانی که فقط یک گروه کالایی می‌خرند را شناسایی کن.',
        'فروش امسال و سال گذشته و درصد رشد هر ماه را مقایسه کن.',
        'کالاهای دارای بیشترین برگشت از فروش را نمایش بده.',
        'بررسی کن کاهش فروش ماه جاری بیشتر مربوط به کدام مشتریان، کالاها یا مناطق است.',
    ];

    /** @return array<string, mixed> */
    public function plan(string $question, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $text = $this->normalize($question);
        [$year] = JalaliCalendar::parts($now);
        $base = [
            'question' => trim($question),
            'understood' => false,
            'kind' => 'unknown',
            'title' => 'سؤال',
            'note' => 'این سؤال را به یک گزارش مطمئن تبدیل نکردم. یکی از نمونه‌ها را انتخاب کنید یا ساده‌تر بپرسید.',
            'source' => null,
            'config' => null,
            'limit' => 50,
            'product' => $this->product($text),
        ];
        if ($text === '') {
            return $base;
        }

        $limit = $this->limit($text);
        $month = $this->month($text);
        $productFilter = $base['product'] === null ? [] : [[
            'field' => 'product_name', 'operator' => 'contains', 'value' => $base['product'],
        ]];

        if ($this->has($text, ['چرا فروش', 'افت فروش', 'کاهش فروش', 'منشا افت'])) {
            return $base + [
                'understood' => true,
                'kind' => 'drop',
                'title' => 'بررسی افت فروش',
                'note' => 'فروش ماه جاری تا امروز با همین تعداد روز از ماه قبل مقایسه می‌شود. عددها قطعی‌اند؛ دلیل انسانی حدس است.',
            ];
        }

        if ($this->has($text, ['برگشت از فروش', 'بیشترین برگشت'])) {
            return $this->report($base, 'کالاهای دارای بیشترین برگشت از فروش', 'sales', [
                'columns' => [
                    ['field' => 'product_name', 'aggregation' => 'none'],
                    ['field' => 'quantity', 'aggregation' => 'sum', 'label' => 'مقدار برگشت'],
                    ['field' => 'total_amount', 'aggregation' => 'sum', 'label' => 'مبلغ برگشت'],
                ],
                'grouping' => [['field' => 'product_name']],
                'sorting' => [['field' => 'total_amount', 'direction' => 'asc']],
                'filters' => ['operator' => 'and', 'children' => [
                    ['field' => 'document_type', 'operator' => 'equals', 'value' => 'return'],
                    ...$productFilter,
                ]],
                'date_range' => $this->has($text, ['امسال', 'سال جاری']) ? $this->yearRange($year) : [],
                'chart' => ['type' => 'bar', 'x_axis' => 'product_name', 'y_axis' => 'total_amount'],
            ], 30, 'مبلغ منفی یعنی برگشت ثبت‌شده در اسناد فروش، نه تفسیر علت برگشت.');
        }

        if ($this->has($text, ['یک گروه', 'تک گروه', 'فقط یک گروه'])) {
            return $base + [
                'understood' => true,
                'kind' => 'single_group',
                'title' => 'مشتریان تک‌گروه',
                'note' => 'مشتریانی که در بازهٔ انتخاب‌شده فقط از یک گروه کالا خریده‌اند.',
                'date_range' => $this->has($text, ['امسال', 'سال جاری']) ? $this->yearRange($year) : [],
            ];
        }

        if ($this->has($text, ['حاشیه سود']) && $this->has($text, ['کاهش', 'افت']) && $this->has($text, ['افزایش', 'رشد'])) {
            return $base + [
                'understood' => true,
                'kind' => 'margin_shift',
                'title' => 'رشد فروش همراه با افت حاشیه',
                'note' => 'کالاهایی که مبلغ فروش‌شان نسبت به دورهٔ قبل بیشتر شده و حاشیهٔ سود ثبت‌شده کمتر شده است.',
                'date_range' => $this->yearRange($year),
                'comparison' => $this->yearRange($year - 1),
            ];
        }

        if ($this->has($text, ['یلدا', 'خرید نکرده', 'خریداری نکرده'])) {
            return $base + [
                'understood' => true,
                'kind' => 'yalda',
                'title' => 'خریداران یلدای پارسال بدون خرید امسال',
                'note' => 'در آذر سال گذشته خرید داشته‌اند و از ابتدای امسال تا امروز خریدی ثبت نشده است.',
                'year' => $year,
            ];
        }

        if ($this->has($text, ['هر کیلو', 'قیمت فروش']) && $base['product'] !== null) {
            $span = $this->has($text, ['شش ماه', '۶ ماه', '6 ماه']) ? 6 : ($this->has($text, ['سه ماه', '۳ ماه', '3 ماه']) ? 3 : 6);

            return $base + [
                'understood' => true,
                'kind' => 'unit_price',
                'title' => 'میانگین قیمت هر کیلو '.$base['product'],
                'note' => 'میانگین از تقسیم مبلغ خالص بر وزن ثبت‌شده محاسبه می‌شود، نه میانگین سادهٔ قیمت واحد.',
                'months' => $span,
            ];
        }

        if ($this->has($text, ['سهم هر کارشناس', 'سهم کارشناس'])) {
            return $base + [
                'understood' => true,
                'kind' => 'agents',
                'title' => 'سهم کارشناسان از فروش و سود',
                'note' => 'کارشناس فاکتور، و اگر خالی باشد کارشناس مشتری، ملاک سهم است.',
                'date_range' => $this->yearRange($year),
            ];
        }

        if ($this->has($text, ['هر ماه', 'رشد هر ماه', 'درصد رشد'])) {
            return $base + [
                'understood' => true,
                'kind' => 'monthly',
                'title' => 'رشد ماهانهٔ فروش',
                'note' => 'هر ماه امسال با همان ماه پارسال مقایسه می‌شود.',
                'year' => $year,
            ];
        }

        if ($this->has($text, ['سود ناخالص']) && $this->has($text, ['مشتری'])) {
            return $this->report($base, 'مشتریان برتر بر اساس سود ناخالص', 'profitability', [
                'columns' => [
                    ['field' => 'customer_id', 'aggregation' => 'none'],
                    ['field' => 'customer_name', 'aggregation' => 'none'],
                    ['field' => 'gross_profit', 'aggregation' => 'sum', 'label' => 'سود ناخالص'],
                    ['field' => 'total_amount', 'aggregation' => 'sum', 'label' => 'فروش خالص'],
                ],
                'grouping' => [['field' => 'customer_id'], ['field' => 'customer_name']],
                'sorting' => [['field' => 'gross_profit', 'direction' => 'desc']],
                'filters' => ['operator' => 'and', 'children' => $productFilter],
                'date_range' => $this->yearRange($year),
                'chart' => ['type' => 'bar', 'x_axis' => 'customer_name', 'y_axis' => 'gross_profit'],
            ], $limit, 'رتبه بر اساس سود ناخالص است، نه مبلغ فروش. مشتریانی که بهای تمام‌شده ندارند در این جمع نمی‌آیند.');
        }

        if ($month !== null && $this->has($text, ['مقایسه', 'پارسال', 'سال گذشته'])) {
            $range = $this->monthRange($year, $month);
            $label = JalaliCalendar::MONTHS[$month - 1];

            return $this->report($base, 'مقایسهٔ فروش '.$label, 'sales', [
                'columns' => [
                    ['field' => 'product_name', 'aggregation' => 'none'],
                    ['field' => 'total_amount', 'aggregation' => 'sum', 'label' => 'مبلغ'],
                    ['field' => 'weight_kg', 'aggregation' => 'sum', 'label' => 'وزن'],
                ],
                'grouping' => [['field' => 'product_name']],
                'sorting' => [['field' => 'total_amount', 'direction' => 'desc']],
                'filters' => ['operator' => 'and', 'children' => $productFilter],
                'date_range' => $range,
                'comparison' => ['mode' => 'custom'] + $this->monthRange($year - 1, $month),
                'chart' => ['type' => 'bar', 'x_axis' => 'product_name', 'y_axis' => 'total_amount'],
            ], 30, $label.' امسال با '.$label.' پارسال مقایسه می‌شود.');
        }

        if ($this->has($text, ['مشتری']) && $this->has($text, ['میلیون', 'خرید نداشته', 'خرید نکرده'])) {
            return $base + [
                'understood' => true,
                'kind' => 'quiet_buyers',
                'title' => 'مشتریان بدون خرید اخیر',
                'note' => 'در سه ماه قبل از ۳۰ روز اخیر بیش از ۱۰۰ میلیون تومان خرید داشته‌اند و در ۳۰ روز اخیر خریدی ندارند.',
                'threshold' => $this->money($text) ?? 100_000_000,
            ];
        }

        return $base;
    }

    /** @param array<string, mixed> $base @param array<string, mixed> $config @return array<string, mixed> */
    private function report(array $base, string $title, string $source, array $config, int $limit, string $note): array
    {
        return $base + [
            'understood' => true,
            'kind' => 'report',
            'title' => $title,
            'source' => $source,
            'config' => $config,
            'limit' => $limit,
            'note' => $note,
        ];
    }

    private function normalize(string $value): string
    {
        $value = ActivityTime::toAsciiDigits(mb_strtolower($value));
        $value = strtr($value, ['ي' => 'ی', 'ك' => 'ک', 'ة' => 'ه', '‌' => ' ', 'ٔ' => '']);

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /** @param list<string> $needles */
    private function has(string $text, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($text, $this->normalize($needle))) {
                return true;
            }
        }

        return false;
    }

    private function product(string $text): ?string
    {
        foreach (['بادام هندی', 'بادام', 'پسته', 'گردو', 'فندق', 'کشمش', 'انجیر', 'خرما'] as $name) {
            if (str_contains($text, $name)) {
                return $name;
            }
        }

        return null;
    }

    private function month(string $text): ?int
    {
        foreach (JalaliCalendar::MONTHS as $index => $name) {
            if (str_contains($text, $name)) {
                return $index + 1;
            }
        }

        return null;
    }

    private function limit(string $text): int
    {
        if (preg_match('/(?:^|\s)(\d{1,3})\s*مشتری/u', $text, $match) === 1) {
            return max(1, min(100, (int) $match[1]));
        }

        return 20;
    }

    private function money(string $text): ?int
    {
        if (preg_match('/(\d+)\s*میلیون/u', $text, $match) !== 1) {
            return null;
        }

        return (int) $match[1] * 1_000_000;
    }

    /** @return array{from: string, to: string} */
    private function yearRange(int $year): array
    {
        return [
            'from' => $this->localDate(JalaliCalendar::yearStart($year)),
            'to' => $this->localDate(JalaliCalendar::yearStart($year + 1)->subSecond()),
        ];
    }

    /** @return array{from: string, to: string} */
    private function monthRange(int $year, int $month): array
    {
        return [
            'from' => $this->localDate(JalaliCalendar::monthStart($year, $month)),
            'to' => $this->localDate(JalaliCalendar::monthStart($year, $month + 1)->subSecond()),
        ];
    }

    private function localDate(CarbonImmutable $moment): string
    {
        return $moment->setTimezone(ActivityTime::TIMEZONE)->format('Y-m-d');
    }
}
