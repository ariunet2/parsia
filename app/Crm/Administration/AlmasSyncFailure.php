<?php

namespace App\Crm\Administration;

use RuntimeException;

/** خطای همگام‌سازی Almas با کد و پیام امن برای نمایش در رابط کاربری. */
final class AlmasSyncFailure extends RuntimeException
{
    public function __construct(public readonly string $safeCode, string $safeMessage)
    {
        parent::__construct($safeMessage);
    }
}
