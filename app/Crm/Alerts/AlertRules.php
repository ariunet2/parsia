<?php

namespace App\Crm\Alerts;

use Illuminate\Support\Facades\DB;

/**
 * قواعد و آستانه‌های موتور هشدار فروش. مقادیر پیش‌فرض در کد تعریف شده‌اند و
 * می‌توان همهٔ آن‌ها را در ستون alert_rules جدول crm_bi_settings (سطر ۱) بازنویسی کرد.
 * کلیدهای ناشناخته و مقادیر نامعتبر نادیده گرفته می‌شوند.
 */
final class AlertRules
{
    /** @var array<string, array<string, int|float|bool>> */
    public const DEFAULTS = [
        'purchase_delay' => ['enabled' => true, 'window_days' => 365, 'min_invoices' => 3, 'cycle_multiplier' => 1.5],
        'sales_drop' => ['enabled' => true, 'period_days' => 30, 'min_sales' => 1000000, 'percent' => 30],
        'complementary_product' => ['enabled' => true, 'window_days' => 365, 'recent_days' => 30, 'min_joint_customers' => 3, 'min_confidence' => 0.3],
        'seasonal_opportunity' => ['enabled' => true, 'min_share' => 0.5, 'days_before' => 45],
    ];

    /** قواعد مؤثر پس از اعمال بازنویسی‌های ذخیره‌شده. @return array<string, array<string, int|float|bool>> */
    public function rules(): array
    {
        $stored = DB::table('crm_bi_settings')->where('id', 1)->value('alert_rules');
        $stored = is_string($stored) ? json_decode($stored, true) : $stored;
        $stored = is_array($stored) ? $stored : [];

        $rules = [];
        foreach (self::DEFAULTS as $ruleKey => $defaults) {
            $overrides = $stored[$ruleKey] ?? [];
            $rules[$ruleKey] = $this->merge($defaults, is_array($overrides) ? $overrides : []);
        }

        return $rules;
    }

    /** @param array<string, mixed> $overrides */
    private function merge(array $defaults, array $overrides): array
    {
        $merged = $defaults;
        foreach ($defaults as $key => $default) {
            $value = $overrides[$key] ?? null;
            if (is_bool($default) && is_bool($value)) {
                $merged[$key] = $value;
            } elseif (is_int($default) && is_int($value) && $value >= 0) {
                $merged[$key] = $value;
            } elseif (is_float($default) && (is_int($value) || is_float($value)) && $value >= 0 && $value <= 1) {
                $merged[$key] = (float) $value;
            }
        }

        return $merged;
    }
}
