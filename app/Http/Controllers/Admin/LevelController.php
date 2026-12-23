<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesUniqueConstraintViolations;
use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Enrollment;
use App\Models\Level;
use App\Models\PathVersion;
use App\Services\CurriculumVersionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LevelController extends Controller
{
    use HandlesUniqueConstraintViolations;

    public function index(): View
    {
        $levels = Level::with('pathVersion.pathway')->orderBy('path_version_id')->orderBy('position')->paginate(20);
        $versions = PathVersion::with('pathway')->orderBy('pathway_id')->orderByDesc('version_no')->get();

        return view('admin.levels.index', compact('levels', 'versions'));
    }

    public function create(Request $request): View
    {
        $versions = PathVersion::with('pathway')
            ->where('status', 'draft')
            ->orderBy('pathway_id')
            ->orderByDesc('version_no')
            ->get();
        $requestedVersionId = $request->query('path_version_id');
        $selectedVersionId = is_scalar($requestedVersionId) ? (string) $requestedVersionId : null;

        return view('admin.levels.create', compact('versions', 'selectedVersionId'));
    }

    public function store(Request $request, CurriculumVersionGuard $versionGuard): RedirectResponse
    {
        $data = $request->validate([
            'path_version_id' => ['required', 'integer', 'exists:path_versions,id'],
            'title' => ['required', 'string', 'max:255'],
            'position' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
        validator($data, [
            'position' => [Rule::unique('levels')->where('path_version_id', $data['path_version_id'])],
        ])->validate();

        $level = $this->guardUnique(fn () => DB::transaction(function () use ($data, $versionGuard) {
            $versionGuard->lockDraftVersions([$data['path_version_id']]);

            return Level::create($data);
        }), 'position', 'هذا الترتيب مشغول في الإصدار أصلًا؛ حدّث الصفحة واختر ترتيبًا آخر.');

        return redirect()->route('admin.levels.show', $level)->with('status', 'تم حفظ المستوى بنجاح.');
    }

    public function show(Level $level): View
    {
        $level->load(['pathVersion.pathway', 'lessons']);

        return view('admin.levels.show', compact('level'));
    }

    public function edit(Level $level): View
    {
        abort_if($level->pathVersion->status !== 'draft', 422, 'لا يمكن تعديل مستوى تابع لإصدار منشور أو مؤرشف.');
        $versions = PathVersion::with('pathway')
            ->where('status', 'draft')
            ->orderBy('pathway_id')
            ->orderByDesc('version_no')
            ->get();

        return view('admin.levels.edit', compact('level', 'versions'));
    }

    public function update(Request $request, Level $level, CurriculumVersionGuard $versionGuard): RedirectResponse
    {
        $data = $request->validate([
            'path_version_id' => ['required', 'integer', 'exists:path_versions,id'],
            'title' => ['required', 'string', 'max:255'],
            'position' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
        validator($data, [
            'position' => [
                Rule::unique('levels')->where('path_version_id', $data['path_version_id'])->ignore($level->id),
            ],
        ])->validate();

        $this->guardUnique(fn () => DB::transaction(function () use ($data, $level, $versionGuard) {
            $currentLevel = Level::query()->whereKey($level->id)->firstOrFail();
            $lockedVersionIds = [
                $currentLevel->path_version_id,
                $data['path_version_id'],
            ];
            $versionGuard->lockDraftVersions($lockedVersionIds);
            $currentLevel = Level::query()->whereKey($currentLevel->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                in_array((int) $currentLevel->path_version_id, array_map('intval', $lockedVersionIds), true),
                422,
                'تغير موقع المستوى أثناء الحفظ؛ أعد المحاولة.',
            );
            $currentLevel->update($data);

            // اختبار نهاية المستوى يتبع المستوى: نقل المستوى لإصدار
            // آخر دون تحديث path_version_id في الاختبار ييتمّه في
            // الإصدار القديم، وحذف ذلك الإصدار لاحقًا ينكسر بمفتاح FK.
            Assessment::where('level_id', $currentLevel->id)
                ->update(['path_version_id' => $data['path_version_id']]);
        }), 'position', 'هذا الترتيب مشغول في الإصدار أصلًا؛ حدّث الصفحة واختر ترتيبًا آخر.');

        return redirect()->route('admin.levels.show', $level)->with('status', 'تم حفظ المستوى بنجاح.');
    }

    public function destroy(Level $level, CurriculumVersionGuard $versionGuard): RedirectResponse
    {
        DB::transaction(function () use ($level, $versionGuard) {
            $currentLevel = Level::query()->whereKey($level->id)->firstOrFail();
            $pathVersionId = $currentLevel->path_version_id;
            $versionGuard->lockDraftVersions([$pathVersionId]);
            $currentLevel = Level::query()->whereKey($currentLevel->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                (int) $currentLevel->path_version_id === (int) $pathVersionId,
                422,
                'تغير موقع المستوى أثناء الحذف؛ أعد المحاولة.',
            );
            abort_if($currentLevel->assessment()->whereHas('attempts')->exists(), 422, 'لا يمكن حذف مستوى له محاولات اختبار مسجلة.');
            abort_if($currentLevel->lessonsWithTrashed()->whereHas('progress')->exists(), 422, 'لا يمكن حذف مستوى له تقدم مسجل.');
            abort_if($currentLevel->lessonsWithTrashed()->whereHas('challenge.attempts')->exists(), 422, 'لا يمكن حذف مستوى له محاولات تحديات.');
            abort_if(
                Enrollment::where('start_level_id', $currentLevel->id)->exists(),
                422,
                'لا يمكن حذف مستوى محدد كنقطة بداية لتسجيل طفل.',
            );

            $assessment = $currentLevel->assessment;
            if ($assessment) {
                foreach ($assessment->questions as $question) {
                    $question->options()->delete();
                    $question->delete();
                }
                $assessment->delete();
            }

            foreach ($currentLevel->lessonsWithTrashed()->get() as $lesson) {
                $lesson->media()->delete();
                $lesson->challenge()->delete();
                // forceDelete: a soft-deleted lesson still references level_id,
                // so a plain delete() would break the FK when the level is removed.
                $lesson->forceDelete();
            }
            $currentLevel->delete();
        });

        return redirect()->route('admin.levels.index')->with('status', 'تم حذف المستوى بنجاح.');
    }
}
