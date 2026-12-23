<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesUniqueConstraintViolations;
use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Level;
use App\Models\Option;
use App\Models\PathVersion;
use App\Models\Question;
use App\Services\CurriculumVersionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class QuizController extends Controller
{
    use HandlesUniqueConstraintViolations;

    public function index(): View
    {
        $quizzes = Assessment::with(['pathVersion.pathway', 'level'])
            ->withCount('questions')
            ->orderByDesc('id')
            ->paginate(20);

        return view('admin.quizzes.index', compact('quizzes'));
    }

    public function create(Request $request): View
    {
        $selectedVersionId = is_scalar($request->query('path_version_id')) ? (int) $request->query('path_version_id') : null;
        $versions = PathVersion::with('pathway')->where('status', 'draft')->orderBy('pathway_id')->orderByDesc('version_no')->get();
        $levels = Level::with('pathVersion.pathway')
            ->whereHas('pathVersion', fn ($query) => $query->where('status', 'draft'))
            ->orderBy('path_version_id')
            ->orderBy('position')
            ->get();

        return view('admin.quizzes.create', compact('versions', 'levels', 'selectedVersionId'));
    }

    public function store(Request $request, CurriculumVersionGuard $versionGuard): RedirectResponse
    {
        $data = $this->validatedData($request);
        $quiz = $this->guardUnique(fn () => DB::transaction(function () use ($data, $versionGuard) {
            $level = $data['level_id'] ? Level::query()->findOrFail($data['level_id']) : null;
            $lockedVersionIds = array_filter([
                $data['path_version_id'],
                $level?->path_version_id,
            ]);
            $versionGuard->lockDraftVersions($lockedVersionIds);
            if ($level) {
                $level = Level::query()->whereKey($level->id)->lockForUpdate()->firstOrFail();
            }

            abort_unless(
                ! $level || (int) $level->path_version_id === (int) $data['path_version_id'],
                422,
                'يجب أن يتبع المستوى إصدار الاختبار المحدد.',
            );

            $questions = $data['questions'];
            unset($data['questions']);

            $quiz = Assessment::create($data);
            $this->saveQuestions($quiz, $questions);

            return $quiz;
        }), 'kind', 'يوجد اختبار من هذا النوع لهذا الإصدار أو المستوى أصلًا؛ حدّث الصفحة وأعد المحاولة.');

        return redirect()->route('admin.quizzes.show', $quiz)->with('status', 'تم حفظ الاختبار بنجاح.');
    }

    public function show(Assessment $quiz): View
    {
        $quiz->load(['pathVersion.pathway', 'level', 'questions.options']);

        return view('admin.quizzes.show', compact('quiz'));
    }

    public function edit(Assessment $quiz): View
    {
        abort_if($quiz->pathVersion->status !== 'draft', 422, 'لا يمكن تعديل اختبار تابع لإصدار منشور أو مؤرشف.');
        abort_if($quiz->attempts()->exists(), 422, 'لا يمكن تعديل اختبار له محاولات مسجلة.');
        $quiz->load('questions.options');
        $versions = PathVersion::with('pathway')->where('status', 'draft')->orderBy('pathway_id')->orderByDesc('version_no')->get();
        $levels = Level::with('pathVersion.pathway')
            ->whereHas('pathVersion', fn ($query) => $query->where('status', 'draft'))
            ->orderBy('path_version_id')
            ->orderBy('position')
            ->get();
        // questions قياسية في الإدخال القديم (questions=x) كانت
        // تكسر count() بـ500؛ لا تُقبل إلا مصفوفة، وبسقف التحقق
        // نفسه (50) حتى لا يُرسم نموذج بلا حد من جلسة مشوَّهة.
        $oldQuestions = old('questions');
        $questions = is_array($oldQuestions)
            ? array_slice($oldQuestions, 0, 50)
            : $quiz->questions->map(fn ($question) => [
                'prompt' => $question->prompt,
                'options' => $question->options->pluck('label')->all(),
                'correct' => $question->options->search(fn ($option) => $option->is_correct),
            ])->all();
        // دائمًا 9 كتل: تغيير النوع في صفحة التعديل يبدّل الظاهر منها بالجافاسكربت.
        // العدد الموجود فعليًا قبل الحشو يمر للعرض حتى لا تظهر
        // كتل الحشو الفارغة في اختبار نهاية مستوى من 5 أسئلة.
        $existingCount = count($questions);
        $targetCount = max($existingCount, 9);
        while (count($questions) < $targetCount) {
            $questions[] = [];
        }

        return view('admin.quizzes.edit', compact('quiz', 'versions', 'levels', 'questions', 'existingCount'));
    }

    public function update(Request $request, Assessment $quiz, CurriculumVersionGuard $versionGuard): RedirectResponse
    {
        abort_if($quiz->attempts()->exists(), 422, 'لا يمكن تعديل اختبار له محاولات مسجلة.');
        $data = $this->validatedData($request, $quiz);

        $this->guardUnique(fn () => DB::transaction(function () use ($data, $quiz, $versionGuard) {
            $currentQuiz = Assessment::query()->whereKey($quiz->id)->firstOrFail();
            $level = $data['level_id'] ? Level::query()->findOrFail($data['level_id']) : null;
            $lockedVersionIds = array_filter([
                $currentQuiz->path_version_id,
                $data['path_version_id'],
                $level?->path_version_id,
            ]);
            $versionGuard->lockDraftVersions($lockedVersionIds);
            $currentQuiz = Assessment::query()->whereKey($currentQuiz->id)->lockForUpdate()->firstOrFail();
            if ($level) {
                $level = Level::query()->whereKey($level->id)->lockForUpdate()->firstOrFail();
            }
            abort_unless(
                in_array((int) $currentQuiz->path_version_id, array_map('intval', $lockedVersionIds), true),
                422,
                'تغير موقع الاختبار أثناء الحفظ؛ أعد المحاولة.',
            );
            abort_if(
                $currentQuiz->pathVersion->enrollments()->exists(),
                422,
                'لا يمكن تعديل اختبار من إصدار مرتبط بتسجيل أطفال.',
            );
            abort_unless(
                ! $level || (int) $level->path_version_id === (int) $data['path_version_id'],
                422,
                'يجب أن يتبع المستوى إصدار الاختبار المحدد.',
            );

            $questions = $data['questions'];
            unset($data['questions']);
            $currentQuiz->update($data);

            foreach ($currentQuiz->questions as $question) {
                $question->options()->delete();
                $question->delete();
            }
            $this->saveQuestions($currentQuiz, $questions);
        }), 'kind', 'يوجد اختبار من هذا النوع لهذا الإصدار أو المستوى أصلًا؛ حدّث الصفحة وأعد المحاولة.');

        return redirect()->route('admin.quizzes.show', $quiz)->with('status', 'تم حفظ الاختبار بنجاح.');
    }

    public function destroy(Assessment $quiz, CurriculumVersionGuard $versionGuard): RedirectResponse
    {
        DB::transaction(function () use ($quiz, $versionGuard) {
            $currentQuiz = Assessment::query()->whereKey($quiz->id)->firstOrFail();
            $pathVersionId = $currentQuiz->path_version_id;
            $versionGuard->lockDraftVersions([$pathVersionId]);
            $currentQuiz = Assessment::query()->whereKey($currentQuiz->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                (int) $currentQuiz->path_version_id === (int) $pathVersionId,
                422,
                'تغير موقع الاختبار أثناء الحذف؛ أعد المحاولة.',
            );
            abort_if(
                $currentQuiz->pathVersion->enrollments()->exists(),
                422,
                'لا يمكن حذف اختبار من إصدار مرتبط بتسجيل أطفال.',
            );
            abort_if($currentQuiz->attempts()->exists(), 422, 'لا يمكن حذف اختبار له محاولات مسجلة.');

            foreach ($currentQuiz->questions as $question) {
                $question->options()->delete();
                $question->delete();
            }
            $currentQuiz->delete();
        });

        return redirect()->route('admin.quizzes.index')->with('status', 'تم حذف الاختبار بنجاح.');
    }

    private function validatedData(Request $request, ?Assessment $quiz = null): array
    {
        $data = $request->validate([
            'path_version_id' => ['required', 'integer', 'exists:path_versions,id'],
            'level_id' => ['nullable', 'integer', 'exists:levels,id'],
            'kind' => ['required', Rule::in(['placement', 'level_end'])],
            'pass_percent' => ['nullable', 'integer', 'between:0,100'],
            'questions' => ['required', 'array', 'max:50'],
            // عنصر سؤال كنص/رقم كان يكسر الحلقة بـ 500؛ كل عنصر مصفوفة.
            'questions.*' => ['array'],
            'questions.*.prompt' => ['nullable', 'string', 'max:2000'],
            'questions.*.options' => ['nullable', 'array', 'max:10'],
            'questions.*.options.*' => ['nullable', 'string', 'max:1000'],
            'questions.*.correct' => ['nullable', 'integer', 'min:0', 'max:9'],
        ]);
        $validQuestions = [];
        foreach ($data['questions'] as $question) {
            $prompt = trim((string) ($question['prompt'] ?? ''));
            $options = $question['options'] ?? [];
            $correct = $question['correct'] ?? null;
            $hasOptionText = count(array_filter(
                $options,
                fn ($option) => trim((string) $option) !== '',
            )) > 0;

            if ($prompt === '' && ! $hasOptionText) {
                continue;
            }

            // SRS: خياران على الأقل وإجابة صحيحة واحدة لكل سؤال؛
            // الخيارات الفارغة تُحذف وتُعاد فهرسة الإجابة الصحيحة عليها.
            $filledOptions = [];
            $correctIndex = null;
            foreach (array_values($options) as $index => $label) {
                if (trim((string) $label) === '') {
                    continue;
                }
                if ($correct !== null && $index === (int) $correct) {
                    $correctIndex = count($filledOptions);
                }
                $filledOptions[] = $label;
            }

            $normalized = collect($filledOptions)->map(fn ($label) => preg_replace('/\s+/u', ' ', trim((string) $label)));
            if ($normalized->count() !== $normalized->unique()->count()) {
                throw ValidationException::withMessages([
                    'questions' => 'خيارات السؤال مكررة النص؛ الطفل يرى خيارين متماثلين والتصحيح بالمعرّف.',
                ]);
            }
            if ($prompt === '' || count($filledOptions) < 2 || $correctIndex === null) {
                throw ValidationException::withMessages([
                    'questions' => 'أكمل نص السؤال وخيارين على الأقل وحدد إجابة صحيحة واحدة لكل سؤال.',
                ]);
            }

            $validQuestions[] = [
                'prompt' => $prompt,
                'options' => $filledOptions,
                'correct' => $correctIndex,
            ];
        }

        if ($validQuestions === []) {
            throw ValidationException::withMessages([
                'questions' => 'أدخل سؤالًا واحدًا على الأقل.',
            ]);
        }

        $data['questions'] = $validQuestions;
        $data['level_id'] ??= null;
        if ($data['kind'] === 'placement') {
            $data['pass_percent'] = null; // تحديد المستوى بلا نجاح/رسوب
        }

        if ($data['kind'] === 'placement' && $data['level_id'] !== null) {
            throw ValidationException::withMessages([
                'level_id' => 'اختبار تحديد المستوى يرتبط بالإصدار ولا يرتبط بمستوى معين؛ اترك المستوى فارغًا.',
            ]);
        }

        if ($data['kind'] === 'level_end' && $data['level_id'] === null) {
            throw ValidationException::withMessages([
                'level_id' => 'اختبار نهاية المستوى يتطلب اختيار مستوى.',
            ]);
        }

        if ($data['level_id'] !== null) {
            $level = Level::findOrFail($data['level_id']);
            if ((int) $level->path_version_id !== (int) $data['path_version_id']) {
                throw ValidationException::withMessages([
                    'level_id' => 'يجب أن يتبع المستوى إصدار الاختبار المحدد.',
                ]);
            }
        }

        // اختبار تحديد واحد لكل إصدار ونهاية واحد لكل مستوى (قيود
        // قاعدة البيانات) — نتحقق هنا برسالة عربية بدل خطأ 500.
        $duplicate = Assessment::query()
            ->where('path_version_id', $data['path_version_id'])
            ->where('kind', $data['kind'])
            ->when($data['kind'] === 'level_end', fn ($q) => $q->where('level_id', $data['level_id']))
            ->when($quiz, fn ($q) => $q->whereKeyNot($quiz->id))
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages([
                'kind' => $data['kind'] === 'placement'
                    ? 'يوجد اختبار تحديد مستوى لهذا الإصدار أصلًا؛ عدّل الاختبار الموجود بدل إنشاء آخر.'
                    : 'يوجد اختبار نهاية لهذا المستوى أصلًا؛ عدّل الاختبار الموجود بدل إنشاء آخر.',
            ]);
        }

        return $data;
    }

    private function saveQuestions(Assessment $quiz, array $questions): void
    {
        foreach (array_values($questions) as $index => $questionData) {
            $question = Question::create([
                'assessment_id' => $quiz->id,
                'prompt' => $questionData['prompt'],
                'position' => $index + 1,
            ]);

            foreach (array_values($questionData['options']) as $optionIndex => $label) {
                Option::create([
                    'question_id' => $question->id,
                    'label' => $label,
                    'position' => $optionIndex + 1,
                    'is_correct' => $optionIndex === (int) $questionData['correct'],
                ]);
            }
        }
    }
}
