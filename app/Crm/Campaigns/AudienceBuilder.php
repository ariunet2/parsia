<?php

namespace App\Crm\Campaigns;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * یافتن مخاطبان هدف کمپین با معیارهای رفتاری و جغرافیایی؛ همهٔ معیارها
 * در پایگاه داده اعمال می‌شوند و فقط مشتریان قابل‌دیدن کاربر برمی‌گردند.
 */
final class AudienceBuilder
{
    public const LIMIT = 1000;

    /**
     * @param array<string, mixed> $c
     * @return array{customers: list<array<string, mixed>>, truncated: bool}
     */
    public function find(User $user, array $c): array
    {
        $stats = DB::table('sales_invoices as i')
            ->leftJoin('sales_invoice_lines as l', 'l.sales_invoice_id', '=', 'i.id')
            ->where('i.status', 'final')
            ->selectRaw('i.customer_id, MAX(i.invoiced_at) AS last_at, COUNT(DISTINCT i.id) AS invoice_count, COALESCE(SUM(l.net_amount), 0) AS net_sales')
            ->groupBy('i.customer_id');

        $query = Customer::query()->visibleTo($user)
            ->leftJoinSub($stats, 's', 's.customer_id', '=', 'customers.id')
            ->select('customers.id', 'customers.display_name', 'customers.province', 'customers.city', 'customers.assigned_user_id', 's.last_at', 's.invoice_count', 's.net_sales');

        if (filled($c['q'] ?? null)) {
            $query->where('customers.display_name', 'like', '%'.addcslashes((string) $c['q'], '\\%_').'%');
        }
        if (filled($c['province'] ?? null)) {
            $query->where('customers.province', $c['province']);
        }
        if (filled($c['assigned_user_id'] ?? null)) {
            $query->where('customers.assigned_user_id', (int) $c['assigned_user_id']);
        }

        $purchase = $c['purchase'] ?? 'any';
        if ($purchase === 'has') {
            $query->whereNotNull('s.customer_id');
        } elseif ($purchase === 'never') {
            $query->whereNull('s.customer_id');
        }
        if (filled($c['inactive_days'] ?? null)) {
            $query->where('s.last_at', '<', Carbon::now()->subDays((int) $c['inactive_days'])->utc()->format('Y-m-d H:i:s'));
        }
        if (filled($c['min_sales'] ?? null)) {
            $query->whereRaw('COALESCE(s.net_sales, 0) >= ?', [(float) $c['min_sales']]);
        }
        if (filled($c['max_sales'] ?? null)) {
            $query->whereRaw('COALESCE(s.net_sales, 0) <= ?', [(float) $c['max_sales']]);
        }
        if (filled($c['min_invoices'] ?? null)) {
            $query->whereRaw('COALESCE(s.invoice_count, 0) >= ?', [(int) $c['min_invoices']]);
        }
        if (filled($c['exclude_campaign_days'] ?? null)) {
            $since = Carbon::now()->subDays((int) $c['exclude_campaign_days'])->utc()->format('Y-m-d H:i:s');
            $query->whereNotExists(fn ($sub) => $sub->select(DB::raw(1))
                ->from('customer_campaign_targets as t')
                ->join('customer_campaigns as cc', 'cc.id', '=', 't.customer_campaign_id')
                ->whereColumn('t.customer_id', 'customers.id')
                ->where('cc.created_at', '>=', $since));
        }
        if (! empty($c['no_open_followup'])) {
            $query->whereNotExists(fn ($sub) => $sub->select(DB::raw(1))
                ->from('customer_follow_ups as f')
                ->whereColumn('f.customer_id', 'customers.id')
                ->whereNull('f.completed_at'));
        }

        $rows = $query->orderByRaw('(s.last_at IS NULL) DESC')->orderBy('s.last_at')->orderBy('customers.display_name')
            ->limit(self::LIMIT + 1)->get();
        $truncated = $rows->count() > self::LIMIT;
        $rows = $rows->take(self::LIMIT);

        $agents = User::query()->whereIn('id', $rows->pluck('assigned_user_id')->filter()->unique())->pluck('name', 'id');
        $now = Carbon::now();

        return [
            'truncated' => $truncated,
            'customers' => $rows->map(fn ($row): array => [
                'id' => (int) $row->id,
                'name' => $row->display_name,
                'province' => $row->province,
                'agent' => $agents[$row->assigned_user_id] ?? null,
                'days_since' => $row->last_at !== null ? (int) abs(Carbon::parse($row->last_at)->diffInDays($now)) : null,
                'invoice_count' => (int) ($row->invoice_count ?? 0),
                'net_sales' => round((float) ($row->net_sales ?? 0), 2),
            ])->all(),
        ];
    }
}
