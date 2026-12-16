<?php

namespace App\Crm\Reporting;

use App\Crm\Administration\AlmasGateway;
use Illuminate\Http\Client\Factory as HttpFactory;

/**
 * Feed تجاری سربرگ Almas. هر بخش فقط در صورت تنظیم view مربوطه در `config/almas.php` دریافت می‌شود
 * و ستون‌های پاسخ با نگاشت `almas.commerce.maps` (بخش‌های اصلی و ردیف‌های اسناد) یا تطبیق بدون
 * کوچکی/بزرگی نام فیلدها به قرارداد دادهٔ تجاری می‌رسند. نام viewها و نگاشت دقیق ستون‌ها پیش از
 * اتصال واقعی باید با سند API الماس تأیید و در پیکربندی ثبت شود.
 */
final class AlmasCommerceFeed implements CommerceFeed
{
    private const SECTIONS = ['products', 'suppliers', 'sales', 'purchases', 'balances'];

    private const LINE_SECTIONS = ['sales', 'purchases'];

    private readonly AlmasGateway $gateway;

    public function __construct(private readonly HttpFactory $http, private readonly ?object $settings)
    {
        $this->gateway = new AlmasGateway($http);
    }

    public function fetch(): array
    {
        $sections = [];
        foreach (self::SECTIONS as $section) {
            $sections[$section] = [];
        }

        foreach (self::SECTIONS as $section) {
            $view = config("almas.commerce.views.{$section}");
            if (! is_string($view) || trim($view) === '') {
                continue;
            }
            $rows = $this->gateway->rows($this->settings, 'Api/GateWay/'.trim($view));
            $sections[$section] = array_map(function (array $row) use ($section): array {
                $mapped = $this->mapRow($section, $row);
                if (in_array($section, self::LINE_SECTIONS, true) && isset($mapped['lines']) && is_array($mapped['lines'])) {
                    $mapped['lines'] = array_map(
                        fn ($line): array => is_array($line) ? $this->mapRow('lines', $line) : $line,
                        array_values($mapped['lines']),
                    );
                }

                return $mapped;
            }, $rows);
        }

        return $sections;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function mapRow(string $section, array $row): array
    {
        $map = config("almas.commerce.maps.{$section}");
        $map = is_array($map) ? $map : [];
        $mapped = [];
        $lowered = [];

        foreach ($row as $key => $value) {
            if (! is_string($key)) {
                continue;
            }
            if (isset($map[$key])) {
                $mapped[(string) $map[$key]] = $value;
            } else {
                $lowered[strtolower($key)] = $value;
            }
        }
        foreach ($lowered as $key => $value) {
            if (! array_key_exists($key, $mapped)) {
                $mapped[$key] = $value;
            }
        }

        return $mapped;
    }
}
