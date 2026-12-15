<?php

namespace App\Crm\Activity;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use IntlDateFormatter;

final class ActivityTime
{
    public const TIMEZONE = 'Asia/Tehran';

    private const PATTERN = 'yyyy/MM/dd HH:mm';

    public static function parse(string $date, string $time): ?CarbonImmutable
    {
        $input = strtr(trim($date).' '.trim($time), [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        if (! preg_match('/^[1-9][0-9]{3}\/[0-9]{2}\/[0-9]{2} [0-9]{2}:[0-9]{2}$/D', $input)) {
            return null;
        }

        $formatter = self::formatter('en_US');
        $timestamp = $formatter->parse($input);

        if ($timestamp === false || $formatter->format($timestamp) !== $input) {
            return null;
        }

        return CarbonImmutable::createFromTimestampUTC($timestamp);
    }

    public static function format(DateTimeInterface $value): string
    {
        return self::formatter('fa_IR')->format($value->getTimestamp());
    }

    private static function formatter(string $locale): IntlDateFormatter
    {
        $formatter = new IntlDateFormatter(
            $locale.'@calendar=persian',
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            self::TIMEZONE,
            IntlDateFormatter::TRADITIONAL,
            self::PATTERN,
        );
        $formatter->setLenient(false);

        return $formatter;
    }
}
