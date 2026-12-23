<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use Database\Seeders\AccountSeeder;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * قياس الأداء (NFR-05): استجابة الخادم أقل من 500ms، وتحميل صفحة الدرس
 * أقل من 3 ثوانٍ. القياس هنا لزمن معالجة الخادم وعرض الصفحة (يشمل
 * الاستعلامات والعرض) في بيئة الاختبار؛ زمن الشبكة على 4G وهاتف حقيقي
 * لا يمكن قياسه من هذا الجهاز.
 */
class LessonPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_lesson_page_server_time_is_within_srs_limit(): void
    {
        [$user, $lesson] = $this->seededScenario();
        $this->actingAs($user);

        // تسخين: أول طلب يبني ذاكرة التخزين المؤقت للقوالب.
        $this->get(route('learn.lessons.show', $lesson))->assertOk();

        [$milliseconds, $queries] = $this->measure(fn () => $this->get(route('learn.lessons.show', $lesson)));

        fwrite(STDERR, "\n[PERF] lesson page: {$milliseconds}ms, {$queries} queries\n");

        $this->assertLessThan(500, $milliseconds, 'زمن استجابة الخادم لصفحة الدرس يتجاوز 500ms (NFR-05).');
        $this->assertLessThan(30, $queries, 'صفحة الدرس تنفذ استعلامات أكثر مما هو متوقع — راجع Eager Loading.');
    }

    public function test_learn_dashboard_server_time_is_within_srs_limit(): void
    {
        [$user] = $this->seededScenario();
        $this->actingAs($user);

        $this->get(route('learn.dashboard'))->assertOk();

        [$milliseconds, $queries] = $this->measure(fn () => $this->get(route('learn.dashboard')));

        fwrite(STDERR, "\n[PERF] learn dashboard: {$milliseconds}ms, {$queries} queries\n");

        $this->assertLessThan(500, $milliseconds, 'زمن استجابة الخادم للوحة الطفل يتجاوز 500ms (NFR-05).');
        $this->assertLessThan(50, $queries, 'لوحة الطفل تنفذ استعلامات أكثر مما هو متوقع — راجع Eager Loading.');
    }

    public function test_public_pathways_page_server_time_is_within_srs_limit(): void
    {
        $this->seed(CurriculumSeeder::class);

        $this->get('/pathways')->assertOk();

        [$milliseconds, $queries] = $this->measure(fn () => $this->get('/pathways'));

        fwrite(STDERR, "\n[PERF] pathways page: {$milliseconds}ms, {$queries} queries\n");

        $this->assertLessThan(500, $milliseconds, 'زمن استجابة الخادم لصفحة المسارات يتجاوز 500ms (NFR-05).');
        $this->assertLessThan(30, $queries, 'صفحة المسارات تنفذ استعلامات أكثر مما هو متوقع — راجع Eager Loading.');
    }

    /**
     * @return array{0: float, 1: int} الزمن بالمللي ثانية وعدد الاستعلامات.
     */
    private function measure(callable $request): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $start = microtime(true);
        $response = $request();
        $milliseconds = round((microtime(true) - $start) * 1000, 1);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $response->assertOk();

        return [$milliseconds, $queries];
    }

    /**
     * @return array{0: User, 1: Lesson}
     */
    private function seededScenario(): array
    {
        $this->seed(AccountSeeder::class);
        $this->seed(CurriculumSeeder::class);

        $user = User::where('username', 'hero10')->firstOrFail();
        // الطفل غيّر كلمة المرور المؤقتة عند أول دخول (FR-03) فيسمح له بالوصول للمحتوى.
        $user->forceFill(['must_change_password' => false])->save();
        $enrollment = Enrollment::whereHas('child.user', fn ($query) => $query->where('username', 'hero10'))
            ->firstOrFail();
        $levelOne = $enrollment->pathVersion->levels()->where('position', 1)->firstOrFail();
        $enrollment->update(['start_level_id' => $levelOne->id]);

        $lesson = Lesson::where('level_id', $levelOne->id)->orderBy('position')->firstOrFail();

        return [$user, $lesson];
    }
}
