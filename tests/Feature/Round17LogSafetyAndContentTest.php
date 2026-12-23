<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Lesson;
use App\Support\SafeLog;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PDOException;
use Tests\TestCase;

/**
 * إصلاحات الجولة 17: سجل آمن بلا قيم ربط، افتراضيات إعداد آمنة،
 * ومحتوى دروس وتحديات خاص بكل درس بدل القالب العام.
 */
class Round17LogSafetyAndContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_safe_log_context_never_contains_bindings(): void
    {
        $pdo = new PDOException('insert failed with secret-child-name', 23000);
        $e = new QueryException('mysql', 'insert into notifications (data) values (?)', ['secret-child-name'], $pdo);

        $context = SafeLog::context($e);

        $this->assertSame(QueryException::class, $context['exception']);
        $this->assertSame('mysql', $context['connection']);
        $this->assertStringNotContainsString('secret-child-name', json_encode($context));
        $this->assertArrayNotHasKey('error', $context);
    }

    public function test_safe_config_defaults(): void
    {
        $this->assertStringContainsString("env('LOG_LEVEL', 'warning')", file_get_contents(config_path('logging.php')));
        $this->assertStringContainsString("env('SESSION_ENCRYPT', true)", file_get_contents(config_path('session.php')));
        $this->assertStringContainsString("'array'", file_get_contents(config_path('mail.php')));
        $this->assertStringContainsString("env('REVERB_APP_RATE_LIMITING_ENABLED', true)", file_get_contents(config_path('reverb.php')));
        $this->assertStringContainsString('PDOException', file_get_contents(base_path('bootstrap/app.php')));
    }

    public function test_seeded_lessons_have_real_bodies_and_lesson_specific_challenges(): void
    {
        $this->seed(CurriculumSeeder::class);

        $lessons = Lesson::with(['level.pathVersion.pathway', 'challenge'])->get();
        $this->assertCount(27, $lessons);

        foreach ($lessons as $lesson) {
            // شرح حقيقي متعدد الأسطر بمثال، لا جملة واحدة.
            $this->assertGreaterThan(120, mb_strlen($lesson->body), $lesson->title);
            $this->assertStringContainsString('مثال', $lesson->body, $lesson->title);
            $this->assertNotNull($lesson->challenge, $lesson->title);
            $this->assertStringNotContainsString('أكمل تحدي الدرس', $lesson->challenge->prompt);
            $this->assertNotSame('فكر في ترتيب التعليمات وجرب الحل خطوة خطوة.', $lesson->challenge->hint);

            if ($lesson->level->pathVersion->pathway->age_group === '7-9') {
                $this->assertContains($lesson->challenge->kind, ['ordering', 'maze']);
                $this->assertStringNotContainsString('print', json_encode($lesson->challenge->config));
            }

            if (in_array($lesson->challenge->kind, ['predict', 'fix'], true)) {
                $options = $lesson->challenge->config['options']
                    ?? $lesson->challenge->config['replacements'];
                $this->assertGreaterThanOrEqual(3, count($options), $lesson->title);
            }
        }

        // نصوص التحديات خاصة بكل درس لا قالبًا مكررًا.
        $this->assertSame(27, Challenge::pluck('prompt')->unique()->count());
    }
}
