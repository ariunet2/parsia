<?php

namespace App\Crm\Reporting;

/** قرارداد منبع دادهٔ تجاری برای ورود کالا، تأمین‌کننده، فاکتور و ماندهٔ حساب. */
interface CommerceFeed
{
    /**
     * کل مجموعه‌داده را یک‌جا برمی‌گرداند. کلیدهای مجاز:
     * products، suppliers، sales، purchases و balances.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function fetch(): array;
}
