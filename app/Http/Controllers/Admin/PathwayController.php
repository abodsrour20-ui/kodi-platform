<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesUniqueConstraintViolations;
use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Pathway;
use App\Services\CurriculumVersionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PathwayController extends Controller
{
    use HandlesUniqueConstraintViolations;

    public function index(): View
    {
        $pathways = Pathway::withCount('versions')->orderBy('age_group')->paginate(20);

        return view('admin.pathways.index', compact('pathways'));
    }

    public function create(): View
    {
        // مسار واحد لكل فئة عمرية (SRS): إن وُجدت المسارات الثلاثة
        // فإنشاء رابع مستحيل بنيويًا؛ الواجهة تشرح ذلك وتدل على
        // إنشاء إصدار جديد للمسار الموجود بدل نموذج يفشل دائمًا.
        $pathways = Pathway::withCount('versions')->orderBy('age_group')->get();

        return view('admin.pathways.create', [
            'pathways' => $pathways,
            'takenAgeGroups' => $pathways->pluck('age_group')->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'age_group' => ['required', Rule::in(['7-9', '10-12', '13-15']), 'unique:pathways,age_group'],
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:pathways,slug'],
        ], [
            'age_group.unique' => 'يوجد مسار لهذه الفئة العمرية أصلًا؛ أنشئ إصدارًا جديدًا لذلك المسار بدل مسار جديد.',
            'slug.regex' => 'الرابط المختصر يجب أن يكون أحرفًا إنجليزية صغيرة وأرقامًا وشرطات فقط، مثل masar-7-9.',
        ]);

        $pathway = $this->guardUnique(fn () => Pathway::create($data), 'age_group', 'يوجد مسار لهذه الفئة العمرية أصلًا؛ حدّث الصفحة وأعد المحاولة.', ['slug' => ['slug', 'الرابط المختصر مستخدم لمسار آخر أصلًا؛ اختر رابطًا آخر.']]);

        return redirect()->route('admin.pathways.show', $pathway)->with('status', 'تم حفظ المسار بنجاح.');
    }

    public function show(Pathway $pathway): View
    {
        $pathway->load(['versions' => fn ($query) => $query->orderByDesc('version_no')]);

        return view('admin.pathways.show', compact('pathway'));
    }

    public function edit(Pathway $pathway): View
    {
        return view('admin.pathways.edit', compact('pathway'));
    }

    public function update(Request $request, Pathway $pathway): RedirectResponse
    {
        $data = $request->validate([
            'age_group' => ['required', Rule::in(['7-9', '10-12', '13-15']), Rule::unique('pathways', 'age_group')->ignore($pathway->id)],
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('pathways', 'slug')->ignore($pathway->id)],
        ], [
            'age_group.unique' => 'يوجد مسار آخر لهذه الفئة العمرية أصلًا.',
            'slug.regex' => 'الرابط المختصر يجب أن يكون أحرفًا إنجليزية صغيرة وأرقامًا وشرطات فقط، مثل masar-7-9.',
        ]);

        $this->guardUnique(fn () => DB::transaction(function () use ($data, $pathway) {
            $currentPathway = Pathway::query()->whereKey($pathway->id)->lockForUpdate()->firstOrFail();
            if ($data['age_group'] !== $currentPathway->age_group && $currentPathway->versions()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'age_group' => 'لا يمكن تغيير الفئة العمرية لمسار له إصدارات؛ أنشئ مسارًا مناسبًا بدلًا من ذلك.',
                ]);
            }
            // slug مفتاح ربط فيديوهات يوتيوب لكل درس؛ تغييره بعد وجود
            // إصدار منشور/مؤرشف يكسر كل الروابط دفعة واحدة.
            if ($data['slug'] !== $currentPathway->slug
                && $currentPathway->versions()->whereIn('status', ['published', 'archived'])->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'slug' => 'لا يمكن تغيير الرابط المختصر لمسار له إصدار منشور أو مؤرشف، لأنه مفتاح ربط فيديوهات الدروس.',
                ]);
            }
            $currentPathway->update($data);
        }), 'age_group', 'يوجد مسار لهذه الفئة العمرية أصلًا؛ حدّث الصفحة وأعد المحاولة.', ['slug' => ['slug', 'الرابط المختصر مستخدم لمسار آخر أصلًا؛ اختر رابطًا آخر.']]);

        return redirect()->route('admin.pathways.show', $pathway)->with('status', 'تم حفظ المسار بنجاح.');
    }

    public function destroy(Pathway $pathway, CurriculumVersionGuard $versionGuard): RedirectResponse
    {
        DB::transaction(function () use ($pathway, $versionGuard) {
            $currentPathway = Pathway::query()->whereKey($pathway->id)->lockForUpdate()->firstOrFail();
            $versions = $currentPathway->versions()->orderBy('id')->get();
            abort_if(
                $versions->contains(fn ($version) => $version->status !== 'draft'),
                422,
                'لا يمكن حذف مسار يحتوي على إصدارات منشورة أو مؤرشفة.',
            );
            $versionGuard->lockDraftVersions($versions->pluck('id')->all());
            abort_if(
                $currentPathway->versions()->whereHas('enrollments')->exists()
                    || $currentPathway->versions()->whereHas('levels.lessonsWithTrashed.progress')->exists()
                    || $currentPathway->versions()->whereHas('levels.lessonsWithTrashed.challenge.attempts')->exists()
                    || $currentPathway->versions()->whereHas('assessments.attempts')->exists(),
                422,
                'لا يمكن حذف مسار له تسجيلات أو تقدم أو محاولات أطفال.',
            );

            foreach ($versions as $version) {
                // احترازي كما في حذف الإصدار: اختبارات مرتبطة بالإصدار
                // أو بمستوياته (منقولة منه أو إليه) تُحذف أولًا.
                $orphanAssessments = Assessment::query()
                    ->where('path_version_id', $version->id)
                    ->orWhereIn('level_id', $version->levels->pluck('id'))
                    ->get();
                foreach ($orphanAssessments as $assessment) {
                    foreach ($assessment->questions as $question) {
                        $question->options()->delete();
                        $question->delete();
                    }
                    $assessment->delete();
                }
                foreach ($version->levels as $level) {
                    foreach ($level->lessonsWithTrashed()->get() as $lesson) {
                        $lesson->media()->delete();
                        if ($lesson->challenge) {
                            $lesson->challenge->delete();
                        }
                        // forceDelete: a soft-deleted lesson still references level_id,
                        // so a plain delete() would break the FK when the level is removed.
                        $lesson->forceDelete();
                    }
                    $level->delete();
                }
                $version->delete();
            }
            $currentPathway->delete();
        });

        return redirect()->route('admin.pathways.index')->with('status', 'تم حذف المسار بنجاح.');
    }
}
