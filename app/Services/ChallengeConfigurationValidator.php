<?php

namespace App\Services;

use App\Models\Challenge;
use Illuminate\Validation\ValidationException;

class ChallengeConfigurationValidator
{
    public function validate(Challenge $challenge): void
    {
        $errors = $this->errors($challenge);
        if ($errors !== []) {
            throw ValidationException::withMessages(['config' => $errors]);
        }
    }

    public function errors(Challenge $challenge): array
    {
        $config = $challenge->config;
        $gradingKey = $challenge->grading_key;

        if (! is_array($config) || ! is_array($gradingKey) || trim((string) $challenge->prompt) === '') {
            return ['يجب إدخال سؤال وإعداد ومفتاح تصحيح صالح للتحدي.'];
        }

        $valid = match ($challenge->kind) {
            'ordering' => $this->validOrdering($config, $gradingKey),
            'maze' => $this->validMaze($config, $gradingKey),
            'predict' => $this->validPredict($config, $gradingKey),
            'fix' => $this->validFix($config, $gradingKey),
            default => false,
        };

        if (! $valid) {
            return ['إعداد التحدي أو مفتاح تصحيحه غير صالح، أو لا يمكن إنتاج إجابته من واجهة الطفل.'];
        }

        return [];
    }

    private function validOrdering(array $config, array $gradingKey): bool
    {
        $steps = $config['steps'] ?? null;
        $order = $gradingKey['order'] ?? null;

        if (! $this->validEntries($steps) || count($steps) < 2
            || ! is_array($order) || ! array_is_list($order)) {
            return false;
        }

        $ids = array_column($steps, 'id');

        // عناصر order نصوص حصرًا وبمطابقة صارمة: مفتاح رقمي
        // ([1, 2] لخطوات «1» و«2») كان يمرّ بـarray_diff الرخو
        // فيُنشر التحدي، ثم لا تُجاب إجابته أبدًا لأن إجابة الطفل
        // نصوص والمصحّح يقارن بـ===.
        if (collect($order)->contains(fn ($id) => ! is_string($id))) {
            return false;
        }

        $sortedIds = $ids;
        $sortedOrder = $order;
        sort($sortedIds, SORT_STRING);
        sort($sortedOrder, SORT_STRING);

        return count($ids) === count(array_unique($ids))
            && $sortedOrder === $sortedIds;
    }

    private function validPredict(array $config, array $gradingKey): bool
    {
        $options = $config['options'] ?? null;
        if (! is_string($config['code'] ?? null) || trim($config['code']) === ''
            || ! in_array($config['language'] ?? null, ['python', 'java'], true)
            || ! $this->validEntries($options)) {
            return false;
        }

        $ids = array_column($options, 'id');

        // خيار واحد = إجابة بلا اختيار فعلي ونجوم مجانية.
        return count($options) >= 2
            && count($ids) === count(array_unique($ids))
            && in_array($gradingKey['option_id'] ?? null, $ids, true);
    }

    private function validFix(array $config, array $gradingKey): bool
    {
        $lines = $config['lines'] ?? null;
        $replacements = $config['replacements'] ?? null;
        if (! $this->validEntries($lines) || ! $this->validEntries($replacements)) {
            return false;
        }

        $lineIds = array_column($lines, 'id');
        $replacementIds = array_column($replacements, 'id');

        return count($replacements) >= 2
            && count($lineIds) === count(array_unique($lineIds))
            && count($replacementIds) === count(array_unique($replacementIds))
            && in_array($gradingKey['line_id'] ?? null, $lineIds, true)
            && in_array($gradingKey['replacement_id'] ?? null, $replacementIds, true);
    }

    private function validMaze(array $config, array $gradingKey): bool
    {
        $grid = $config['grid'] ?? null;
        $start = $config['start'] ?? null;
        $goal = $config['goal'] ?? null;
        $commands = $config['commands'] ?? null;
        $maxSteps = $gradingKey['max_steps'] ?? null;

        if (! is_array($grid) || ! array_is_list($grid) || $grid === []
            || count($grid) > 20
            || ! is_array($start) || ! array_is_list($start) || count($start) !== 2
            || ! is_array($goal) || ! array_is_list($goal) || count($goal) !== 2
            || ! is_array($commands) || ! array_is_list($commands)
            || ! is_int($maxSteps) || $maxSteps < 1 || $maxSteps > 12) {
            return false;
        }

        if (collect($commands)->contains(fn ($command) => ! is_string($command)
            || ! in_array($command, ['up', 'down', 'left', 'right'], true))
            || count($commands) !== count(array_unique($commands))) {
            return false;
        }

        $width = null;
        foreach ($grid as $row) {
            if (! is_array($row) || ! array_is_list($row) || $row === []) {
                return false;
            }
            $width ??= count($row);
            if (count($row) > 20 || count($row) !== $width
                || collect($row)->contains(fn ($cell) => ! in_array($cell, [0, 1], true))) {
                return false;
            }
        }

        // بداية=هدف: العلم يختفي خلف الروبوت في الواجهة والمطلوب غامض.
        if ($start === $goal) {
            return false;
        }

        foreach ([$start, $goal] as $point) {
            if (! is_int($point[0]) || ! is_int($point[1])
                || ! isset($grid[$point[0]][$point[1]])
                || $grid[$point[0]][$point[1]] !== 0) {
                return false;
            }
        }

        return $this->hasReachableGoal($grid, $start, $goal, $commands, $maxSteps);
    }

    private function hasReachableGoal(array $grid, array $start, array $goal, array $commands, int $maxSteps): bool
    {
        $moves = [
            'up' => [-1, 0],
            'down' => [1, 0],
            'left' => [0, -1],
            'right' => [0, 1],
        ];
        $queue = [[$start, 0]];
        $visited = [$start[0].':'.$start[1].':0' => true];

        for ($index = 0; $index < count($queue); $index++) {
            [$position, $steps] = $queue[$index];
            if ($steps >= $maxSteps) {
                continue;
            }

            foreach ($commands as $command) {
                [$rowMove, $columnMove] = $moves[$command];
                $next = [$position[0] + $rowMove, $position[1] + $columnMove];
                $cell = $grid[$next[0]][$next[1]] ?? null;
                if ($cell !== 0) {
                    continue;
                }

                $nextSteps = $steps + 1;
                if ($next === $goal) {
                    return true;
                }

                $key = $next[0].':'.$next[1].':'.$nextSteps;
                if (! isset($visited[$key])) {
                    $visited[$key] = true;
                    $queue[] = [$next, $nextSteps];
                }
            }
        }

        return false;
    }

    /**
     * سقف حجم إعداد التحدي: 50 عنصرًا كحد أقصى و500 حرف لنص
     * العنصر ومعرّفه — فوق أي محتوى مزروع أو معقول لطفل، ويمنع
     * إعدادًا متضخمًا يثقل صفحة الدرس والتخزين والتصحيح.
     */
    private function validEntries(mixed $entries): bool
    {
        if (! is_array($entries) || ! array_is_list($entries) || $entries === [] || count($entries) > 50) {
            return false;
        }
        if (! collect($entries)->every(fn ($entry) => is_array($entry)
            && is_string($entry['id'] ?? null)
            && trim($entry['id']) !== ''
            && mb_strlen($entry['id']) <= 500
            && is_string($entry['text'] ?? null)
            && trim($entry['text']) !== ''
            && mb_strlen($entry['text']) <= 500)) {
            return false;
        }
        // نصوص ظاهرة مكررة: الطفل يرى خيارين متماثلين والتصحيح
        // بالمعرّف، فإجابة بصرية صحيحة قد تُحتسب خاطئة.
        $texts = collect($entries)->map(fn ($entry) => preg_replace('/\s+/u', ' ', trim($entry['text'])));

        return $texts->count() === $texts->unique()->count();
    }
}
