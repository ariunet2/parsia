<?php

namespace App\Crm\Reporting;

use App\Crm\Activity\ActivityTime;

/** Presentation helpers shared by the BI web views. */
final class BiFormat
{
    private const METRICS = [
        'invoice_amount' => 'مبلغ فاکتورها',
        'return_amount' => 'مبلغ برگشتی‌ها',
        'discount_amount' => 'مبلغ تخفیف‌ها',
        'net_sales' => 'فروش خالص',
        'invoice_count' => 'تعداد فاکتور',
        'quantity' => 'تعداد کالا',
        'weight_kg' => 'وزن (کیلوگرم)',
        'gross_profit' => 'سود ناخالص',
        'margin_percent' => 'حاشیهٔ سود',
        'net_purchase' => 'خرید خالص',
        'avg_unit_price' => 'میانگین قیمت واحد',
    ];

    private const METRIC_UNIT = [
        'invoice_count' => 'عدد',
        'quantity' => 'عدد',
        'weight_kg' => 'کیلوگرم',
        'margin_percent' => '٪',
        'target_attainment_percent' => '٪',
    ];

    public static function metric(string $key): string
    {
        return self::METRICS[$key] ?? $key;
    }

    public static function number(float|int|null $value, int $decimals = 0): string
    {
        if ($value === null) {
            return '—';
        }

        $formatted = number_format((float) $value, $decimals, '.', ',');

        return ActivityTime::toPersianDigits($formatted);
    }

    public static function metricValue(string $key, float|int|null $value): string
    {
        $decimals = in_array($key, ['quantity', 'weight_kg'], true) ? 1 : 0;
        $formatted = self::number($value, $decimals);
        $unit = self::METRIC_UNIT[$key] ?? 'تومان';

        return $formatted.($value !== null ? ' '.$unit : '');
    }

    public static function percent(?float $value): string
    {
        if ($value === null) {
            return '—';
        }

        return ActivityTime::toPersianDigits(number_format($value, 1, '.', ',')).'٪';
    }

    /** Short change badge text like +۱۲٪ یا −۸٪. */
    public static function delta(array $change): string
    {
        $percent = $change['percent'] ?? null;
        $amount = (float) ($change['amount'] ?? 0);

        if ($percent === null) {
            return ($amount >= 0 ? '+' : '−').self::number(abs($amount));
        }

        $sign = $percent >= 0 ? '+' : '−';

        return $sign.self::number(abs((float) $percent), 1).'٪';
    }
}
