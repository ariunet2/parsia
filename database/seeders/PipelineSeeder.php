<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\SalesOpportunity;
use App\Models\SalesPipeline;
use App\Models\SalesStage;
use App\Models\SalesStageVisit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class PipelineSeeder extends Seeder
{
    /** @var list<array{position: int, name: string}> */
    private const EXTRA_STAGES = [
        ['position' => 2, 'name' => 'نیازسنجی و بررسی سبد خرید'],
        ['position' => 3, 'name' => 'ارائه پیشنهاد و استعلام قیمت'],
        ['position' => 4, 'name' => 'مذاکره نهایی'],
        ['position' => 5, 'name' => 'ثبت سفارش و تحویل'],
    ];

    /** @var list<string> */
    private const PRODUCTS = [
        'پسته اکبری ممتاز',
        'آجیل شب یلدا',
        'شیرینی نخودچی',
        'چای سیاه بهاره',
        'قهوه عربیکا ۲۵۰ گرم',
        'سینی هفت‌سین نوروزی',
    ];

    public function run(): void
    {
        $pipelines = SalesPipeline::query()->orderBy('id')->get();
        if ($pipelines->isEmpty()) {
            return;
        }

        foreach ($pipelines as $pipeline) {
            foreach (self::EXTRA_STAGES as $stage) {
                SalesStage::query()->updateOrCreate(
                    [
                        'sales_pipeline_id' => $pipeline->id,
                        'position' => $stage['position'],
                    ],
                    ['name' => $stage['name']],
                );
            }
        }

        $stagesByPipeline = SalesStage::query()
            ->orderBy('position')
            ->get()
            ->groupBy('sales_pipeline_id');
        $customers = Customer::query()->orderBy('id')->limit(18)->get();
        if ($customers->isEmpty() || $stagesByPipeline->isEmpty()) {
            return;
        }

        $now = CarbonImmutable::now('UTC');

        $fallbackAgentId = (int) User::query()->orderBy('id')->value('id');

        foreach ($customers as $index => $customer) {
            $agentId = (int) ($customer->assigned_user_id ?? $fallbackAgentId);
            if ($agentId === 0) {
                continue;
            }
            $pipeline = $pipelines[$index % $pipelines->count()];
            $stages = $stagesByPipeline->get($pipeline->id, collect());
            if ($stages->isEmpty()) {
                continue;
            }

            $status = match ($index % 4) {
                0 => 'open',
                1 => 'won',
                2 => 'open',
                default => 'lost',
            };
            $stageIndex = match ($status) {
                'won' => $stages->count() - 1,
                'lost' => min(2, $stages->count() - 1),
                default => $index % $stages->count(),
            };
            $stage = $stages->values()[$stageIndex];
            $marker = sprintf('فرصت فروش نمونه شماره %02d', $index + 1);
            $value = 15000000 + ($index * 2500000);
            $probability = match ($status) {
                'won' => 100,
                'lost' => 0,
                default => 20 + (($index * 15) % 70),
            };
            $followUpAt = $status === 'open'
                ? ($index % 6 === 0 ? $now->subDays(1 + ($index % 3)) : $now->addDays(2 + ($index % 7)))
                : null;

            $productA = self::PRODUCTS[$index % count(self::PRODUCTS)];
            $productB = self::PRODUCTS[($index + 2) % count(self::PRODUCTS)];

            $opportunity = SalesOpportunity::query()->updateOrCreate(
                [
                    'customer_id' => $customer->id,
                    'notes' => $marker,
                ],
                [
                    'assigned_to' => $agentId,
                    'sales_stage_id' => $stage->id,
                    'products' => array_values(array_unique([$productA, $productB])),
                    'value' => $value,
                    'probability' => $probability,
                    'follow_up_at' => $followUpAt,
                    'status' => $status,
                    'result' => $status === 'won' ? 'قرارداد منعقد شد و سفارش مشتری ثبت گردید.' : null,
                    'loss_reason' => $status === 'lost' ? 'قیمت پیشنهادی رقبا پایین‌تر بود.' : null,
                ],
            );

            SalesStageVisit::query()->where('sales_opportunity_id', $opportunity->id)->delete();

            $startedAt = $now->subDays(30 + ($index % 12));
            $path = $stages->values()->take($stageIndex + 1);
            $enteredAt = $startedAt;
            foreach ($path as $pathIndex => $pathStage) {
                $isCurrent = $pathIndex === $path->count() - 1;
                $leftAt = null;
                if (! $isCurrent) {
                    $leftAt = $enteredAt->addDays(4 + ($pathIndex % 3));
                    $enteredAt = $leftAt;
                } elseif ($status !== 'open') {
                    $leftAt = $enteredAt->addDays(5 + ($index % 4));
                }

                SalesStageVisit::query()->create([
                    'sales_opportunity_id' => $opportunity->id,
                    'sales_stage_id' => $pathStage->id,
                    'stage_name' => $pathStage->name,
                    'entered_at' => $enteredAt->utc(),
                    'left_at' => $leftAt?->utc(),
                    'changed_by' => $agentId,
                ]);
            }
        }
    }
}
