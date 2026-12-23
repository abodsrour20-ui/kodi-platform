<?php

namespace Tests\Unit;

use App\Http\Controllers\ChallengeAttemptController;
use Tests\TestCase;

/**
 * نجوم محاولة التحدي: صحيحة من الأولى = 3، من الثانية = 2،
 * من الثالثة فأكثر = 1؛ والخاطئة = 0 دائمًا.
 */
class ChallengeStarsTest extends TestCase
{
    public function test_stars_by_attempt_number_and_correctness(): void
    {
        $cases = [
            [true, 0, 3],
            [true, 1, 2],
            [true, 2, 1],
            [true, 5, 1],
            [false, 0, 0],
            [false, 2, 0],
        ];

        foreach ($cases as [$isCorrect, $previousAttempts, $expectedStars]) {
            $this->assertSame(
                $expectedStars,
                ChallengeAttemptController::starsForAttempt($isCorrect, $previousAttempts),
                'صحيحة='.($isCorrect ? 'نعم' : 'لا')."، محاولات سابقة={$previousAttempts}",
            );
        }
    }
}
