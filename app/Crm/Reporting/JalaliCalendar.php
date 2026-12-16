<?php

namespace App\Crm\Reporting;

use App\Crm\Activity\ActivityTime;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use IntlCalendar;

/** تبدیل‌های تقویم شمسی به وقت تهران؛ همهٔ خروجی‌های لحظه‌ای UTC هستند. */
final class JalaliCalendar
{
    public const MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];

    /** @return array{0: int, 1: int, 2: int} سال، ماه و روز شمسی */
    public static function parts(DateTimeInterface $at): array
    {
        $calendar = self::calendar();
        $calendar->setTime($at->getTimestamp() * 1000);

        return [
            $calendar->get(IntlCalendar::FIELD_YEAR),
            $calendar->get(IntlCalendar::FIELD_MONTH) + 1,
            $calendar->get(IntlCalendar::FIELD_DAY_OF_MONTH),
        ];
    }

    /** آغاز ماه (نیمه‌شب تهران). ماه بیش از ۱۲ یا کمتر از ۱ به سال‌های بعد و قبل می‌رود. */
    public static function monthStart(int $year, int $month): CarbonImmutable
    {
        $year += (int) floor(($month - 1) / 12);
        $month = ((($month - 1) % 12) + 12) % 12 + 1;

        $calendar = self::calendar();
        $calendar->clear();
        $calendar->set($year, $month - 1, 1);

        return CarbonImmutable::createFromTimestampUTC((int) round($calendar->getTime() / 1000));
    }

    public static function yearStart(int $year): CarbonImmutable
    {
        return self::monthStart($year, 1);
    }

    private static function calendar(): IntlCalendar
    {
        return IntlCalendar::createInstance(ActivityTime::TIMEZONE, 'en_US@calendar=persian');
    }
}
