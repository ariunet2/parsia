<?php

namespace App\Crm\Reporting;

use RuntimeException;

/** خواندن مجموعه‌دادهٔ تجاری از یک فایل JSON با ساختار مشخص در سند قرارداد داده. */
final class JsonCommerceFeed implements CommerceFeed
{
    private const SECTIONS = ['products', 'suppliers', 'sales', 'purchases', 'balances'];

    public function __construct(private readonly string $path) {}

    public function fetch(): array
    {
        if (! is_file($this->path) || ! is_readable($this->path)) {
            throw new RuntimeException('فایل دادهٔ تجاری قابل خواندن نیست.');
        }
        $decoded = json_decode((string) file_get_contents($this->path), true, 256);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('فایل دادهٔ تجاری قالب JSON معتبر ندارد.');
        }
        if (! is_array($decoded) || array_diff(array_keys($decoded), self::SECTIONS) !== []) {
            throw new RuntimeException('ساختار فایل دادهٔ تجاری با قرارداد مطابقت ندارد.');
        }

        $rows = [];
        foreach (self::SECTIONS as $section) {
            $value = $decoded[$section] ?? [];
            if (! is_array($value) || ! array_is_list($value)) {
                throw new RuntimeException('بخش‌های فایل دادهٔ تجاری باید فهرست باشند.');
            }
            $rows[$section] = $value;
        }

        return $rows;
    }
}
