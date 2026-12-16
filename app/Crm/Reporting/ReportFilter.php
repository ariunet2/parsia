<?php

namespace App\Crm\Reporting;

use App\Crm\Activity\ActivityTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * فیلتر مشترک گزارش‌ها. بازهٔ زمانی `[from, to)` به UTC است؛ مرز روزها به وقت تهران محاسبه می‌شود.
 * نام مستعار جدول‌ها در کوئری فروش: l ردیف، i فاکتور، c مشتری، p کالا.
 */
final class ReportFilter
{
    /** کارشناس مسئول فروش: کارشناس فاکتور و در نبود آن کارشناس مشتری. */
    public const AGENT_EXPRESSION = 'COALESCE(i.assigned_user_id, c.assigned_user_id)';

    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly ?int $customerId = null,
        public readonly ?string $customerGroup = null,
        public readonly ?int $productId = null,
        public readonly ?string $productGroup = null,
        public readonly ?string $city = null,
        public readonly ?string $province = null,
        public readonly ?string $region = null,
        public readonly ?int $agentId = null,
    ) {}

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input, ?CarbonImmutable $now = null): self
    {
        $data = Validator::make($input, [
            'from' => ['nullable', 'string', 'max:20'],
            'to' => ['nullable', 'string', 'max:20'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'customer_group' => ['nullable', 'string', 'max:120'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'product_group' => ['nullable', 'string', 'max:128'],
            'city' => ['nullable', 'string', 'max:255'],
            'province' => ['nullable', 'string', 'max:255'],
            'region' => ['nullable', 'string', 'max:255'],
            'agent_id' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        $now ??= CarbonImmutable::now('UTC');
        $tomorrow = $now->setTimezone(ActivityTime::TIMEZONE)->startOfDay()->utc()->addDay();
        $from = filled($data['from'] ?? null)
            ? self::day((string) $data['from'], 'from')
            : JalaliCalendar::yearStart(JalaliCalendar::parts($now)[0]);
        $to = filled($data['to'] ?? null) ? self::day((string) $data['to'], 'to')->addDay() : $tomorrow;

        if ($from >= $to) {
            throw ValidationException::withMessages(['to' => 'بازهٔ زمانی معتبر نیست.']);
        }

        $text = fn (string $key): ?string => filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;
        $number = fn (string $key): ?int => filled($data[$key] ?? null) ? (int) $data[$key] : null;

        return new self(
            $from, $to,
            $number('customer_id'), $text('customer_group'),
            $number('product_id'), $text('product_group'),
            $text('city'), $text('province'), $text('region'),
            $number('agent_id'),
        );
    }

    public function withRange(CarbonImmutable $from, CarbonImmutable $to): self
    {
        return new self(
            $from, $to, $this->customerId, $this->customerGroup, $this->productId,
            $this->productGroup, $this->city, $this->province, $this->region, $this->agentId,
        );
    }

    /** بازهٔ هم‌طول بلافاصله پیش از این بازه، برای مقایسهٔ دوره‌ای. */
    public function previous(): self
    {
        $length = $this->to->getTimestamp() - $this->from->getTimestamp();

        return $this->withRange($this->from->subSeconds($length), $this->from);
    }

    /** فیلترها را روی کوئری ردیف‌های فروش (l, i, c, p) اعمال می‌کند. اسناد ابطال‌شده کنار گذاشته می‌شوند. */
    public function applyToSales(Builder $query): Builder
    {
        $query->where('i.status', 'final')
            ->where('i.invoiced_at', '>=', $this->from->format('Y-m-d H:i:s'))
            ->where('i.invoiced_at', '<', $this->to->format('Y-m-d H:i:s'));

        if ($this->customerId !== null) {
            $query->where('i.customer_id', $this->customerId);
        }
        if ($this->customerGroup !== null) {
            $query->where('c.profile->customer_group', $this->customerGroup);
        }
        if ($this->productId !== null) {
            $query->where('l.product_id', $this->productId);
        }
        if ($this->productGroup !== null) {
            $query->where('p.group_code', $this->productGroup);
        }
        foreach (['city', 'province', 'region'] as $column) {
            if ($this->{$column} !== null) {
                $query->where("c.{$column}", $this->{$column});
            }
        }
        if ($this->agentId !== null) {
            $query->whereRaw(self::AGENT_EXPRESSION.' = ?', [$this->agentId]);
        }

        return $query;
    }

    /** فیلترهای مرتبط را روی کوئری ردیف‌های خرید (l, pi, p) اعمال می‌کند؛ فیلتر مشتری و کارشناس معنا ندارد. */
    public function applyToPurchase(Builder $query): Builder
    {
        $query->where('pi.status', 'final')
            ->where('pi.invoiced_at', '>=', $this->from->format('Y-m-d H:i:s'))
            ->where('pi.invoiced_at', '<', $this->to->format('Y-m-d H:i:s'));

        if ($this->productId !== null) {
            $query->where('l.product_id', $this->productId);
        }
        if ($this->productGroup !== null) {
            $query->where('p.group_code', $this->productGroup);
        }

        return $query;
    }

    private static function day(string $value, string $field): CarbonImmutable
    {
        $value = trim($value);
        $day = null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            try {
                $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $value, ActivityTime::TIMEZONE);
                $day = $parsed !== false && $parsed->format('Y-m-d') === $value ? $parsed->utc() : null;
            } catch (Throwable) {
                $day = null;
            }
        } else {
            $day = ActivityTime::parse($value, '00:00');
        }

        return $day ?? throw ValidationException::withMessages([$field => 'تاریخ معتبر نیست.']);
    }
}
