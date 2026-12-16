<?php

namespace App\Crm\Reporting;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** دسترسی گزارش‌ها و کوئری پایهٔ فروش با همان قواعد دید مشتری در CRM. */
final class ReportAccess
{
    public static function canView(User $user): bool
    {
        return $user->hasPermission('crm.access') && $user->hasPermission('crm.reports.view');
    }

    public static function canViewProfit(User $user): bool
    {
        return $user->hasPermission('crm.sales.fields.profit.view');
    }

    public static function canViewPurchases(User $user): bool
    {
        return $user->hasPermission('crm.sales.fields.purchase_cost.view');
    }

    /** مشتریان قابل‌دیدن کاربر را روی کوئری دارای جدول مشتری با نام مستعار `$alias` محدود می‌کند. */
    public static function restrictCustomers(Builder $query, User $user, string $alias = 'c'): Builder
    {
        match (true) {
            ! self::canView($user) => $query->whereRaw('1 = 0'),
            $user->hasPermission('crm.customers.view.all') => null,
            $user->hasPermission('crm.customers.view.assigned') => $query->where("{$alias}.assigned_user_id", $user->id),
            default => $query->whereRaw('1 = 0'),
        };

        return $query;
    }

    /** ردیف‌های فروش (l)، فاکتور (i)، مشتری (c) و کالا (p) با فیلتر و دید کاربر. */
    public static function salesLines(ReportFilter $filter, User $user): Builder
    {
        $query = DB::table('sales_invoice_lines as l')
            ->join('sales_invoices as i', 'i.id', '=', 'l.sales_invoice_id')
            ->join('customers as c', 'c.id', '=', 'i.customer_id')
            ->join('products as p', 'p.id', '=', 'l.product_id');

        return $filter->applyToSales(self::restrictCustomers($query, $user));
    }

    /** ردیف‌های فروش بدون محدودیت کاربر؛ فقط برای موتورهای زمان‌بندی‌شدهٔ سیستمی. */
    public static function salesLinesUnscoped(ReportFilter $filter): Builder
    {
        $query = DB::table('sales_invoice_lines as l')
            ->join('sales_invoices as i', 'i.id', '=', 'l.sales_invoice_id')
            ->join('customers as c', 'c.id', '=', 'i.customer_id')
            ->join('products as p', 'p.id', '=', 'l.product_id');

        return $filter->applyToSales($query);
    }

    /** ردیف‌های خرید (l)، فاکتور خرید (pi)، کالا (p) و تأمین‌کننده (s)؛ فقط با مجوز دید بهای خرید. */
    public static function purchaseLines(ReportFilter $filter, User $user): Builder
    {
        $query = DB::table('purchase_invoice_lines as l')
            ->join('purchase_invoices as pi', 'pi.id', '=', 'l.purchase_invoice_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('suppliers as s', 's.id', '=', 'pi.supplier_id');

        if (! self::canViewPurchases($user)) {
            $query->whereRaw('1 = 0');
        }

        return $filter->applyToPurchase($query);
    }
}
