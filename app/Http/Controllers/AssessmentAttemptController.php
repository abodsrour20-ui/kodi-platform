<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentAttempt;
use App\Models\Enrollment;
use App\Models\LessonProgress;
use App\Models\Level;
use App\Services\EnrollmentEnsurer;
use App\Services\GamificationService;
use App\Support\AssessmentOptionToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AssessmentAttemptController extends Controller
{
    public function show(Request $request, Assessment $assessment): View|RedirectResponse
    {
        $enrollment = $this->enrollmentFor($request, $assessment);
        if (! $enrollment) {
            return redirect()->route('learn.dashboard')
                ->with('status', 'مسارك التعليمي لم يُنشر بعد؛ ستظهر لك الدروس والاختبارات فور نشره.');
        }
        $assessment->load(['questions.options']);
        // خلط خيارات مستقر لكل طفل/اختبار/سؤال: الصحيحة لا تكون أول
        // خيار دائمًا، والترتيب ثابت عند إعادة التحميل فلا تضيع إجابة
        // مختارة، والتصحيح بالمعرّف فلا يتأثر.
        foreach ($assessment->questions as $question) {
            $question->setRelation('options', $question->options
                ->sortBy(fn ($option) => hash('sha256', $enrollment->id.':'.$assessment->id.':'.$question->id.':'.$option->id))
                ->values());
        }
        $requestKey = (string) Str::uuid();
        $hasPassed = $assessment->kind === 'level_end'
            && AssessmentAttempt::where('enrollment_id', $enrollment->id)
                ->where('assessment_id', $assessment->id)
                ->where('passed', true)
                ->exists();

        return view('learn.assessments.show', compact('assessment', 'enrollment', 'requestKey', 'hasPassed'));
    }

    public function store(
        Request $request,
        Assessment $assessment,
        GamificationService $gamification,
    ): RedirectResponse {
        $enrollment = $this->enrollmentFor($request, $assessment);
        if (! $enrollment) {
            return redirect()->route('learn.dashboard')
                ->with('status', 'مسارك التعليمي لم يُنشر بعد؛ ستظهر لك الدروس والاختبارات فور نشره.');
        }
        $questions = $assessment->questions()->with('options')->get();

        abort_if($questions->isEmpty(), 422, 'لا يحتوي الاختبار على أسئلة.');

        $rules = [
            'request_key' => ['required', 'string', 'max:100'],
            'answers' => ['required', 'array', 'size:'.$questions->count()],
        ];

        foreach ($questions as $question) {
            $rules['answers.'.$question->id] = ['required', 'string', 'size:64'];
        }

        $data = $request->validate($rules, [
            'answers.required' => 'أجب عن كل الأسئلة قبل إرسال الاختبار؛ توجد أسئلة بلا إجابة.',
            'answers.size' => 'أجب عن كل الأسئلة قبل إرسال الاختبار؛ توجد أسئلة بلا إجابة.',
            'answers.*.required' => 'أجب عن كل الأسئلة قبل إرسال الاختبار؛ توجد أسئلة بلا إجابة.',
            'answers.*.exists' => 'إحدى الإجابات المختارة غير صالحة؛ اختر إجابة من الخيارات المعروضة.',
            'answers.*.string' => 'إحدى الإجابات المختارة غير صالحة؛ اختر إجابة من الخيارات المعروضة.',
            'answers.*.size' => 'إحدى الإجابات المختارة غير صالحة؛ اختر إجابة من الخيارات المعروضة.',
        ]);
        // فك رموز الخيارات خادميًا: أي رمز لا يطابق خيارًا في سؤاله مرفوض.
        $answers = [];
        foreach ($questions as $question) {
            $token = $data['answers'][$question->id] ?? null;
            $optionId = null;
            foreach ($question->options as $option) {
                if (is_string($token) && hash_equals(AssessmentOptionToken::for($assessment->id, $question->id, $option->id), $token)) {
                    $optionId = $option->id;
                    break;
                }
            }
            if ($optionId === null) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'answers' => 'إحدى الإجابات المختارة غير صالحة؛ اختر إجابة من الخيارات المعروضة.',
                ]);
            }
            $answers[] = [(int) $question->id, (int) $optionId];
        }
        usort($answers, fn ($a, $b) => $a[0] <=> $b[0]);

        $result = DB::transaction(function () use (
            $assessment,
            $enrollment,
            $data,
            $answers,
            $questions,
            $gamification,
        ) {
            $lockedEnrollment = Enrollment::whereKey($enrollment->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($lockedEnrollment->path_version_id === $assessment->path_version_id, 403);

            $existingAttempt = AssessmentAttempt::where('enrollment_id', $lockedEnrollment->id)
                ->where('assessment_id', $assessment->id)
                ->where('request_key', $data['request_key'])
                ->with('answers')
                ->first();

            if ($existingAttempt) {
                $savedAnswers = $existingAttempt->answers
                    ->map(fn ($answer) => [(int) $answer->question_id, (int) $answer->option_id])
                    ->sortBy(fn ($answer) => $answer[0])
                    ->values()
                    ->all();

                abort_unless($savedAnswers === $answers, 409, 'مفتاح الطلب مستخدم بإجابات مختلفة.');

                $result = [
                    'score_percent' => $existingAttempt->score_percent,
                    'passed' => $existingAttempt->passed,
                    'replayed' => true,
                ];

                if ($assessment->kind === 'placement') {
                    $correctAnswers = $this->countCorrectAnswers($answers);
                    $startLevel = $this->ensurePlacementStartLevel(
                        $lockedEnrollment,
                        $assessment,
                        $correctAnswers,
                    );
                    $result['start_level_position'] = $startLevel->position;
                    $result['start_level_title'] = $startLevel->title;
                    $result['start_level_unchanged'] = true;
                }

                return [
                    ...$result,
                ];
            }

            $correctAnswers = $this->countCorrectAnswers($answers);

            // SRS: النسبة floor لا round (4/9 = 44% لا 45%).
            $scorePercent = (int) floor($correctAnswers / $questions->count() * 100);
            $attempt = AssessmentAttempt::create([
                'enrollment_id' => $lockedEnrollment->id,
                'assessment_id' => $assessment->id,
                'request_key' => $data['request_key'],
                'score_percent' => $scorePercent,
                'passed' => $assessment->kind === 'placement'
                    ? null
                    : $scorePercent >= ($assessment->pass_percent ?? 80),
            ]);

            foreach ($answers as [$questionId, $optionId]) {
                AssessmentAnswer::create([
                    'attempt_id' => $attempt->id,
                    'question_id' => $questionId,
                    'option_id' => $optionId,
                ]);
            }

            $result = [
                'score_percent' => $attempt->score_percent,
                'passed' => $attempt->passed,
                'replayed' => false,
            ];

            if ($assessment->kind === 'placement') {
                $hadStartLevel = $lockedEnrollment->start_level_id !== null;
                $startLevel = $this->ensurePlacementStartLevel(
                    $lockedEnrollment,
                    $assessment,
                    $correctAnswers,
                );
                $result['start_level_position'] = $startLevel->position;
                $result['start_level_title'] = $startLevel->title;
                $result['start_level_unchanged'] = $hadStartLevel;
            } else {
                $gamification->awardAssessmentPass($lockedEnrollment, $assessment, $attempt);
            }

            $lockedEnrollment->last_activity_at = now();
            $lockedEnrollment->save();

            return $result;
        });

        return redirect()->route('learn.assessments.show', $assessment)
            ->with('assessment_result', $result);
    }

    private function enrollmentFor(Request $request, Assessment $assessment): ?Enrollment
    {
        abort_unless($request->user()->isChild(), 403);
        $child = $request->user()->childProfile;
        abort_unless($child, 403);

        // طفل بلا تسجيل (أُنشئ قبل نشر مساره): إنشاء كسول إن نُشر
        // المسار، وإلا null فيحوّل لصفحة الانتظار برسالة لا 404 خام.
        $enrollment = EnrollmentEnsurer::ensureForChild($child);
        if (! $enrollment) {
            return null;
        }
        abort_unless(
            $enrollment->path_version_id === $assessment->path_version_id
                && in_array($assessment->pathVersion->status, ['published', 'archived'], true),
            403,
        );

        if ($assessment->level_id) {
            abort_unless(
                $assessment->level->path_version_id === $enrollment->path_version_id,
                403,
            );
        }

        if ($assessment->kind === 'placement') {
            abort_unless($assessment->level_id === null, 403);
        }

        if ($assessment->kind === 'level_end') {
            abort_unless(
                $enrollment->start_level_id !== null,
                403,
                'يجب إكمال اختبار تحديد المستوى أولًا.',
            );

            $startLevel = $enrollment->startLevel()->first();
            abort_unless(
                $startLevel
                    && $assessment->level
                    && $assessment->level->position >= $startLevel->position,
                403,
            );

            // FR-12: لا يُفتح اختبار نهاية المستوى قبل إكمال كل دروسه.
            $levelLessonIds = $assessment->level->lessons()->pluck('id');
            $completedCount = LessonProgress::where('enrollment_id', $enrollment->id)
                ->whereIn('lesson_id', $levelLessonIds)
                ->whereNotNull('completed_at')
                ->count();
            abort_unless(
                $levelLessonIds->isNotEmpty() && $completedCount === $levelLessonIds->count(),
                403,
                'يجب إكمال جميع دروس المستوى قبل فتح اختبار نهايته.',
            );
        }

        return $enrollment;
    }

    private function countCorrectAnswers(array $answers): int
    {
        $correctAnswers = 0;

        foreach ($answers as [$questionId, $optionId]) {
            $correctAnswers += DB::table('options')
                ->where('id', $optionId)
                ->where('question_id', $questionId)
                ->where('is_correct', true)
                ->exists() ? 1 : 0;
        }

        return $correctAnswers;
    }

    /**
     * نطاق نتيجة اختبار تحديد المستوى (9 أسئلة) إلى مستوى البداية:
     * 0–3 إجابات صحيحة → المستوى 1، 4–6 → المستوى 2، 7–9 → المستوى 3.
     * دالة خالصة لتُختبر وحدويًا مباشرة.
     */
    public static function placementStartPosition(int $correctAnswers): int
    {
        return match (true) {
            $correctAnswers <= 3 => 1,
            $correctAnswers <= 6 => 2,
            default => 3,
        };
    }

    private function ensurePlacementStartLevel(
        Enrollment $enrollment,
        Assessment $assessment,
        int $correctAnswers,
    ): Level {
        if ($enrollment->start_level_id !== null) {
            return Level::where('path_version_id', $assessment->path_version_id)
                ->whereKey($enrollment->start_level_id)
                ->firstOrFail();
        }

        $position = self::placementStartPosition($correctAnswers);

        // النشر يشترط 3 مستويات، لكن نسخة ناقصة بأي طريق آخر لا يجب
        // أن تُسقط الطفل في 404 وتعلّقه بلا مستوى بداية: نثبّته على
        // أعلى مستوى موجود لا يتجاوز موضعه المحسوب.
        $level = Level::where('path_version_id', $assessment->path_version_id)
            ->where('position', '<=', $position)
            ->orderByDesc('position')
            ->first()
            ?? Level::where('path_version_id', $assessment->path_version_id)
                ->orderBy('position')
                ->firstOrFail();

        $enrollment->start_level_id = $level->id;
        $enrollment->save();

        return $level;
    }
}
