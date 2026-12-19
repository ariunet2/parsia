<?php

namespace Tests\Unit;

use App\Crm\Ai\PersianQuestion;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class PersianQuestionTest extends TestCase
{
    public function test_sample_questions_map_to_distinct_intents(): void
    {
        $parser = new PersianQuestion;
        $now = CarbonImmutable::parse('2026-12-19 08:00:00', 'UTC');
        $kinds = [];
        foreach (PersianQuestion::EXAMPLES as $example) {
            $plan = $parser->plan($example, $now);
            $this->assertTrue($plan['understood'], $example);
            $kinds[] = $plan['kind'];
        }

        $this->assertSame([
            'report', 'report', 'margin_shift', 'yalda', 'unit_price', 'agents', 'single_group', 'monthly', 'report', 'drop',
        ], $kinds);
    }
}
