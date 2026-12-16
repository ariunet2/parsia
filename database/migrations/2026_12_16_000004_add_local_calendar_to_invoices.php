<?php

use App\Crm\Reporting\JalaliCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['sales_invoices', 'purchase_invoices'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->date('local_date')->nullable();
                $table->unsignedSmallInteger('jalali_year')->nullable();
                $table->unsignedTinyInteger('jalali_month')->nullable();
                $table->index('local_date');
                $table->index(['jalali_year', 'jalali_month']);
            });

            DB::table($name)->whereNull('local_date')->chunkById(500, function ($rows) use ($name): void {
                foreach ($rows as $row) {
                    $moment = CarbonImmutable::parse($row->invoiced_at, 'UTC');
                    [$year, $month] = JalaliCalendar::parts($moment);
                    DB::table($name)->where('id', $row->id)->update([
                        'local_date' => $moment->setTimezone('Asia/Tehran')->format('Y-m-d'),
                        'jalali_year' => $year,
                        'jalali_month' => $month,
                    ]);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['jalali_year', 'jalali_month']);
                $table->dropIndex(['local_date']);
                $table->dropColumn(['local_date', 'jalali_year', 'jalali_month']);
            });
        }
    }
};
