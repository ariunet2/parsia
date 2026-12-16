<?php

namespace App\Crm\Reporting;

use App\Models\AccountingSource;
use App\Models\CustomerAccountingId;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ورود دادهٔ تجاری از یک feed به پایگاه تحلیلی، فقط از طریق CommerceImporter.
 * تطبیق مشتری با شناسهٔ بیرونی customer_accounting_ids و کارشناس فروش با نام کاربری انجام می‌شود.
 */
final class ImportCommerce
{
    private const TYPES = ['invoice', 'return'];

    private const STATUSES = ['final', 'cancelled'];

    /** @param array<string, int> $agents نگاشت نام کاربری به شناسهٔ کاربر مجاز */
    public function __construct(
        private readonly CommerceImporter $importer = new CommerceImporter,
        private readonly array $agents = [],
    ) {}

    /** @return array{products: int, suppliers: int, sales: int, purchases: int, balances: int} */
    public function sync(CommerceFeed $feed, AccountingSource $source): array
    {
        return $this->import($feed->fetch(), $source);
    }

    /**
     * @param array<string, list<array<string, mixed>>> $rows
     * @return array{products: int, suppliers: int, sales: int, purchases: int, balances: int}
     */
    public function import(array $rows, AccountingSource $source): array
    {
        $products = $this->normalizeProducts($rows['products'], $source->id);
        $suppliers = $this->normalizeSuppliers($rows['suppliers'], $source->id);
        $sales = $this->normalizeDocuments($rows['sales'], true);
        $purchases = $this->normalizeDocuments($rows['purchases'], false);
        $balances = $this->normalizeBalances($rows['balances']);

        return DB::transaction(function () use ($products, $suppliers, $sales, $purchases, $balances, $source): array {
            AccountingSource::whereKey($source->id)->lockForUpdate()->firstOrFail();

            foreach (array_chunk($products, 500) as $chunk) {
                DB::table('products')->upsert($chunk, ['accounting_source_id', 'code'], ['name', 'group_code', 'group_name', 'unit', 'weight_kg', 'updated_at']);
            }
            foreach (array_chunk($suppliers, 500) as $chunk) {
                DB::table('suppliers')->upsert($chunk, ['accounting_source_id', 'code'], ['name', 'updated_at']);
            }

            $productIds = DB::table('products')->where('accounting_source_id', $source->id)
                ->whereIn('code', array_column($products, 'code'))->pluck('id', 'code')->all();
            $customerIds = CustomerAccountingId::whereBelongsTo($source)->pluck('customer_id', 'external_id')->all();
            $supplierIds = DB::table('suppliers')->where('accounting_source_id', $source->id)
                ->whereIn('code', array_column($suppliers, 'code'))->pluck('id', 'code')->all();

            $salesCount = 0;
            foreach ($sales as $document) {
                $customerId = $customerIds[$document['customer']] ?? null;
                if ($customerId === null) {
                    throw new RuntimeException("شناسهٔ بیرونی مشتری «{$document['customer']}» پیش از ورود فاکتور فروش باید در CRM ثبت شده باشد.");
                }
                $agentId = $document['agent'] !== null ? ($this->agents[$document['agent']] ?? null) : null;
                if ($document['agent'] !== null && $agentId === null) {
                    throw new RuntimeException("کارشناس فروش «{$document['agent']}» شناخته نشد.");
                }

                $this->importer->importSales($source->id, [
                    'external_id' => $document['external_id'],
                    'document_type' => $document['document_type'],
                    'status' => $document['status'],
                    'number' => $document['number'],
                    'customer_id' => (int) $customerId,
                    'assigned_user_id' => $agentId,
                    'invoiced_at' => $document['invoiced_at'],
                    'lines' => $this->resolveLines($document['lines'], $productIds),
                ]);
                $salesCount++;
            }

            $purchaseCount = 0;
            foreach ($purchases as $document) {
                $supplierId = $supplierIds[$document['supplier']] ?? null;
                if ($supplierId === null) {
                    throw new RuntimeException("تأمین‌کنندهٔ «{$document['supplier']}» پیش از ورود فاکتور خرید باید ثبت شده باشد.");
                }

                $this->importer->importPurchase($source->id, [
                    'external_id' => $document['external_id'],
                    'document_type' => $document['document_type'],
                    'status' => $document['status'],
                    'number' => $document['number'],
                    'supplier_id' => (int) $supplierId,
                    'invoiced_at' => $document['invoiced_at'],
                    'lines' => $this->resolveLines($document['lines'], $productIds),
                ]);
                $purchaseCount++;
            }

            foreach ($balances as $balance) {
                $customerId = $customerIds[$balance['customer']] ?? null;
                if ($customerId === null) {
                    throw new RuntimeException("شناسهٔ بیرونی مشتری «{$balance['customer']}» برای ماندهٔ حساب شناخته نشد.");
                }
                $this->importer->importCustomerBalance($source->id, (int) $customerId, $balance['amount'], $balance['observed_at']);
            }

            return [
                'products' => count($products),
                'suppliers' => count($suppliers),
                'sales' => $salesCount,
                'purchases' => $purchaseCount,
                'balances' => count($balances),
            ];
        });
    }

    /** @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    private function normalizeProducts(array $rows, int $sourceId): array
    {
        $records = [];
        $seen = [];
        foreach ($rows as $row) {
            $code = $this->text($row, 'code', 128, 'کد کالا');
            $name = $this->text($row, 'name', 255, 'نام کالا');
            if (isset($seen[$code])) {
                throw new RuntimeException('کد کالا در دادهٔ تجاری تکراری است.');
            }
            $seen[$code] = true;
            $weight = $row['weight_kg'] ?? null;
            if ($weight !== null && (! is_numeric($weight) || (float) $weight < 0)) {
                throw new RuntimeException('وزن کالا معتبر نیست.');
            }
            $records[] = [
                'accounting_source_id' => $sourceId,
                'code' => $code,
                'name' => $name,
                'group_code' => $this->optionalText($row, 'group_code', 128),
                'group_name' => $this->optionalText($row, 'group_name', 255),
                'unit' => $this->optionalText($row, 'unit', 64),
                'weight_kg' => $weight === null ? null : (string) (float) $weight,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        return $records;
    }

    /** @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    private function normalizeSuppliers(array $rows, int $sourceId): array
    {
        $records = [];
        $seen = [];
        foreach ($rows as $row) {
            $code = $this->text($row, 'code', 128, 'کد تأمین‌کننده');
            if (isset($seen[$code])) {
                throw new RuntimeException('کد تأمین‌کننده در دادهٔ تجاری تکراری است.');
            }
            $seen[$code] = true;
            $records[] = [
                'accounting_source_id' => $sourceId,
                'code' => $code,
                'name' => $this->text($row, 'name', 255, 'نام تأمین‌کننده'),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        return $records;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function normalizeDocuments(array $rows, bool $sales): array
    {
        $records = [];
        $seen = [];
        foreach ($rows as $row) {
            $externalId = $this->text($row, 'external_id', 128, 'شناسهٔ سند');
            if (isset($seen[$externalId])) {
                throw new RuntimeException('شناسهٔ سند در دادهٔ تجاری تکراری است.');
            }
            $seen[$externalId] = true;
            $type = $row['document_type'] ?? 'invoice';
            $status = $row['status'] ?? 'final';
            if (! in_array($type, self::TYPES, true) || ! in_array($status, self::STATUSES, true)) {
                throw new RuntimeException('نوع یا وضعیت سند در دادهٔ تجاری معتبر نیست.');
            }
            $invoicedAt = $row['invoiced_at'] ?? null;
            if (! is_string($invoicedAt) || trim($invoicedAt) === '') {
                throw new RuntimeException('تاریخ سند در دادهٔ تجاری الزامی است.');
            }
            $lines = $row['lines'] ?? [];
            if (! is_array($lines) || $lines === []) {
                throw new RuntimeException('ردیف‌های سند در دادهٔ تجاری الزامی است.');
            }
            $agent = $row['agent'] ?? null;
            if ($agent !== null && (! is_string($agent) || trim($agent) === '')) {
                throw new RuntimeException('کارشناس فروش سند معتبر نیست.');
            }

            $records[] = [
                'external_id' => $externalId,
                'document_type' => $type,
                'status' => $status,
                'number' => $this->optionalText($row, 'number', 64),
                'invoiced_at' => $invoicedAt,
                'customer' => $sales ? $this->text($row, 'customer', 128, 'شناسهٔ مشتری') : null,
                'agent' => $sales ? ($agent === null ? null : trim($agent)) : null,
                'supplier' => $sales ? null : $this->text($row, 'supplier', 128, 'شناسهٔ تأمین‌کننده'),
                'lines' => $lines,
            ];
        }

        return $records;
    }

    /** @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    private function normalizeBalances(array $rows): array
    {
        $records = [];
        $seen = [];
        foreach ($rows as $row) {
            $customer = $this->text($row, 'customer', 128, 'شناسهٔ مشتری');
            if (isset($seen[$customer])) {
                throw new RuntimeException('ماندهٔ هر مشتری در دادهٔ تجاری یک‌بار قابل ذخیره است.');
            }
            $seen[$customer] = true;
            $amount = $row['amount'] ?? null;
            $observedAt = $row['observed_at'] ?? null;
            if (! is_numeric($amount) || ! is_finite((float) $amount)) {
                throw new RuntimeException('مقدار ماندهٔ حساب در دادهٔ تجاری معتبر نیست.');
            }
            if (! is_string($observedAt) || trim($observedAt) === '') {
                throw new RuntimeException('زمان مشاهدهٔ ماندهٔ حساب الزامی است.');
            }
            $records[] = ['customer' => $customer, 'amount' => (float) $amount, 'observed_at' => $observedAt];
        }

        return $records;
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @param array<int|string, int> $productIds
     * @return list<array<string, mixed>>
     */
    private function resolveLines(array $lines, array $productIds): array
    {
        $resolved = [];
        foreach ($lines as $line) {
            $code = $this->text($line, 'product', 128, 'کد کالای ردیف');
            $productId = $productIds[$code] ?? null;
            if ($productId === null) {
                throw new RuntimeException("کالای «{$code}» در دادهٔ تجاری تعریف نشده است.");
            }
            $row = [
                'line_no' => $line['line_no'] ?? null,
                'product_id' => (int) $productId,
                'quantity' => $line['quantity'] ?? null,
                'unit_price' => $line['unit_price'] ?? null,
                'discount_amount' => $line['discount_amount'] ?? 0,
                'net_amount' => $line['net_amount'] ?? null,
            ];
            if (isset($line['cost_amount'])) {
                $row['cost_amount'] = $line['cost_amount'];
            }
            $resolved[] = $row;
        }

        return $resolved;
    }

    /** @param array<string, mixed> $row */
    private function text(array $row, string $key, int $max, string $label): string
    {
        $value = $row[$key] ?? null;
        if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > $max) {
            throw new RuntimeException("{$label} در دادهٔ تجاری معتبر نیست.");
        }

        return trim($value);
    }

    /** @param array<string, mixed> $row */
    private function optionalText(array $row, string $key, int $max): ?string
    {
        $value = $row[$key] ?? null;
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if (! is_string($value) || mb_strlen(trim($value)) > $max) {
            throw new RuntimeException("مقدار «{$key}» در دادهٔ تجاری معتبر نیست.");
        }

        return trim($value);
    }
}
