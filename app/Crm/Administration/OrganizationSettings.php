<?php

namespace App\Crm\Administration;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

final class OrganizationSettings
{
    private ?array $settings = null;

    public function get(): array
    {
        return $this->settings ??= (array) DB::table('organization_settings')
            ->select('name', 'description', 'currency')
            ->selectRaw('logo IS NOT NULL AS logo')
            ->where('id', 1)->first()
            + ['name' => 'پارسیا پرو', 'description' => null, 'currency' => 'toman', 'logo' => false];
    }

    public function currencyLabel(): string
    {
        return $this->get()['currency'] === 'rial' ? 'ریال' : 'تومان';
    }

    public function displayAmount(int|float|string|null $tomans): ?string
    {
        if ($tomans === null) {
            return null;
        }

        $amount = BigDecimal::of((string) $tomans);
        if ($this->get()['currency'] === 'rial') {
            $amount = $amount->withPointMovedRight(1);
        }

        $value = (string) $amount;

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    public function formatMoney(int|float|string|null $tomans): string
    {
        [$whole, $fraction] = array_pad(explode('.', $this->displayAmount($tomans) ?? '0', 2), 2, null);
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);

        return $fraction === null ? $whole : $whole.'.'.$fraction;
    }

    public function save(array $values): void
    {
        DB::table('organization_settings')->upsert(
            [['id' => 1] + $values], ['id'], array_keys($values),
        );
        $this->settings = null;
    }
}
