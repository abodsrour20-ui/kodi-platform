<?php

namespace Tests\Unit;

use App\Http\Controllers\AssessmentAttemptController;
use Tests\TestCase;

/**
 * نطاقات اختبار تحديد المستوى (9 أسئلة) إلى مستوى البداية:
 * 0–3 إجابات صحيحة → المستوى 1، 4–6 → المستوى 2، 7–9 → المستوى 3.
 */
class PlacementBandTest extends TestCase
{
    public function test_correct_answer_count_maps_to_start_level(): void
    {
        $cases = [
            0 => 1,
            3 => 1,
            4 => 2,
            6 => 2,
            7 => 3,
            9 => 3,
        ];

        foreach ($cases as $correctAnswers => $expectedPosition) {
            $this->assertSame(
                $expectedPosition,
                AssessmentAttemptController::placementStartPosition($correctAnswers),
                "{$correctAnswers} إجابات صحيحة يجب أن تعطي المستوى {$expectedPosition}",
            );
        }
    }
}
