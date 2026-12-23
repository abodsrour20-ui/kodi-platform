<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\ChildBadge;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * الدروس المقفلة (التقرير العاجل: زر «ابدأ الدرس» كان يظهر على دروس
 * مقفلة فيعطي 403 خامًا) + الأوسمة (شروطها وظهورها في اللوحة).
 *
 * القواعد المثبتة هنا:
 * - اللوحة تعرض زر «ابدأ الدرس» للدرس التالي المتاح فقط؛ ما عداه قفل
 *   معطَّل بلا رابط (مصدر الحقيقة LessonPolicy عبر الدرس التالي).
 * - GET مباشر لدرس مقفل كطفل يرجع صفحة عربية ودودة بالحالة 403 نفسها،
 *   لا صفحة 403 الخام؛ وولي الأمر يبقى على 403 الخام.
 * - «عابر المستوى» يُمنح باجتياز اختبار نهاية المستوى فقط (لا بإكمال
 *   الدروس)، و«خريج المسار» ممكن لمن بدأ من المستوى 3 (دروس ما قبل
 *   مستوى البداية لا تُحتسب في اكتمال المسار).
 */
class LockedLessonsAndBadgesTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_only_next_lesson_active_and_others_locked(): void
    {
        [$user, $enrollment] = $this->placedAtLevel(3);
        $lessons = $this->levelLessons($enrollment, 3);

        $content = $this->actingAs($user)->get(route('learn.dashboard'))
            ->assertOk()
            ->getContent();

        // زر «ابدأ الدرس» واحد فقط: الدرس الأول من المستوى 3.
        $this->assertSame(1, substr_count($content, 'ابدأ الدرس'));
        $this->assertStringContainsString(route('learn.lessons.show', $lessons[0]), $content);
        // الدرسان المقفلان بلا أي رابط إليهما.
        $this->assertStringNotContainsString(route('learn.lessons.show', $lessons[1]), $content);
        $this->assertStringNotContainsString(route('learn.lessons.show', $lessons[2]), $content);

        $this->assertStringContainsString('<span aria-hidden="true">🔒</span> مقفل', $content);
        $this->assertStringContainsString('أكمل «'.$lessons[0]->title.'» أولًا', $content);
        // التقدم يُحتسب من مستوى البداية فقط: 0 من 3 لا من 9.
        $this->assertStringContainsString('0 من 3', $content);

        // قسم المسارات في اللوحة + المسارات الأخرى للاطلاع.
        $this->assertStringContainsString('id="pathways"', $content);
        $this->assertStringContainsString('مسارات أخرى', $content);
        $this->assertStringContainsString('مغامرات البرمجة للصغار', $content);

        // رابط «المسارات التعليمية» في الشريط يبقي الطفل داخل لوحته.
        $this->assertStringContainsString('href="'.route('learn.dashboard').'#pathways"', $content);
    }

    public function test_guest_nav_still_links_to_public_pathways(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('href="'.route('public.pathways').'"', false);
    }

    public function test_direct_get_of_locked_lesson_shows_friendly_page(): void
    {
        [$user, $enrollment] = $this->placedAtLevel(3);
        $lessons = $this->levelLessons($enrollment, 3);
        $levelOneLesson = $this->levelLessons($enrollment, 1)[0];

        $this->actingAs($user)->get(route('learn.lessons.show', $lessons[1]))
            ->assertStatus(403)
            ->assertSee('هذا الدرس مقفل')
            ->assertSee('تابع درسك التالي')
            ->assertSee('href="'.route('learn.lessons.show', $lessons[0]).'"', false)
            ->assertSee('العودة إلى لوحتي')
            ->assertDontSee('THIS ACTION IS UNAUTHORIZED');

        // درس من مستوى قبل مستوى البداية (تم تخطيه بالتحديد).
        $this->actingAs($user)->get(route('learn.lessons.show', $levelOneLesson))
            ->assertStatus(403)
            ->assertSee('هذا الدرس مقفل')
            ->assertSee('تخطيته باختبار تحديد المستوى')
            ->assertDontSee('THIS ACTION IS UNAUTHORIZED');
    }

    public function test_direct_get_of_lesson_from_another_pathway_shows_friendly_page(): void
    {
        // الطفل مسجَّل في مسار 7–9؛ درس من مسار آخر كان يعطي 403 الخام.
        [$user, $enrollment] = $this->placedAtLevel(3);
        $lessons = $this->levelLessons($enrollment, 3);

        $otherLesson = Lesson::query()
            ->whereHas('level.pathVersion', fn ($query) => $query
                ->where('pathway_id', '!=', $enrollment->pathVersion->pathway_id))
            ->orderBy('id')
            ->firstOrFail();

        $this->actingAs($user)->get(route('learn.lessons.show', $otherLesson))
            ->assertStatus(403)
            ->assertSee('هذا الدرس مقفل')
            ->assertSee('هذا الدرس من مسار آخر')
            ->assertSee('تابع درسك التالي')
            ->assertSee('href="'.route('learn.lessons.show', $lessons[0]).'"', false)
            ->assertSee('العودة إلى لوحتي')
            ->assertDontSee('THIS ACTION IS UNAUTHORIZED');
    }

    public function test_parent_getting_locked_lesson_still_gets_plain_403(): void
    {
        [$user, $enrollment] = $this->placedAtLevel(3);
        $parent = User::where('email', 'parent@kids.test')->firstOrFail();
        $locked = $this->levelLessons($enrollment, 3)[1];

        $this->actingAs($parent)->get(route('learn.lessons.show', $locked))
            ->assertForbidden()
            ->assertDontSee('هذا الدرس مقفل');
    }

    public function test_first_lesson_happy_path_renders(): void
    {
        [$user, $enrollment] = $this->placedAtLevel(3);
        $first = $this->levelLessons($enrollment, 3)[0];

        $this->actingAs($user)->get(route('learn.lessons.show', $first))
            ->assertOk()
            ->assertSee('شاهد فيديو الدرس على يوتيوب')
            ->assertSee('قرأت الدرس')
            ->assertSee('تحدي الدرس');
    }

    public function test_completing_first_lesson_unlocks_second(): void
    {
        [$user, $enrollment] = $this->placedAtLevel(3);
        $lessons = $this->levelLessons($enrollment, 3);
        $this->actingAs($user);

        $this->completeLessonViaHttp($lessons[0]);

        $this->assertNotNull($this->progress($enrollment, $lessons[0])->completed_at);
        $this->assertSame(10, $enrollment->fresh()->xp_total);
        $this->assertTrue($this->hasBadge($enrollment, 'first_lesson'));

        // اللوحة الآن: الأول «راجع الدرس» والثاني هو التالي المتاح.
        $content = $this->get(route('learn.dashboard'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($content, 'ابدأ الدرس'));
        $this->assertStringContainsString(route('learn.lessons.show', $lessons[1]), $content);
        $this->assertStringNotContainsString(route('learn.lessons.show', $lessons[2]), $content);

        $this->get(route('learn.lessons.show', $lessons[1]))->assertOk();
        // الثالث ما زال مقفلًا بالصفحة الودودة.
        $this->get(route('learn.lessons.show', $lessons[2]))
            ->assertStatus(403)
            ->assertSee('هذا الدرس مقفل');
    }

    public function test_level_end_pass_awards_xp_badge_and_unlocks_next_level(): void
    {
        [$user, $enrollment] = $this->placedAtLevel(1);
        $this->actingAs($user);

        foreach ($this->levelLessons($enrollment, 1) as $lesson) {
            $this->completeLessonViaHttp($lesson);
        }

        // زر اختبار نهاية المستوى يظهر في اللوحة بعد اكتمال دروس المستوى.
        $levelEnd = $this->levelEndAssessment($enrollment, 1);
        $this->get(route('learn.dashboard'))->assertOk()
            ->assertSee('ابدأ اختبار نهاية المستوى 1')
            ->assertSee('href="'.route('learn.assessments.show', $levelEnd).'"', false);

        // 4 من 5 = نجاح (80%).
        $this->submitAssessment($levelEnd, 4)
            ->assertSessionHas('assessment_result.passed', true);

        $this->assertSame(60, $enrollment->fresh()->xp_total); // 3 دروس × 10 + 30
        $this->assertTrue($this->hasBadge($enrollment, 'level_passer'));

        // المستوى الثاني انفتح، ولوحة الطفل تعرض الوسام مفتوحًا.
        $levelTwoFirst = $this->levelLessons($enrollment, 2)[0];
        $this->get(route('learn.lessons.show', $levelTwoFirst))->assertOk();
        $this->get(route('learn.dashboard'))->assertOk()
            ->assertSee('عابر المستوى')
            ->assertSee('اجتزت اختبار نهاية هذا المستوى');
    }

    public function test_level_end_fail_awards_no_badge_and_keeps_next_locked(): void
    {
        [$user, $enrollment] = $this->placedAtLevel(1);
        $this->actingAs($user);

        foreach ($this->levelLessons($enrollment, 1) as $lesson) {
            $this->completeLessonViaHttp($lesson);
        }

        // 3 من 5 = رسوب (60% < 80%): بلا وسام وبلا نقاط اختبار.
        $this->submitAssessment($this->levelEndAssessment($enrollment, 1), 3)
            ->assertSessionHas('assessment_result.passed', false);

        $this->assertSame(30, $enrollment->fresh()->xp_total);
        $this->assertFalse($this->hasBadge($enrollment, 'level_passer'));

        $this->get(route('learn.lessons.show', $this->levelLessons($enrollment, 2)[0]))
            ->assertStatus(403)
            ->assertSee('هذا الدرس مقفل');
    }

    public function test_path_graduate_for_child_placed_at_level_3(): void
    {
        [$user, $enrollment] = $this->placedAtLevel(3);
        $this->actingAs($user);

        foreach ($this->levelLessons($enrollment, 3) as $lesson) {
            $this->completeLessonViaHttp($lesson);
        }

        // إكمال دروس المستوى وحده لا يمنح «عابر المستوى» (FR-14).
        $this->assertFalse($this->hasBadge($enrollment, 'level_passer'));

        // اجتياز اختبار المستوى الأخير يكمل المسار كله.
        $this->submitAssessment($this->levelEndAssessment($enrollment, 3), 5)
            ->assertSessionHas('assessment_result.passed', true);

        $fresh = $enrollment->fresh();
        $this->assertNotNull($fresh->completed_at);
        $this->assertTrue($this->hasBadge($enrollment, 'level_passer'));
        $this->assertTrue($this->hasBadge($enrollment, 'path_graduate'));
        $this->assertSame(60, $fresh->xp_total); // 3 دروس × 10 + 30
    }

    public function test_placement_awards_no_badge_or_xp_and_dashboard_explains_badges(): void
    {
        [$user, $enrollment] = $this->seedHero10();
        $this->actingAs($user);

        $placement = $enrollment->pathVersion->assessments()
            ->where('kind', 'placement')
            ->firstOrFail();

        $this->post(route('learn.assessments.attempts.store', $placement), [
            'request_key' => (string) Str::uuid(),
            'answers' => $this->answersFor($placement, 9),
        ])->assertSessionHas('assessment_result.start_level_position', 3);

        $this->assertSame(0, ChildBadge::where('child_id', $enrollment->child_id)->count());
        $this->assertSame(0, $enrollment->fresh()->xp_total);

        // قسم الأوسمة يسرد القابلة للتحقق في هذا التسجيل بشروطها
        // وحالتها: البدء من المستوى 3 يترك 3 دروس مطلوبة فقط،
        // ف«المثابر» (5 دروس) و«نجم ساطع» (5 تحديات) مستحيلان ولا
        // يُعرضان، بينما «صائد الأخطاء» ممكن لوجود تحدي إصلاح.
        $this->get(route('learn.dashboard'))->assertOk()
            ->assertSee('أوسمتي — كيف أحصل عليها؟')
            ->assertSee('اختبار تحديد المستوى لا يمنح وسامًا ولا نقاطًا')
            ->assertSee('البداية')
            ->assertSee('أكمل أول درس في مسارك')
            ->assertDontSee('المثابر')
            ->assertDontSee('نجم ساطع')
            ->assertSee('صائد الأخطاء')
            ->assertSee('من أصل 4 أوسمة')
            ->assertSee('عابر المستوى')
            ->assertSee('اجتز اختبار نهاية مستوى')
            ->assertSee('خريج المسار')
            ->assertSee('لم تحصل عليه بعد');
    }

    public function test_parent_preview_shows_same_locks(): void
    {
        [$user, $enrollment] = $this->placedAtLevel(3);
        $parent = User::where('email', 'parent@kids.test')->firstOrFail();
        $child = $enrollment->child;
        $lessons = $this->levelLessons($enrollment, 3);

        $this->actingAs($parent)
            ->get(route('parent.children.preview', $child))
            ->assertOk()
            ->assertSee('<span aria-hidden="true">🔒</span> مقفل', false)
            ->assertDontSee('ابدأ الدرس')
            ->assertDontSee('href="'.route('learn.lessons.show', $lessons[1]).'"', false);
    }

    public function test_parent_child_page_counts_progress_from_start_level_only(): void
    {
        [$user, $enrollment] = $this->placedAtLevel(3);
        $this->actingAs($user);

        foreach ($this->levelLessons($enrollment, 3) as $lesson) {
            $this->completeLessonViaHttp($lesson);
        }

        $parent = User::where('email', 'parent@kids.test')->firstOrFail();

        // ولي الأمر يرى 3 من 3 و100% (لا 3 من 9 و33%).
        $this->actingAs($parent)
            ->get(route('parent.children.show', $enrollment->child))
            ->assertOk()
            ->assertSee('3 من 3')
            ->assertSee('100%');
    }

    /**
     * @return array{0: User, 1: Enrollment}
     */
    private function seedHero10(): array
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('username', 'hero10')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        $enrollment = Enrollment::whereHas('child.user', fn ($query) => $query->where('username', 'hero10'))
            ->firstOrFail();

        return [$user, $enrollment];
    }

    /**
     * @return array{0: User, 1: Enrollment}
     */
    private function placedAtLevel(int $position): array
    {
        [$user, $enrollment] = $this->seedHero10();

        $level = $enrollment->pathVersion->levels()
            ->where('position', $position)
            ->firstOrFail();
        $enrollment->update(['start_level_id' => $level->id]);

        return [$user, $enrollment->fresh()];
    }

    /** @return list<Lesson> */
    private function levelLessons(Enrollment $enrollment, int $position): array
    {
        return $enrollment->pathVersion->levels()
            ->where('position', $position)
            ->firstOrFail()
            ->lessons()
            ->orderBy('position')
            ->get()
            ->all();
    }

    private function levelEndAssessment(Enrollment $enrollment, int $position): Assessment
    {
        return $enrollment->pathVersion->assessments()
            ->where('kind', 'level_end')
            ->whereHas('level', fn ($query) => $query->where('position', $position))
            ->firstOrFail();
    }

    private function progress(Enrollment $enrollment, Lesson $lesson): LessonProgress
    {
        return LessonProgress::where('enrollment_id', $enrollment->id)
            ->where('lesson_id', $lesson->id)
            ->firstOrFail();
    }

    private function hasBadge(Enrollment $enrollment, string $code): bool
    {
        $badge = Badge::where('code', $code)->firstOrFail();

        return ChildBadge::where('child_id', $enrollment->child_id)
            ->where('badge_id', $badge->id)
            ->exists();
    }

    /** إكمال درس عبر HTTP كما يفعل الطفل: فيديو 90%+ ثم قراءة ثم محاولة تحدي. */
    private function completeLessonViaHttp(Lesson $lesson): void
    {
        $video = $lesson->media->firstWhere('kind', 'video');
        // M3: تتبّع الفيديو يقبل التقدّم فقط لفيديو قابل للتشغيل فعلًا.
        // دروس البذرة تحمل مفتاح فيديو وهميًا بلا ملف، فنرفع فيديو مباشرًا
        // كما يفعل المدير عند رفع ملف فيديو حقيقي للدرس.
        $video?->forceFill(['storage_key' => 'https://example.test/video.mp4'])->save();
        $duration = (int) ($video?->duration_seconds ?? 60);

        $enrollment = auth()->user()->childProfile->enrollment;
        LessonProgress::updateOrCreate(
            ['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id],
            ['xp_awarded' => false, 'video_watch_anchor_at' => now()->subMinutes(10)],
        );
        $this->postJson(route('learn.lessons.video-progress.update', $lesson), [
            'played_ranges' => [[0, $duration]],
        ])->assertOk()->assertJsonPath('video_done', true);

        $this->post(route('learn.lessons.read.store', $lesson))->assertRedirect();

        $challenge = $lesson->challenge()->firstOrFail();
        $this->post(route('learn.challenges.attempts.store', $challenge), array_merge(
            ['request_key' => (string) Str::uuid()],
            $this->challengeAnswer($challenge),
        ))->assertRedirect();
    }

    /** إجابة صحيحة للتحدي من مفتاح التصحيح نفسه (وللمتاهة محاولة صالحة). */
    private function challengeAnswer(Challenge $challenge): array
    {
        return match ($challenge->kind) {
            'predict' => ['option_id' => $challenge->grading_key['option_id']],
            'ordering' => ['order' => $challenge->grading_key['order']],
            'fix' => [
                'line_id' => $challenge->grading_key['line_id'],
                'replacement_id' => $challenge->grading_key['replacement_id'],
            ],
            // المتاهة: أي أوامر صالحة تُسجَّل محاولة (حتى لو خاطئة).
            'maze' => ['commands' => [$challenge->config['commands'][0]]],
            default => [],
        };
    }

    private function submitAssessment(Assessment $assessment, int $correctCount): TestResponse
    {
        return $this->post(route('learn.assessments.attempts.store', $assessment), [
            'request_key' => (string) Str::uuid(),
            'answers' => $this->answersFor($assessment, $correctCount),
        ])->assertRedirect();
    }

    private function answersFor(Assessment $assessment, int $correctCount): array
    {
        $answers = [];

        foreach ($assessment->questions()->orderBy('position')->get() as $position => $question) {
            $option = $question->options()
                ->where('is_correct', $position < $correctCount)
                ->first();

            if (! $option) {
                $option = $question->options()->where('is_correct', false)->firstOrFail();
            }

            $answers[$question->id] = \App\Support\AssessmentOptionToken::for($assessment->id, $question->id, $option->id);
        }

        return $answers;
    }
}
