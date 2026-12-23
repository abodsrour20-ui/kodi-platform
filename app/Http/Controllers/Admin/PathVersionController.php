<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesUniqueConstraintViolations;
use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Lesson;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Services\ChallengeConfigurationValidator;
use App\Services\EnrollmentEnsurer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PathVersionController extends Controller
{
    use HandlesUniqueConstraintViolations;

    public function index(Pathway $pathway): View
    {
        $versions = $pathway->versions()->orderByDesc('version_no')->paginate(20);

        return view('admin.versions.index', compact('pathway', 'versions'));
    }

    public function create(Pathway $pathway): View
    {
        return view('admin.versions.create', compact('pathway'));
    }

    public function store(Request $request, Pathway $pathway): RedirectResponse
    {
        $data = $request->validate([
            'version_no' => ['required', 'integer', 'min:1', 'max:1000', Rule::unique('path_versions')->where('pathway_id', $pathway->id)],
        ]);

        $version = $this->guardUnique(fn () => DB::transaction(function () use ($pathway, $data) {
            $lockedPathway = Pathway::query()->whereKey($pathway->id)->lockForUpdate()->firstOrFail();

            return $lockedPathway->versions()->create([
                'version_no' => $data['version_no'],
                'status' => 'draft',
            ]);
        }), 'version_no', 'يوجد إصدار بهذا الرقم لهذا المسار أصلًا؛ حدّث الصفحة وأعد المحاولة.');

        return redirect()->route('admin.pathways.versions.show', [$pathway, $version])->with('status', 'تم حفظ الإصدار بنجاح.');
    }

    public function show(Pathway $pathway, PathVersion $version): View
    {
        abort_unless($version->pathway_id === $pathway->id, 404);
        $version->load(['levels' => fn ($query) => $query->orderBy('position')]);
        $hasPublishedVersion = $pathway->versions()->where('status', 'published')->exists();

        return view('admin.versions.show', compact('pathway', 'version', 'hasPublishedVersion'));
    }

    public function edit(Pathway $pathway, PathVersion $version): View
    {
        abort_unless($version->pathway_id === $pathway->id, 404);
        abort_if($version->status !== 'draft', 422, 'لا يمكن تعديل بيانات إصدار منشور أو مؤرشف.');

        return view('admin.versions.edit', compact('pathway', 'version'));
    }

    public function update(Request $request, Pathway $pathway, PathVersion $version): RedirectResponse
    {
        abort_unless($version->pathway_id === $pathway->id, 404);
        $data = $request->validate([
            'version_no' => [
                'required',
                'integer',
                'min:1',
                'max:1000',
                Rule::unique('path_versions')->where('pathway_id', $pathway->id)->ignore($version->id),
            ],
        ]);

        $this->guardUnique(fn () => DB::transaction(function () use ($pathway, $version, $data) {
            Pathway::query()->whereKey($pathway->id)->lockForUpdate()->firstOrFail();
            $lockedVersion = PathVersion::query()->whereKey($version->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedVersion->pathway_id === $pathway->id, 404);
            abort_if($lockedVersion->status !== 'draft', 422, 'لا يمكن تعديل بيانات إصدار منشور أو مؤرشف.');
            $lockedVersion->update($data);
        }), 'version_no', 'يوجد إصدار بهذا الرقم لهذا المسار أصلًا؛ حدّث الصفحة وأعد المحاولة.');

        return redirect()->route('admin.pathways.versions.show', [$pathway, $version])->with('status', 'تم حفظ الإصدار بنجاح.');
    }

    public function publish(
        Pathway $pathway,
        PathVersion $version,
        ChallengeConfigurationValidator $challengeValidator,
    ): RedirectResponse {
        abort_unless($version->pathway_id === $pathway->id, 404);

        $archivedPrevious = false;
        DB::transaction(function () use ($pathway, $version, $challengeValidator, &$archivedPrevious) {
            Pathway::query()->whereKey($pathway->id)->lockForUpdate()->firstOrFail();
            $lockedVersions = PathVersion::query()
                ->where('pathway_id', $pathway->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $lockedVersion = $lockedVersions->firstWhere('id', $version->id);

            abort_unless($lockedVersion, 404);
            abort_if($lockedVersion->status !== 'draft', 422, 'يمكن نشر المسودة فقط، ولا يمكن إعادة نشر إصدار مؤرشف.');

            $errors = $this->publicationErrors($lockedVersion, $challengeValidator);
            if ($errors !== []) {
                throw ValidationException::withMessages(['publish' => $errors]);
            }

            $lockedVersions
                ->where('status', 'published')
                ->each(function (PathVersion $publishedVersion) use (&$archivedPrevious) {
                    $publishedVersion->update(['status' => 'archived']);
                    $archivedPrevious = true;
                });

            $lockedVersion->update([
                'status' => 'published',
                'published_at' => now(),
            ]);
        });

        // أطفال الفئة الذين أُنشئوا قبل النشر كانوا عالقين بلا تسجيل؛
        // ننشئ تسجيلاتهم الآن (الموجود لا يُلمس).
        EnrollmentEnsurer::ensureForPublishedVersion($version->fresh('pathway'));

        return redirect()
            ->route('admin.pathways.versions.show', [$pathway, $version])
            ->with('status', $archivedPrevious ? 'تم نشر الإصدار بنجاح، وأُرشف الإصدار المنشور السابق.' : 'تم نشر الإصدار بنجاح.');
    }

    public function destroy(Pathway $pathway, PathVersion $version): RedirectResponse
    {
        abort_unless($version->pathway_id === $pathway->id, 404);
        abort_if($version->status !== 'draft', 422, 'لا يمكن حذف إصدار منشور أو مؤرشف.');

        DB::transaction(function () use ($pathway, $version) {
            Pathway::query()->whereKey($pathway->id)->lockForUpdate()->firstOrFail();
            $lockedVersion = PathVersion::query()->whereKey($version->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedVersion->pathway_id === $pathway->id, 404);
            abort_if($lockedVersion->status !== 'draft', 422, 'لا يمكن حذف إصدار منشور أو مؤرشف.');
            abort_if($this->hasRecordedActivity($lockedVersion), 422, 'لا يمكن حذف إصدار له تسجيلات أو تقدم أو محاولات أطفال.');

            // احترازي: اختبار مستوى نُقل مستواه لإصدار آخر قد يبقى
            // مشيرًا لهذا الإصدار أو لمستوياته؛ نحذف بالارتباطين معًا
            // حتى لا ينكسر حذف الإصدار بمفتاح FK.
            $orphanAssessments = Assessment::query()
                ->where('path_version_id', $lockedVersion->id)
                ->orWhereIn('level_id', $lockedVersion->levels()->pluck('id'))
                ->get();
            foreach ($orphanAssessments as $assessment) {
                foreach ($assessment->questions as $question) {
                    $question->options()->delete();
                    $question->delete();
                }
                $assessment->delete();
            }
            foreach ($lockedVersion->levels as $level) {
                foreach ($level->lessonsWithTrashed()->get() as $lesson) {
                    $lesson->media()->delete();
                    $lesson->challenge()->delete();
                    // forceDelete: a soft-deleted lesson still references level_id,
                    // so a plain delete() would break the FK when the level is removed.
                    $lesson->forceDelete();
                }
                $level->delete();
            }
            $lockedVersion->delete();
        });

        return redirect()->route('admin.pathways.show', $pathway)
            ->with('status', 'تم حذف مسودة الإصدار ومحتواها بنجاح.');
    }

    private function publicationErrors(
        PathVersion $version,
        ChallengeConfigurationValidator $challengeValidator,
    ): array {
        $errors = [];
        $levels = $version->levels()->orderBy('position')->get();

        // درس مؤرشف داخل إصدار يُنشر يعلق للأبد (لا استعادة ولا حذف
        // نهائي بعد النشر) ويترك فجوة في التسلسل؛ امنع النشر حتى
        // يُستعاد الدرس أو يُحذف نهائيًا من الأرشيف.
        $trashedCount = Lesson::onlyTrashed()
            ->whereIn('level_id', $levels->pluck('id'))
            ->count();
        if ($trashedCount > 0) {
            $errors[] = 'يوجد درس مؤرشف داخل هذا الإصدار؛ استعده من أرشيف الدروس أو احذفه نهائيًا قبل النشر.';
        }

        if ($levels->count() !== 3 || $levels->pluck('position')->all() !== [1, 2, 3]) {
            $errors[] = 'يجب إنشاء ثلاثة مستويات فقط بترتيب 1 ثم 2 ثم 3.';
        }

        foreach ($levels as $level) {
            $lessons = $level->lessons()->with(['media', 'challenge'])->orderBy('position')->get();
            if ($lessons->isEmpty()) {
                $errors[] = "المستوى «{$level->title}» يجب أن يحتوي على درس واحد على الأقل.";

                continue;
            }

            foreach ($lessons as $lesson) {
                if (trim($lesson->title) === '' || trim($lesson->body) === '') {
                    $errors[] = "الدرس «{$lesson->title}» يحتاج إلى عنوان ومحتوى تعليمي.";
                }

                $mediaKinds = $lesson->media
                    ->filter(fn ($media) => trim((string) $media->storage_key) !== '')
                    ->pluck('kind')
                    ->unique()
                    ->all();
                foreach (['video', 'caption', 'image'] as $requiredKind) {
                    if (! in_array($requiredKind, $mediaKinds, true)) {
                        $errors[] = "الدرس «{$lesson->title}» يحتاج إلى وسيط من نوع {$this->mediaLabel($requiredKind)}.";
                    }
                }
                if ($lesson->media->where('kind', 'video')->where('duration_seconds', '>', 0)->isEmpty()) {
                    $errors[] = "يجب تحديد مدة صحيحة لفيديو الدرس «{$lesson->title}».";
                }

                if (! $lesson->challenge) {
                    $errors[] = "الدرس «{$lesson->title}» يحتاج إلى تحدٍ مكتمل وصالح.";
                } else {
                    foreach ($challengeValidator->errors($lesson->challenge) as $challengeError) {
                        $errors[] = "التحدي في الدرس «{$lesson->title}»: {$challengeError}";
                    }
                }
            }
        }

        $assessments = $version->assessments()->with('questions.options')->get();
        $placementAssessments = $assessments->where('kind', 'placement');
        if ($placementAssessments->count() !== 1) {
            $errors[] = 'يجب أن يحتوي الإصدار على اختبار تحديد مستوى واحد فقط.';
        } else {
            $placement = $placementAssessments->first();
            if ($placement->pass_percent !== null) {
                $errors[] = 'اختبار تحديد المستوى لا نسبة نجاح له؛ أعد حفظه دون نسبة.';
            }
            if ($placement->level_id !== null || $placement->questions->count() !== 9) {
                $errors[] = 'يجب أن يتكون اختبار تحديد المستوى من 9 أسئلة وأن يرتبط بالإصدار دون مستوى محدد.';
            } else {
                $errors = [...$errors, ...$this->questionErrors($placement->questions, 'اختبار تحديد المستوى')];
            }
        }

        foreach ($levels as $level) {
            $levelAssessments = $assessments
                ->where('kind', 'level_end')
                ->where('level_id', $level->id);
            if ($levelAssessments->count() !== 1) {
                $errors[] = "يجب أن يحتوي المستوى «{$level->title}» على اختبار نهاية واحد فقط.";

                continue;
            }

            $assessment = $levelAssessments->first();
            if ($assessment->pass_percent !== 80 || $assessment->questions->count() !== 5) {
                $errors[] = "اختبار نهاية المستوى «{$level->title}» يجب أن يحتوي على 5 أسئلة ونسبة نجاح 80%.";
            } else {
                $errors = [...$errors, ...$this->questionErrors($assessment->questions, "اختبار المستوى «{$level->title}»")];
            }
        }

        if ($assessments->where('kind', 'level_end')->count() !== $levels->count()) {
            $errors[] = 'توجد اختبارات نهاية مستوى غير مرتبطة بأحد مستويات هذا الإصدار.';
        }

        return array_values(array_unique($errors));
    }

    private function questionErrors(Collection $questions, string $assessmentLabel): array
    {
        $errors = [];
        foreach ($questions as $index => $question) {
            $correctCount = $question->options->where('is_correct', true)->count();
            if ($question->options->count() !== 3 || $correctCount !== 1) {
                $errors[] = "{$assessmentLabel}: السؤال ".($index + 1).' يجب أن يحتوي على ثلاثة خيارات وإجابة صحيحة واحدة فقط.';
            }
            $labels = $question->options->map(fn ($option) => preg_replace('/\s+/u', ' ', trim($option->label)));
            if ($labels->count() !== $labels->unique()->count()) {
                $errors[] = "{$assessmentLabel}: السؤال ".($index + 1).' خياراته مكررة النص.';
            }
            if (trim($question->prompt) === '' || $question->options->contains(fn ($option) => trim($option->label) === '')) {
                $errors[] = "{$assessmentLabel}: السؤال ".($index + 1).' أو أحد خياراته فارغ.';
            }
        }

        return $errors;
    }

    private function hasRecordedActivity(PathVersion $version): bool
    {
        return $version->enrollments()->exists()
            || $version->levels()->whereHas('lessonsWithTrashed.progress')->exists()
            || $version->levels()->whereHas('lessonsWithTrashed.challenge.attempts')->exists()
            || $version->assessments()->whereHas('attempts')->exists();
    }

    private function mediaLabel(string $kind): string
    {
        return match ($kind) {
            'video' => 'الفيديو',
            'caption' => 'الترجمة النصية',
            'image' => 'الصورة',
        };
    }
}
