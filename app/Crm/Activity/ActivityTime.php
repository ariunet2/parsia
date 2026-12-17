<?php

namespace App\Crm\Activity;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use IntlDateFormatter;

final class ActivityTime
{
    public const TIMEZONE = 'Asia/Tehran';

    private const PATTERN = 'yyyy/MM/dd HH:mm';

    private const DATE_PATTERN = 'yyyy/MM/dd';

    private const TIME_PATTERN = 'HH:mm';

    public static function toAsciiDigits(string $value): string
    {
        return strtr($value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    public static function toPersianDigits(string $value): string
    {
        return strtr($value, [
            '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
        ]);
    }

    public static function parse(string $date, string $time): ?CarbonImmutable
    {
        $input = self::toAsciiDigits(trim($date).' '.trim($time));

        if (! preg_match('/^[1-9][0-9]{3}\/[0-9]{2}\/[0-9]{2} [0-9]{2}:[0-9]{2}$/D', $input)) {
            return null;
        }

        $formatter = self::formatter('en_US', self::PATTERN);
        $timestamp = $formatter->parse($input);

        if ($timestamp === false || $formatter->format($timestamp) !== $input) {
            return null;
        }

        return CarbonImmutable::createFromTimestampUTC($timestamp);
    }

    public static function parseDateTime(string $dateTime): ?CarbonImmutable
    {
        $normalized = str_replace('-', '/', self::toAsciiDigits(trim($dateTime)));
        $parts = preg_split('/\s+/', $normalized);

        if (! is_array($parts) || count($parts) !== 2) {
            return null;
        }

        return self::parse($parts[0], $parts[1]);
    }

    public static function parseDate(string $date): ?CarbonImmutable
    {
        $input = str_replace('-', '/', self::toAsciiDigits(trim($date)));

        if (! preg_match('/^[1-9][0-9]{3}\/[0-9]{2}\/[0-9]{2}$/D', $input)) {
            return null;
        }

        $formatter = self::formatter('en_US', self::DATE_PATTERN);
        $timestamp = $formatter->parse($input);

        if ($timestamp === false || $formatter->format($timestamp) !== $input) {
            return null;
        }

        return CarbonImmutable::createFromTimestamp($timestamp, self::TIMEZONE)->startOfDay();
    }

    public static function parseDateString(string $date): ?string
    {
        $parsed = self::parseDate($date);

        return $parsed?->format('Y-m-d');
    }

    public static function format(DateTimeInterface $value): string
    {
        return self::formatter('fa_IR', self::PATTERN)->format($value->getTimestamp());
    }

    public static function formatDate(DateTimeInterface|string|null $value, bool $persianDigits = true): string
    {
        $resolved = self::resolve($value);
        if ($resolved === null) {
            return '—';
        }

        $formatted = self::formatter('en_US', self::DATE_PATTERN)->format($resolved->getTimestamp());

        return $persianDigits ? self::toPersianDigits($formatted) : $formatted;
    }

    public static function formatDateTime(DateTimeInterface|string|null $value, bool $persianDigits = true): string
    {
        $resolved = self::resolve($value);
        if ($resolved === null) {
            return '—';
        }

        $formatted = self::formatter('en_US', self::PATTERN)->format($resolved->getTimestamp());

        return $persianDigits ? self::toPersianDigits($formatted) : $formatted;
    }

    public static function formatTime(DateTimeInterface|string|null $value, bool $persianDigits = true): string
    {
        $resolved = self::resolve($value);
        if ($resolved === null) {
            return '—';
        }

        $formatted = self::formatter('en_US', self::TIME_PATTERN)->format($resolved->getTimestamp());

        return $persianDigits ? self::toPersianDigits($formatted) : $formatted;
    }

    public static function toJalaliInput(DateTimeInterface|string|null $value, bool $withTime = false): string
    {
        $resolved = self::resolve($value);
        if ($resolved === null) {
            return '';
        }

        $pattern = $withTime ? self::PATTERN : self::DATE_PATTERN;

        return self::formatter('en_US', $pattern)->format($resolved->getTimestamp());
    }

    public static function todayJalali(): string
    {
        return self::toJalaliInput(CarbonImmutable::now(self::TIMEZONE));
    }

    private static function resolve(DateTimeInterface|string|null $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->setTimezone(self::TIMEZONE);
        }

        return CarbonImmutable::parse($value, 'UTC')->setTimezone(self::TIMEZONE);
    }

    private static function formatter(string $locale, string $pattern = self::PATTERN): IntlDateFormatter
    {
        $formatter = new IntlDateFormatter(
            $locale.'@calendar=persian',
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            self::TIMEZONE,
            IntlDateFormatter::TRADITIONAL,
            $pattern,
        );
        $formatter->setLenient(false);

        return $formatter;
    }
}
