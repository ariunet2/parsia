<?php

namespace App\Crm\Reporting;

use App\Crm\Activity\ActivityTime;
use App\Models\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * خلاصهٔ خرید مشتری برای تکمیل پرونده: مجموع و میانگین خرید، تعداد فاکتور،
 * آخرین خرید، کالاهای مورد علاقه و ماندهٔ حساب (در صورت مجوز).
 * مبالغ به تومان و برگشت فروش با علامت منفی در همان جمع‌ها اثر می‌گذارد.
 */
final class CustomerPurchaseProfile
{
    public function __construct(private readonly User $user) {}

    /** @return array{summary: array<string, mixed>|null, invoices: list<array<string, mixed>>, favorite_products: list<array<string, mixed>>, balance: array{amount: float, observed_at: string}|null} */
    public function build(Customer $customer): array
    {
        if (! ReportAccess::canView($this->user)) {
            return ['summary' => null, 'invoices' => [], 'favorite_products' => [], 'balance' => null];
        }

        $totals = DB::table('sales_invoices as i')
            ->join('sales_invoice_lines as l', 'l.sales_invoice_id', '=', 'i.id')
            ->where('i.customer_id', $customer->id)
            ->where('i.status', 'final')
            ->selectRaw('COALESCE(SUM(l.net_amount), 0) as net_sales, COUNT(DISTINCT i.id) as invoice_count, COALESCE(SUM(l.quantity), 0) as quantity')
            ->first();

        $invoiceCount = (int) $totals->invoice_count;
        $netSales = round((float) $totals->net_sales, 2);
        $summary = null;
        if ($invoiceCount > 0) {
            $last = DB::table('sales_invoices')
                ->where('customer_id', $customer->id)->where('status', 'final')
                ->orderByDesc('invoiced_at')->value('invoiced_at');
            $first = DB::table('sales_invoices')
                ->where('customer_id', $customer->id)->where('status', 'final')
                ->orderBy('invoiced_at')->value('invoiced_at');
            $summary = [
                'invoice_count' => $invoiceCount,
                'net_sales' => $netSales,
                'average_order_value' => round($netSales / $invoiceCount, 2),
                'first_purchase_at' => ActivityTime::format(CarbonImmutable::parse((string) $first)),
                'last_purchase_at' => ActivityTime::format(CarbonImmutable::parse((string) $last)),
                'quantity' => round((float) $totals->quantity, 3),
            ];
        }

        $invoices = DB::table('sales_invoices as i')
            ->leftJoin('users as u', 'u.id', '=', 'i.assigned_user_id')
            ->where('i.customer_id', $customer->id)
            ->where('i.status', 'final')
            ->selectRaw("i.id, i.document_type, i.number, i.invoiced_at, i.local_date, i.jalali_year, i.jalali_month,
                COALESCE((SELECT SUM(l.net_amount) FROM sales_invoice_lines l WHERE l.sales_invoice_id = i.id), 0) as net_amount,
                u.name as agent_name")
            ->orderByDesc('i.invoiced_at')
            ->orderByDesc('i.id')
            ->limit(10)
            ->get()
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'document_type' => $row->document_type,
                'number' => $row->number,
                'invoiced_at' => (string) $row->invoiced_at,
                'jalali_date' => sprintf('%04d/%02d', (int) $row->jalali_year, (int) $row->jalali_month),
                'net_amount' => round((float) $row->net_amount, 2),
                'agent_name' => $row->agent_name,
            ])
            ->all();

        $favoriteProducts = DB::table('sales_invoices as i')
            ->join('sales_invoice_lines as l', 'l.sales_invoice_id', '=', 'i.id')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('i.customer_id', $customer->id)
            ->where('i.status', 'final')
            ->selectRaw('p.id, p.name, COALESCE(SUM(l.net_amount), 0) as net_amount, COALESCE(SUM(l.quantity), 0) as quantity')
            ->groupBy('p.id', 'p.name')
            ->orderByRaw('net_amount DESC')
            ->limit(5)
            ->get()
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'net_amount' => round((float) $row->net_amount, 2),
                'quantity' => round((float) $row->quantity, 3),
            ])
            ->all();

        $balance = null;
        if ($this->user->hasPermission('crm.sales.fields.balance.view')) {
            $row = DB::table('customer_account_balances as b')
                ->join('accounting_sources as s', 's.id', '=', 'b.accounting_source_id')
                ->where('b.customer_id', $customer->id)
                ->orderByDesc('b.observed_at')
                ->select('b.balance_amount', 'b.observed_at', 's.name as source_name')
                ->first();
            if ($row !== null) {
                $balance = [
                    'amount' => round((float) $row->balance_amount, 2),
                    'observed_at' => (string) $row->observed_at,
                    'source_name' => $row->source_name,
                ];
            }
        }

        return ['summary' => $summary, 'invoices' => $invoices, 'favorite_products' => $favoriteProducts, 'balance' => $balance];
    }
}
