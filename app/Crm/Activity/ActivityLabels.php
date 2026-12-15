<?php

namespace App\Crm\Activity;

final class ActivityLabels
{
    public const TYPES = [
        'phone' => 'تماس تلفنی',
        'sms' => 'پیامک',
        'whatsapp' => 'واتساپ',
        'in_person' => 'جلسه حضوری',
    ];

    public const OUTCOMES = [
        'successful' => 'موفق',
        'no_answer' => 'بدون پاسخ',
        'needs_follow_up' => 'نیازمند پیگیری',
        'other' => 'سایر نتایج',
    ];

    public const PRIORITIES = [
        'normal' => 'عادی',
        'important' => 'مهم',
        'urgent' => 'فوری',
    ];

    public const FOLLOW_UP_KINDS = [
        'phone' => 'تماس تلفنی',
        'action' => 'اقدام',
    ];

    public const STATUSES = [
        'completed' => 'انجام‌شده',
        'overdue' => 'معوق',
        'open' => 'انجام‌نشده',
    ];
}
