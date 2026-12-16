<?php

namespace App\Crm\Customers;

use App\Models\AccountingSource;
use App\Models\Customer;
use App\Models\CustomerAccountingId;
use App\Support\UserPhone;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ImportCustomers
{
    /**
     * @param  array<string, int>  $assignees
     * @param  array<string, int>  $existingCustomers
     */
    public function sync(CustomerFeed $feed, AccountingSource $source, array $assignees = [], array $existingCustomers = []): int
    {
        $rows = $feed->fetch();

        return DB::transaction(function () use ($rows, $source, $assignees, $existingCustomers): int {
            AccountingSource::whereKey($source->id)->lockForUpdate()->firstOrFail();

            foreach ($rows as $row) {
                $identity = CustomerAccountingId::whereBelongsTo($source)
                    ->where('external_id', $row['external_id'])
                    ->first();
                $fields = array_intersect_key($row, array_flip(['display_name', 'city', 'phone']));
                $mobile = UserPhone::normalize($fields['phone'] ?? '');
                if (preg_match(UserPhone::PATTERN, $mobile) === 1) {
                    $fields['mobile'] = $mobile;
                }

                if ($identity !== null) {
                    $identity->customer->update($fields);

                    continue;
                }

                $assignee = $row['assigned_to'] ?? null;
                $existingId = $existingCustomers[$row['external_id']] ?? null;

                if ($assignee !== null && ($assignees[$assignee] ?? null) === null) {
                    throw new RuntimeException("Unknown customer assignee: {$assignee}");
                }

                if ($existingId !== null) {
                    $customer = Customer::findOrFail($existingId);
                    $customer->update($fields);
                } else {
                    $customer = Customer::create($fields + [
                        'assigned_user_id' => $assignee === null ? null : $assignees[$assignee],
                    ]);
                }

                $customer->accountingIdentities()->create([
                    'accounting_source_id' => $source->id,
                    'external_id' => $row['external_id'],
                ]);
            }

            return count($rows);
        });
    }
}
