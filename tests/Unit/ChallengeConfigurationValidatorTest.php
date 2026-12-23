<?php

namespace Tests\Unit;

use App\Models\Challenge;
use App\Services\ChallengeConfigurationValidator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ChallengeConfigurationValidatorTest extends TestCase
{
    public function test_ordering_key_may_differ_from_config_display_order(): void
    {
        $challenge = new Challenge([
            'kind' => 'ordering',
            'prompt' => 'رتب الخطوات',
            'config' => ['steps' => [
                ['id' => 's1', 'text' => 'خطوة 1'],
                ['id' => 's2', 'text' => 'خطوة 2'],
                ['id' => 's3', 'text' => 'خطوة 3'],
            ]],
            'grading_key' => ['order' => ['s2', 's1', 's3']],
        ]);

        $this->assertSame([], (new ChallengeConfigurationValidator)->errors($challenge));
    }

    public function test_unreachable_maze_is_rejected(): void
    {
        $challenge = new Challenge([
            'kind' => 'maze',
            'prompt' => 'صل إلى الهدف',
            'config' => [
                'grid' => [[0, 1, 0], [1, 1, 0], [0, 0, 0]],
                'start' => [0, 0],
                'goal' => [2, 2],
                'commands' => ['up', 'down', 'left', 'right'],
            ],
            'grading_key' => ['max_steps' => 12],
        ]);

        $this->assertNotEmpty((new ChallengeConfigurationValidator)->errors($challenge));
        $this->expectException(ValidationException::class);
        (new ChallengeConfigurationValidator)->validate($challenge);
    }

    public function test_reachable_maze_within_the_child_interface_limit_is_accepted(): void
    {
        $challenge = new Challenge([
            'kind' => 'maze',
            'prompt' => 'صل إلى الهدف',
            'config' => [
                'grid' => [[0, 0, 0], [0, 1, 0], [0, 0, 0]],
                'start' => [0, 0],
                'goal' => [2, 2],
                'commands' => ['up', 'down', 'left', 'right'],
            ],
            'grading_key' => ['max_steps' => 12],
        ]);

        $this->assertSame([], (new ChallengeConfigurationValidator)->errors($challenge));
    }
}
