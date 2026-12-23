<?php

namespace Tests\Feature;

use App\Http\Middleware\RequestLoggerMiddleware;
use App\Models\Assessment;
use App\Models\Challenge;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\LessonProgress;
use App\Models\Level;
use App\Models\Option;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Models\Question;
use App\Models\User;
use App\Notifications\AvatarUpdatedNotification;
use App\Providers\AppServiceProvider;
use App\Services\SafeNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class CorePlatformBehaviorTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function pathway(string $age = '10-12', string $slug = 'masar-10-12'): Pathway
    {
        return Pathway::create(['age_group' => $age, 'title' => 'مسار '.$age, 'slug' => $slug]);
    }

    private function version(Pathway $pathway, string $status = 'draft', int $no = 1): PathVersion
    {
        return PathVersion::create([
            'pathway_id' => $pathway->id,
            'version_no' => $no,
            'status' => $status,
            'published_at' => $status === 'published' ? now() : null,
        ]);
    }

    private function level(PathVersion $version, int $position = 1): Level
    {
        return Level::create([
            'path_version_id' => $version->id,
            'title' => 'المستوى '.$position,
            'position' => $position,
        ]);
    }

    private function lesson(Level $level, int $position = 1, array $attrs = []): Lesson
    {
        return Lesson::create(array_merge([
            'level_id' => $level->id,
            'title' => 'درس '.$position.'-'.$level->id,
            'body' => 'محتوى الدرس',
            'code_language' => 'python',
            'reward_xp' => 10,
            'position' => $position,
        ], $attrs));
    }

    private function child(string $age = '10-12', ?User $parent = null): Child
    {
        $parent ??= User::factory()->parent()->create();
        $user = User::factory()->child()->create(['email' => null]);

        return Child::create([
            'child_user_id' => $user->id,
            'parent_user_id' => $parent->id,
            'display_name' => 'طفل اختبار',
            'age_group' => $age,
            'avatar' => Child::DEFAULT_AVATAR,
        ]);
    }

    private function assessment(PathVersion $version, ?Level $level, string $kind, int $questions = 9): Assessment
    {
        $assessment = Assessment::create([
            'path_version_id' => $version->id,
            'level_id' => $level?->id,
            'kind' => $kind,
            'pass_percent' => $kind === 'level_end' ? 80 : null,
        ]);
        for ($i = 1; $i <= $questions; $i++) {
            $question = Question::create([
                'assessment_id' => $assessment->id,
                'prompt' => 'سؤال '.$i,
                'position' => $i,
            ]);
            foreach ([1, 2, 3] as $position) {
                Option::create([
                    'question_id' => $question->id,
                    'label' => 'خيار '.$position.' للسؤال '.$i,
                    'position' => $position,
                    'is_correct' => $position === 1,
                ]);
            }
        }

        return $assessment->load('questions.options');
    }

    private function publishableVersion(): array
    {
        $pathway = $this->pathway();
        $version = $this->version($pathway, 'draft');
        $levels = [];
        foreach ([1, 2, 3] as $position) {
            $level = $this->level($version, $position);
            $levels[] = $level;
            $lesson = $this->lesson($level, 1);
            foreach (['video', 'caption', 'image'] as $index => $kind) {
                LessonMedia::create([
                    'lesson_id' => $lesson->id,
                    'kind' => $kind,
                    'storage_key' => 'https://example.test/'.$kind.'.'.($kind === 'video' ? 'mp4' : 'txt'),
                    'duration_seconds' => $kind === 'video' ? 60 : null,
                    'alt_text' => $kind,
                    'position' => $index + 1,
                ]);
            }
            Challenge::create([
                'lesson_id' => $lesson->id,
                'kind' => 'predict',
                'prompt' => 'ما الناتج؟',
                'hint' => 'فكر',
                'config' => ['code' => 'print(5)', 'language' => 'python', 'options' => [
                    ['id' => 'o1', 'text' => '5'], ['id' => 'o2', 'text' => '6'],
                ]],
                'grading_key' => ['option_id' => 'o1'],
            ]);
            $this->assessment($version, $level, 'level_end', 5);
        }
        $placement = $this->assessment($version, null, 'placement', 9);

        return [$pathway, $version, $levels, $placement];
    }

    public function test_reverb_package_config_and_broadcast_auth_with_complete_keys(): void
    {
        $this->assertFileExists(base_path('config/reverb.php'));
        $this->assertStringContainsString('"name": "laravel/reverb"', file_get_contents(base_path('composer.lock')));
        $this->assertSame('^1.15', json_decode(file_get_contents(base_path('composer.json')), true)['require']['laravel/reverb']);

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => '123456',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 8080,
            'broadcasting.connections.reverb.options.scheme' => 'http',
        ]);
        $user = User::factory()->parent()->create();
        // القنوات سُجلت عند الإقلاع على السائق الافتراضي (log)؛ بعد
        // التبديل لـ Reverb نعيد تسجيلها عليه كما يحدث عند إقلاع حقيقي.
        Broadcast::setDefaultDriver('reverb');
        require base_path('routes/channels.php');

        $this->actingAs($user)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'presence-App.Models.User.'.$user->id,
        ])->assertOk()->assertJsonStructure(['auth', 'channel_data']);
    }

    public function test_incomplete_reverb_config_falls_back_to_null_with_warning(): void
    {
        Log::spy();
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => null,
            'broadcasting.connections.reverb.secret' => null,
            'broadcasting.connections.reverb.app_id' => null,
        ]);

        (new AppServiceProvider(app()))->boot();

        $this->assertSame('null', config('broadcasting.default'));
        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message) => str_contains($message, 'falling back to null (silent) broadcasting'))
            ->once();
    }

    public function test_safe_notifier_swallows_delivery_failure_and_logs_warning(): void
    {
        Log::spy();
        $notifiable = new class
        {
            public int $id = 42;

            public function notify(Notification $notification): void
            {
                throw new RuntimeException('broadcast down');
            }
        };
        $notification = new class extends Notification {};

        $this->assertFalse(SafeNotifier::notify($notifiable, $notification, 'unit-context'));
        Log::shouldHaveReceived('warning')
            ->with('Notification delivery failed', \Mockery::on(
                fn ($context) => $context['context'] === 'unit-context'
                    && $context['user_id'] === 42
                    && $context['exception'] === \RuntimeException::class
                    && ! isset($context['error'])
            ))->once();
    }

    public function test_request_logger_redacts_reset_token_and_long_secret_segments(): void
    {
        $token = Str::random(64);
        $request = Request::create('https://kodi.test/reset-password/'.$token.'?email=a@b.test');

        $url = RequestLoggerMiddleware::redactedUrl($request);

        $this->assertStringNotContainsString($token, $url);
        $this->assertStringContainsString('/reset-password/[redacted]', $url);
        $this->assertStringNotContainsString('a@b.test', $url);
    }

    public function test_archived_lesson_challenge_and_media_pages_do_not_break(): void
    {
        $admin = $this->admin();
        $version = $this->version($this->pathway());
        $lesson = $this->lesson($this->level($version));
        $challenge = Challenge::create([
            'lesson_id' => $lesson->id, 'kind' => 'predict', 'prompt' => 'سؤال',
            'config' => ['code' => 'print(1)', 'language' => 'python', 'options' => [
                ['id' => 'o1', 'text' => '1'], ['id' => 'o2', 'text' => '2'],
            ]],
            'grading_key' => ['option_id' => 'o1'],
        ]);
        $media = LessonMedia::create([
            'lesson_id' => $lesson->id, 'kind' => 'image',
            'storage_key' => 'https://example.test/image.png', 'alt_text' => 'صورة', 'position' => 1,
        ]);
        $lesson->delete();

        $this->assertTrue($challenge->fresh()->lesson->trashed());
        $this->actingAs($admin)->get(route('admin.challenges.index'))->assertOk()->assertSee('درس مؤرشف');
        $this->actingAs($admin)->get(route('admin.challenges.show', $challenge))->assertOk()->assertSee('درس مؤرشف');
        $this->actingAs($admin)->get(route('admin.challenges.edit', $challenge))->assertOk()->assertSee('الدرس الحالي — مؤرشف');

        $child = $this->child();
        $this->actingAs($child->user)->get(route('media.show', $media))->assertForbidden();
        $this->actingAs($admin)->get(route('media.show', $media))->assertRedirect('https://example.test/image.png');
    }

    public function test_challenge_creation_on_archived_lesson_is_validation_error(): void
    {
        $version = $this->version($this->pathway());
        $lesson = $this->lesson($this->level($version));
        $lesson->delete();

        $this->actingAs($this->admin())->post(route('admin.challenges.store'), [
            'lesson_id' => $lesson->id,
            'kind' => 'predict',
            'prompt' => 'سؤال',
            'config' => json_encode(['code' => 'print(1)', 'language' => 'python', 'options' => [
                ['id' => 'o1', 'text' => '1'], ['id' => 'o2', 'text' => '2'],
            ]]),
            'grading_key' => json_encode(['option_id' => 'o1']),
        ])->assertSessionHasErrors('lesson_id');
        $this->assertDatabaseCount('challenges', 0);
    }

    public function test_archived_lesson_position_message_and_cascading_deletes(): void
    {
        $admin = $this->admin();

        // Position occupied by archived lesson -> Arabic validation.
        $version = $this->version($this->pathway());
        $level = $this->level($version);
        $lesson = $this->lesson($level, 1);
        Challenge::create([
            'lesson_id' => $lesson->id, 'kind' => 'predict', 'prompt' => 'س',
            'config' => ['code' => 'print(1)', 'language' => 'python', 'options' => [
                ['id' => 'o1', 'text' => '1'], ['id' => 'o2', 'text' => '2'],
            ]],
            'grading_key' => ['option_id' => 'o1'],
        ]);
        LessonMedia::create(['lesson_id' => $lesson->id, 'kind' => 'image', 'storage_key' => 'x.png', 'position' => 1]);
        $lesson->delete();

        $response = $this->actingAs($admin)->post(route('admin.lessons.store'), [
            'level_id' => $level->id, 'title' => 'جديد', 'body' => 'نص',
            'code_language' => 'python', 'reward_xp' => 10, 'position' => 1,
        ]);
        $response->assertSessionHasErrors('position');
        $this->assertStringContainsString('مؤرشف', session('errors')->first('position'));

        // Level deletion cascades through archived lesson + challenge + media.
        $this->actingAs($admin)->delete(route('admin.levels.destroy', $level))->assertRedirect();
        $this->assertDatabaseMissing('levels', ['id' => $level->id]);
        $this->assertSame(0, Lesson::withTrashed()->count());
        $this->assertDatabaseCount('challenges', 0);
        $this->assertDatabaseCount('lesson_media', 0);

        // Version deletion with archived lesson.
        $level2 = $this->level($version, 2);
        $lesson2 = $this->lesson($level2, 1);
        $lesson2->delete();
        $this->actingAs($admin)->delete(route('admin.pathways.versions.destroy', [$version->pathway, $version]))
            ->assertRedirect();
        $this->assertDatabaseMissing('path_versions', ['id' => $version->id]);
        $this->assertSame(0, Lesson::withTrashed()->count());

        // Pathway deletion with archived lesson.
        $pathway2 = $this->pathway('7-9', 'masar-7-9');
        $version2 = $this->version($pathway2);
        $lesson3 = $this->lesson($this->level($version2), 1);
        $lesson3->delete();
        $this->actingAs($admin)->delete(route('admin.pathways.destroy', $pathway2))->assertRedirect();
        $this->assertDatabaseMissing('pathways', ['id' => $pathway2->id]);
        $this->assertSame(0, Lesson::withTrashed()->count());
    }

    public function test_version_with_archived_lesson_activity_cannot_be_deleted_and_publish_is_blocked(): void
    {
        [$pathway, $version, $levels] = $this->publishableVersion();
        $lesson = $levels[0]->lessons()->firstOrFail();
        $lesson->delete();

        $response = $this->actingAs($this->admin())
            ->post(route('admin.pathways.versions.publish', [$pathway, $version]));
        $response->assertSessionHasErrors('publish');
        $this->assertStringContainsString(
            'درس مؤرشف',
            implode(' ', session('errors')->get('publish'))
        );
        $this->assertSame('draft', $version->fresh()->status);

        $child = $this->child();
        $enrollment = Enrollment::create([
            'child_id' => $child->id, 'path_version_id' => $version->id, 'xp_total' => 0,
        ]);
        LessonProgress::create([
            'enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id, 'read_at' => now(),
        ]);
        // 422 في لوحة المدير تُعرض رسالة عربية مع إعادة توجيه (معالج الاستثناءات).
        $this->actingAs($this->admin())
            ->delete(route('admin.pathways.versions.destroy', [$pathway, $version]))
            ->assertRedirect()->assertSessionHas('error');
        $this->assertDatabaseHas('path_versions', ['id' => $version->id]);
    }

    public function test_quiz_duplicates_string_question_and_create_form_nine_blocks(): void
    {
        $admin = $this->admin();
        $version = $this->version($this->pathway());
        $level = $this->level($version);
        $this->assessment($version, null, 'placement', 9);
        $this->assessment($version, $level, 'level_end', 5);
        $questions = collect(range(1, 9))->map(fn ($i) => [
            'prompt' => 'سؤال '.$i, 'options' => ['أ', 'ب', 'ج'], 'correct' => 0,
        ])->all();

        $this->actingAs($admin)->post(route('admin.quizzes.store'), [
            'path_version_id' => $version->id, 'level_id' => null, 'kind' => 'placement',
            'pass_percent' => null, 'questions' => $questions,
        ])->assertSessionHasErrors('kind');

        $this->actingAs($admin)->post(route('admin.quizzes.store'), [
            'path_version_id' => $version->id, 'level_id' => $level->id, 'kind' => 'level_end',
            'pass_percent' => 80, 'questions' => array_slice($questions, 0, 5),
        ])->assertSessionHasErrors('kind');

        $this->actingAs($admin)->post(route('admin.quizzes.store'), [
            'path_version_id' => $version->id, 'level_id' => null, 'kind' => 'placement',
            'questions' => ['نص بدل مصفوفة'],
        ])->assertSessionHasErrors('questions.0');

        $html = $this->actingAs($admin)->get(route('admin.quizzes.create'))->assertOk()->getContent();
        $this->assertSame(9, substr_count($html, 'data-question-index='));
        $this->assertStringContainsString('اختبار تحديد المستوى يحتاج 9 أسئلة', $html);
    }

    public function test_incomplete_assessment_answers_keep_selection_and_score_uses_floor(): void
    {
        $version = $this->version($this->pathway(), 'published');
        foreach ([1, 2, 3] as $position) {
            $this->level($version, $position);
        }
        $placement = $this->assessment($version, null, 'placement', 9);
        $child = $this->child();
        Enrollment::create(['child_id' => $child->id, 'path_version_id' => $version->id, 'xp_total' => 0]);
        $first = $placement->questions[0];
        $chosen = $first->options->firstWhere('is_correct', true);

        $response = $this->actingAs($child->user)
            ->from(route('learn.assessments.show', $placement))
            ->followingRedirects()
            ->post(route('learn.assessments.attempts.store', $placement), [
                'request_key' => (string) Str::uuid(),
                'answers' => [$first->id => \App\Support\AssessmentOptionToken::for($placement->id, $first->id, $chosen->id)],
            ]);
        $response->assertOk()->assertSee('لم يُرسل الاختبار بعد');
        $this->assertMatchesRegularExpression(
            '/value="'.\App\Support\AssessmentOptionToken::for($placement->id, $first->id, $chosen->id).'"[^>]*checked/',
            $response->getContent()
        );

        $answers = [];
        foreach ($placement->questions as $index => $question) {
            $answers[$question->id] = \App\Support\AssessmentOptionToken::for($placement->id, $question->id, $question->options->firstWhere('is_correct', $index < 4)->id);
        }
        $this->actingAs($child->user)->post(route('learn.assessments.attempts.store', $placement), [
            'request_key' => (string) Str::uuid(), 'answers' => $answers,
        ])->assertRedirect()->assertSessionHas('assessment_result.score_percent', 44);
    }

    public function test_publish_enrolls_existing_children_and_lazy_enrollment_heals_dashboard_and_assessment(): void
    {
        [$pathway, $version, $levels, $placement] = $this->publishableVersion();
        $waiting = $this->child();

        $this->actingAs($this->admin())
            ->post(route('admin.pathways.versions.publish', [$pathway, $version]))
            ->assertRedirect();
        $this->assertDatabaseHas('enrollments', [
            'child_id' => $waiting->id, 'path_version_id' => $version->id,
        ]);

        // Child created after publish but somehow without enrollment: lazy heal.
        $late = $this->child();
        $this->actingAs($late->user)->get(route('learn.dashboard'))->assertOk();
        $this->assertDatabaseHas('enrollments', ['child_id' => $late->id]);

        $another = $this->child();
        $this->actingAs($another->user)->get(route('learn.assessments.show', $placement))->assertOk();
        $this->assertDatabaseHas('enrollments', ['child_id' => $another->id]);
    }

    public function test_assessment_without_published_pathway_redirects_to_waiting_dashboard(): void
    {
        $version = $this->version($this->pathway(), 'draft');
        $placement = $this->assessment($version, null, 'placement', 9);
        $child = $this->child();

        $this->actingAs($child->user)->get(route('learn.assessments.show', $placement))
            ->assertRedirect(route('learn.dashboard'))
            ->assertSessionHas('status', 'مسارك التعليمي لم يُنشر بعد؛ ستظهر لك الدروس والاختبارات فور نشره.');
    }

    public function test_maze_renders_grid_start_goal_and_real_max_steps(): void
    {
        $version = $this->version($this->pathway(), 'published');
        $level = $this->level($version);
        $lesson = $this->lesson($level, 1);
        Challenge::create([
            'lesson_id' => $lesson->id, 'kind' => 'maze', 'prompt' => 'صل للهدف',
            'config' => [
                'grid' => [[0, 0, 1], [1, 0, 0], [0, 0, 0]],
                'start' => [0, 0], 'goal' => [2, 2],
                'commands' => ['up', 'down', 'left', 'right'],
            ],
            'grading_key' => ['max_steps' => 4],
        ]);
        $child = $this->child();
        Enrollment::create([
            'child_id' => $child->id, 'path_version_id' => $version->id,
            'start_level_id' => $level->id, 'xp_total' => 0,
        ]);

        $html = $this->actingAs($child->user)->get(route('learn.lessons.show', $lesson))
            ->assertOk()->getContent();
        $this->assertSame(4, substr_count($html, 'name="commands[]"'));
        $this->assertStringContainsString('خريطة المتاهة', $html);
        $this->assertStringContainsString('🤖', $html);
        $this->assertStringContainsString('🏁', $html);
        $this->assertStringContainsString('ما يصل إلى 4 خطوات', $html);
        $this->assertStringNotContainsString('ما يصل إلى 12 خطوات', $html);
    }

    public function test_option_shuffle_is_stable_varied_and_grading_still_by_id(): void
    {
        $version = $this->version($this->pathway(), 'published');
        foreach ([1, 2, 3] as $position) {
            $this->level($version, $position);
        }
        $placement = $this->assessment($version, null, 'placement', 9);
        $child = $this->child();
        Enrollment::create(['child_id' => $child->id, 'path_version_id' => $version->id, 'xp_total' => 0]);

        $first = $this->actingAs($child->user)->get(route('learn.assessments.show', $placement))->assertOk()->getContent();
        $second = $this->actingAs($child->user)->get(route('learn.assessments.show', $placement))->assertOk()->getContent();
        preg_match_all('/name="answers\[\d+\]" value="(\d+)"/', $first, $a);
        preg_match_all('/name="answers\[\d+\]" value="(\d+)"/', $second, $b);
        $this->assertSame($a[1], $b[1], 'shuffle must be stable across reloads');

        $correctIds = $placement->questions->map(
            fn ($q) => \App\Support\AssessmentOptionToken::for($placement->id, $q->id, $q->options->firstWhere('is_correct', true)->id)
        )->all();
        $firstPositions = 0;
        foreach (array_chunk($a[1], 3) as $index => $chunk) {
            if ($chunk[0] === $correctIds[$index]) {
                $firstPositions++;
            }
        }
        $this->assertLessThan(9, $firstPositions, 'correct answer must not always be first');

        $answers = [];
        foreach ($placement->questions as $question) {
            $answers[$question->id] = \App\Support\AssessmentOptionToken::for($placement->id, $question->id, $question->options->firstWhere('is_correct', true)->id);
        }
        $this->actingAs($child->user)->post(route('learn.assessments.attempts.store', $placement), [
            'request_key' => (string) Str::uuid(), 'answers' => $answers,
        ])->assertSessionHas('assessment_result.score_percent', 100);
    }

    public function test_slug_format_and_published_slug_change_blocked_but_draft_allowed(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.pathways.store'), [
            'age_group' => '7-9', 'title' => 'مسار', 'slug' => 'Bad Slug!',
        ])->assertSessionHasErrors('slug');

        $pathway = $this->pathway('7-9', 'masar-7-9');
        $this->version($pathway, 'draft');
        $this->actingAs($admin)->put(route('admin.pathways.update', $pathway), [
            'age_group' => '7-9', 'title' => 'مسار', 'slug' => 'masar-new',
        ])->assertRedirect();
        $this->assertSame('masar-new', $pathway->fresh()->slug);

        $pathway->versions()->update(['status' => 'published', 'published_at' => now()]);
        $this->actingAs($admin)->put(route('admin.pathways.update', $pathway), [
            'age_group' => '7-9', 'title' => 'مسار', 'slug' => 'masar-other',
        ])->assertRedirect()->assertSessionHasErrors('slug');
        $this->assertSame('masar-new', $pathway->fresh()->slug);
    }

    public function test_avatar_upload_display_authorization_rejection_and_orphan_cleanup(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $parent = User::factory()->parent()->create();
        $otherParent = User::factory()->parent()->create();

        $this->actingAs($parent)->post(route('parent.children.store'), [
            'display_name' => 'بطل', 'age_group' => '10-12', 'avatar' => 'avatar-2.png',
            'avatar_file' => UploadedFile::fake()->image('me.png', 64, 64),
        ])->assertRedirect();
        $child = Child::firstOrFail();
        $this->assertTrue($child->hasUploadedAvatar());
        Storage::disk('local')->assertExists($child->avatar);
        Storage::disk('public')->assertMissing($child->avatar);
        $this->assertStringContainsString('/children/'.$child->id.'/avatar', $child->avatarUrl());

        $this->actingAs($parent)->get(route('children.avatar', $child))
            ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($child->user)->get(route('children.avatar', $child))->assertOk();
        $this->actingAs($otherParent)->get(route('children.avatar', $child))->assertNotFound();
        $this->actingAs($parent)->get(route('parent.children.show', $child))
            ->assertOk()->assertSee('/children/'.$child->id.'/avatar', false);
        $this->actingAs($parent)->get(route('parent.dashboard'))
            ->assertOk()->assertSee('/children/'.$child->id.'/avatar', false);

        // Traversal / external URL in the preset field is rejected.
        foreach (['../../secret.png', 'https://evil.test/x.png', 'avatar-99.png'] as $bad) {
            $this->actingAs($parent)->put(route('parent.children.update', $child), [
                'display_name' => 'بطل', 'age_group' => '10-12', 'avatar' => $bad,
            ])->assertSessionHasErrors('avatar');
        }

        // Replacing upload with a preset deletes the orphan and notifies with URL.
        $oldPath = $child->avatar;
        $this->actingAs($parent)->put(route('parent.children.update', $child), [
            'display_name' => 'بطل', 'age_group' => '10-12', 'avatar' => 'avatar-3.png',
        ])->assertRedirect();
        Storage::disk('local')->assertMissing($oldPath);
        $this->assertSame('avatar-3.png', $child->fresh()->avatar);
        $note = $parent->fresh()->notifications()
            ->where('type', AvatarUpdatedNotification::class)->firstOrFail();
        $this->assertSame(route('parent.children.show', $child), $note->data['url']);

        // Legacy invalid values fall back to an existing default image.
        $child->forceFill(['avatar' => '../../etc/passwd'])->save();
        $this->assertStringEndsWith('/images/avatar-1.png', $child->fresh()->avatarUrl());
        foreach (Child::PRESET_AVATARS as $preset) {
            $this->assertFileExists(public_path('images/'.$preset));
        }
    }
}
