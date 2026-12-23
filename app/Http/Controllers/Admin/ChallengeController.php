<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesUniqueConstraintViolations;
use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Models\Lesson;
use App\Models\Level;
use App\Services\ChallengeConfigurationValidator;
use App\Services\CurriculumVersionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ChallengeController extends Controller
{
    use HandlesUniqueConstraintViolations;

    public function index(): View
    {
        $challenges = Challenge::with('lesson.level.pathVersion.pathway')->orderByDesc('id')->paginate(20);

        return view('admin.challenges.index', compact('challenges'));
    }

    public function create(Request $request): View
    {
        $lessons = Lesson::with(['level.pathVersion.pathway', 'challenge:id,lesson_id'])
            ->whereHas('level.pathVersion', fn ($query) => $query->where('status', 'draft'))
            ->orderBy('level_id')->orderBy('position')
            ->get();
        // lesson_id[]=x في الرابط كان يكسر (string) في العرض بـ500.
        $requestedLessonId = $request->query('lesson_id');
        $selectedLessonId = is_scalar($requestedLessonId) ? (string) $requestedLessonId : null;

        return view('admin.challenges.create', compact('lessons', 'selectedLessonId'));
    }

    public function store(
        Request $request,
        CurriculumVersionGuard $versionGuard,
        ChallengeConfigurationValidator $challengeValidator,
    ): RedirectResponse {
        $data = $this->validatedData($request);
        $candidate = new Challenge($this->decodeJsonFields($data));
        $challengeValidator->validate($candidate);

        $challenge = $this->guardUnique(fn () => DB::transaction(function () use ($data, $versionGuard) {
            $lesson = Lesson::query()->findOrFail($data['lesson_id']);
            $pathVersionId = $lesson->level->path_version_id;
            $versionGuard->lockDraftVersions([$pathVersionId]);
            $lesson = Lesson::query()->whereKey($lesson->id)->lockForUpdate()->firstOrFail();
            $level = Level::query()->whereKey($lesson->level_id)->lockForUpdate()->firstOrFail();
            abort_unless(
                (int) $level->path_version_id === (int) $pathVersionId,
                422,
                'تغير موقع الدرس أثناء الحفظ؛ أعد المحاولة.',
            );

            return Challenge::create($this->decodeJsonFields($data));
        }), 'lesson_id', 'هذا الدرس له تحدٍ أصلًا؛ عدّل التحدي الموجود بدل إنشاء آخر.');

        return redirect()->route('admin.challenges.show', $challenge)->with('status', 'تم حفظ التحدي بنجاح.');
    }

    public function show(Challenge $challenge): View
    {
        $challenge->load('lesson.level.pathVersion.pathway');

        return view('admin.challenges.show', compact('challenge'));
    }

    public function edit(Challenge $challenge): View
    {
        abort_if(
            $challenge->lesson->level->pathVersion->status !== 'draft',
            422,
            'لا يمكن تعديل تحدٍ تابع لإصدار منشور أو مؤرشف.',
        );
        $lessons = Lesson::with(['level.pathVersion.pathway', 'challenge:id,lesson_id'])
            ->whereHas('level.pathVersion', fn ($query) => $query->where('status', 'draft'))
            ->orderBy('level_id')->orderBy('position')
            ->get();
        $configJson = json_encode($challenge->config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $gradingKeyJson = json_encode($challenge->grading_key, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return view('admin.challenges.edit', compact('challenge', 'lessons', 'configJson', 'gradingKeyJson'));
    }

    public function update(
        Request $request,
        Challenge $challenge,
        CurriculumVersionGuard $versionGuard,
        ChallengeConfigurationValidator $challengeValidator,
    ): RedirectResponse {
        $data = $this->validatedData($request, $challenge);
        $candidate = new Challenge($this->decodeJsonFields($data));
        $challengeValidator->validate($candidate);

        $this->guardUnique(fn () => DB::transaction(function () use ($data, $challenge, $versionGuard) {
            $currentChallenge = Challenge::query()->whereKey($challenge->id)->firstOrFail();
            $targetLesson = Lesson::query()->withTrashed()->findOrFail($data['lesson_id']);
            $lockedVersionIds = [
                $currentChallenge->lesson->level->path_version_id,
                $targetLesson->level->path_version_id,
            ];
            $versionGuard->lockDraftVersions($lockedVersionIds);
            $currentChallenge = Challenge::query()->whereKey($currentChallenge->id)->lockForUpdate()->firstOrFail();
            $currentLesson = Lesson::query()->withTrashed()->whereKey($currentChallenge->lesson_id)->lockForUpdate()->firstOrFail();
            $currentLevel = Level::query()->whereKey($currentLesson->level_id)->lockForUpdate()->firstOrFail();
            $targetLesson = Lesson::query()->withTrashed()->whereKey($targetLesson->id)->lockForUpdate()->firstOrFail();
            $targetLevel = Level::query()->whereKey($targetLesson->level_id)->lockForUpdate()->firstOrFail();
            abort_unless(
                in_array((int) $currentLevel->path_version_id, array_map('intval', $lockedVersionIds), true)
                    && in_array((int) $targetLevel->path_version_id, array_map('intval', $lockedVersionIds), true),
                422,
                'تغير موقع التحدي أو الدرس أثناء الحفظ؛ أعد المحاولة.',
            );
            $currentChallenge->update($this->decodeJsonFields($data));
        }), 'lesson_id', 'هذا الدرس له تحدٍ أصلًا؛ عدّل التحدي الموجود بدل إنشاء آخر.');

        return redirect()->route('admin.challenges.show', $challenge)->with('status', 'تم حفظ التحدي بنجاح.');
    }

    public function destroy(Challenge $challenge, CurriculumVersionGuard $versionGuard): RedirectResponse
    {
        DB::transaction(function () use ($challenge, $versionGuard) {
            $currentChallenge = Challenge::query()->whereKey($challenge->id)->firstOrFail();
            $pathVersionId = $currentChallenge->lesson->level->path_version_id;
            $versionGuard->lockDraftVersions([$pathVersionId]);
            $currentChallenge = Challenge::query()->whereKey($currentChallenge->id)->lockForUpdate()->firstOrFail();
            $currentLesson = Lesson::query()->withTrashed()->whereKey($currentChallenge->lesson_id)->lockForUpdate()->firstOrFail();
            $currentLevel = Level::query()->whereKey($currentLesson->level_id)->lockForUpdate()->firstOrFail();
            abort_unless(
                (int) $currentLevel->path_version_id === (int) $pathVersionId,
                422,
                'تغير موقع التحدي أثناء الحذف؛ أعد المحاولة.',
            );
            abort_if($currentChallenge->attempts()->exists(), 422, 'لا يمكن حذف تحدٍ له محاولات مسجلة.');
            $currentChallenge->delete();
        });

        return redirect()->route('admin.challenges.index')->with('status', 'تم حذف التحدي بنجاح.');
    }

    private function validatedData(Request $request, ?Challenge $challenge = null): array
    {
        return $request->validate([
            'lesson_id' => [
                'required',
                'integer',
                // درس مؤرشف لا يقبل تحديًا جديدًا (رسالة تحقق لا 404/500)؛
                // ويُستثنى درس التحدي الحالي نفسه عند التعديل.
                Rule::exists('lessons', 'id')->where(function ($query) use ($challenge) {
                    $query->whereNull('deleted_at');
                    if ($challenge) {
                        $query->orWhere('id', $challenge->lesson_id);
                    }
                }),
                Rule::unique('challenges', 'lesson_id')->ignore($challenge?->id),
            ],
            'kind' => ['required', Rule::in(['ordering', 'maze', 'predict', 'fix'])],
            'prompt' => ['required', 'string', 'max:2000'],
            'hint' => ['nullable', 'string', 'max:2000'],
            'config' => ['required', 'json', 'max:20000'],
            'grading_key' => ['required', 'json', 'max:20000'],
        ], [
            'lesson_id.exists' => 'الدرس المختار غير موجود أو مؤرشف؛ استعد الدرس من الأرشيف أولًا أو اختر درسًا آخر.',
            'lesson_id.unique' => 'هذا الدرس له تحدٍ أصلًا؛ عدّل التحدي الموجود بدل إنشاء آخر.',
        ]);
    }

    private function decodeJsonFields(array $data): array
    {
        $data['config'] = json_decode($data['config'], true, 512, JSON_THROW_ON_ERROR);
        $data['grading_key'] = json_decode($data['grading_key'], true, 512, JSON_THROW_ON_ERROR);

        return $data;
    }
}
