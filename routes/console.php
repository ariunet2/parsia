<?php

use App\Crm\Activity\GenerateFollowUpNotifications;
use App\Crm\Administration\AlmasCommerceSync;
use App\Crm\Administration\AlmasInventorySync;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('crm:notify-follow-ups', function (): void {
    $created = app(GenerateFollowUpNotifications::class)->handle();
    $this->info("Generated {$created} follow-up notifications.");
})->purpose('Generate CRM follow-up notifications');

Artisan::command('almas:sync-inventory', function (): int {
    $result = app(AlmasInventorySync::class)->handle();
    if ($result['success']) {
        $this->info($result['message']);
        return self::SUCCESS;
    }

    $this->error($result['message']);
    return self::FAILURE;
})->purpose('Synchronize Almas warehouse 003 inventory');

Artisan::command('almas:sync-commerce', function (): int {
    $result = app(AlmasCommerceSync::class)->handle();
    if ($result['success']) {
        $this->info($result['message']);
        return self::SUCCESS;
    }

    $this->error($result['message']);
    return self::FAILURE;
})->purpose('Synchronize Almas commerce documents and balances');

Schedule::command('crm:notify-follow-ups')->everyMinute();
Schedule::command('almas:sync-inventory')->everyMinute();
Schedule::command('almas:sync-commerce')->everyMinute();
