<?php

namespace App\Support;

final class UserPhone
{
    public const PATTERN = '/\A09[0-9]{9}\z/';

    public static function normalize(string $value): string
    {
        $value = strtr($value, array_combine(
            preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY),
            str_split('01234567890123456789'),
        ));
        $value = preg_replace('/[\s()\-]+/u', '', $value) ?? $value;

        return preg_replace('/\A(?:\+98|0098|98)(?=9)/', '0', $value) ?? $value;
    }
}
