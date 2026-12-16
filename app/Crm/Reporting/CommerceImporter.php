<?php

namespace App\Crm\Reporting;

use App\Crm\Activity\ActivityTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * قرارداد ورود داده‌ی فروش و خرید برای گزارش‌های BI.
 * همگام‌سازی حسابداری فقط از همین کلاس برای نوشتن فاکتور استفاده می‌کند.
 */
final class CommerceImporter
{
    private const TYPES = ['invoice', 'return'];

    private const STATUSES = ['final', 'cancelled'];

    /** @param array<string, mixed> $document */
    public function importSales(int $sourceId, array $document): int
    {
        return $this->import(true, $sourceId, $document);
    }

    /** @param array<string, mixed> $document */
    public function importPurchase(int $sourceId, array $document): int
    {
        return $this->import(false, $sourceId, $document);
    }

    /**
     * ماندهٔ حساب مشتری را برای یک منبع حسابداری ذخیره می‌کند. مقدار مثبت بدهکاری مشتری است.
     * هر بار دریافت تازه، مقدار و زمان مشاهدهٔ قبلی همان جفت منبع و مشتری را جایگزین می‌کند.
     *
     * @param string|CarbonImmutable $observedAt
     */
    public function importCustomerBalance(int $sourceId, int $customerId, float|int|string $amount, $observedAt): void
    {
        if (! is_numeric($amount) || ! is_finite((float) $amount) || abs((float) $amount) > 999999999999999.99) {
            throw new InvalidArgumentException('مقدار ماندهٔ حساب معتبر نیست.');
        }
        $moment = CarbonImmutable::parse($observedAt)->utc();

        DB::table('customer_account_balances')->upsert([
            'accounting_source_id' => $sourceId,
            'customer_id' => $customerId,
            'balance_amount' => (string) round((float) $amount, 2),
            'observed_at' => $moment->format('Y-m-d H:i:s'),
            'created_at' => now(),
            'updated_at' => now(),
        ], ['accounting_source_id', 'customer_id'], ['balance_amount', 'observed_at', 'updated_at']);
    }

    /** @param array<string, mixed> $document */
    private function import(bool $sales, int $sourceId, array $document): int
    {
        $headers = $sales ? 'sales_invoices' : 'purchase_invoices';
        $lines = $sales ? 'sales_invoice_lines' : 'purchase_invoice_lines';
        $foreignKey = $sales ? 'sales_invoice_id' : 'purchase_invoice_id';
        $party = $sales ? 'customer_id' : 'supplier_id';

        $type = $document['document_type'] ?? 'invoice';
        $status = $document['status'] ?? 'final';
        $externalId = trim((string) ($document['external_id'] ?? ''));
        if (! in_array($type, self::TYPES, true) || ! in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('نوع یا وضعیت سند معتبر نیست.');
        }
        if ($externalId === '' || empty($document[$party]) || empty($document['invoiced_at'])) {
            throw new InvalidArgumentException('شناسه، طرف حساب و تاریخ سند الزامی است.');
        }

        $rows = array_values($document['lines'] ?? []);
        $this->validateLines($rows, $type === 'return' ? -1 : 1);
        $moment = CarbonImmutable::parse($document['invoiced_at'])->utc();
        $invoicedAt = $moment->format('Y-m-d H:i:s');
        [$jalaliYear, $jalaliMonth] = JalaliCalendar::parts($moment);
        $localDate = $moment->setTimezone(ActivityTime::TIMEZONE)->format('Y-m-d');

        return DB::transaction(function () use ($sales, $sourceId, $document, $headers, $lines, $foreignKey, $party, $type, $status, $externalId, $rows, $invoicedAt, $localDate, $jalaliYear, $jalaliMonth): int {
            $now = now();
            $values = [
                'document_type' => $type,
                'status' => $status,
                'number' => $document['number'] ?? null,
                $party => (int) $document[$party],
                'invoiced_at' => $invoicedAt,
                'local_date' => $localDate,
                'jalali_year' => $jalaliYear,
                'jalali_month' => $jalaliMonth,
                'updated_at' => $now,
            ];
            if ($sales) {
                $values['assigned_user_id'] = $document['assigned_user_id'] ?? null;
            }
            $key = ['accounting_source_id' => $sourceId, 'external_id' => $externalId];

            DB::table($headers)->upsert([$key + $values + ['created_at' => $now]], array_keys($key), array_keys($values));
            $id = (int) DB::table($headers)->where($key)->value('id');

            DB::table($lines)->where($foreignKey, $id)->delete();
            $payload = array_map(function (array $row) use ($sales, $sourceId, $foreignKey, $id, $now): array {
                $line = [
                    $foreignKey => $id,
                    'accounting_source_id' => $sourceId,
                    'line_no' => (int) $row['line_no'],
                    'product_id' => (int) $row['product_id'],
                    'quantity' => $row['quantity'],
                    'unit_price' => $row['unit_price'],
                    'discount_amount' => $row['discount_amount'] ?? 0,
                    'net_amount' => $row['net_amount'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if ($sales) {
                    $line['cost_amount'] = $row['cost_amount'] ?? null;
                }

                return $line;
            }, $rows);
            foreach (array_chunk($payload, 500) as $chunk) {
                DB::table($lines)->insert($chunk);
            }

            return $id;
        });
    }

    /** @param list<array<string, mixed>> $rows */
    private function validateLines(array $rows, int $sign): void
    {
        $numbers = [];
        foreach ($rows as $row) {
            foreach (['line_no', 'product_id', 'quantity', 'unit_price', 'net_amount'] as $field) {
                if (! isset($row[$field]) || ! is_numeric($row[$field])) {
                    throw new InvalidArgumentException("فیلد {$field} در ردیف سند معتبر نیست.");
                }
            }
            if (isset($numbers[(int) $row['line_no']])) {
                throw new InvalidArgumentException('شمارهٔ ردیف تکراری است.');
            }
            $numbers[(int) $row['line_no']] = true;
            foreach (['quantity', 'discount_amount', 'net_amount', 'cost_amount'] as $field) {
                if (isset($row[$field]) && $sign * (float) $row[$field] < 0) {
                    throw new InvalidArgumentException('علامت مقادیر با نوع سند (فاکتور یا برگشت) سازگار نیست.');
                }
            }
        }
    }
}
