<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesUniqueConstraintViolations;
use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\LessonMedia;
use App\Models\Level;
use App\Services\CurriculumVersionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LessonController extends Controller
{
    use HandlesUniqueConstraintViolations;

    public function index(): View
    {
        $lessons = Lesson::with(['level.pathVersion.pathway', 'challenge'])
            ->orderBy('level_id')
            ->orderBy('position')
            ->paginate(20);

        return view('admin.lessons.index', compact('lessons'));
    }

    public function create(Request $request): View
    {
        $levels = Level::with('pathVersion.pathway')
            ->whereHas('pathVersion', fn ($query) => $query->where('status', 'draft'))
            ->orderBy('path_version_id')
            ->orderBy('position')
            ->get();
        // level_id[]=x في الرابط كان يكسر (string) في العرض بـ500.
        $requestedLevelId = $request->query('level_id');
        $selectedLevelId = is_scalar($requestedLevelId) ? (string) $requestedLevelId : null;

        return view('admin.lessons.create', compact('levels', 'selectedLevelId'));
    }

    public function store(Request $request, CurriculumVersionGuard $versionGuard): RedirectResponse
    {
        $data = $this->validatedData($request);

        $lesson = $this->guardUnique(fn () => DB::transaction(function () use ($data, $versionGuard) {
            $targetLevel = Level::query()->findOrFail($data['level_id']);
            $pathVersionId = $targetLevel->path_version_id;
            $versionGuard->lockDraftVersions([$pathVersionId]);
            $targetLevel = Level::query()->whereKey($targetLevel->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                (int) $targetLevel->path_version_id === (int) $pathVersionId,
                422,
                'تغير موقع المستوى أثناء إنشاء الدرس؛ أعد المحاولة.',
            );
            $videoUrl = $data['video_url'] ?? null;
            $videoDuration = $data['duration_seconds'] ?? null;
            $captionUrl = $data['caption_url'] ?? null;
            $imageUrl = $data['image_url'] ?? null;
            unset($data['video_url'], $data['caption_url'], $data['image_url'], $data['duration_seconds']);

            $lesson = Lesson::create($data);
            $this->saveMedia($lesson, $videoUrl, $captionUrl, $imageUrl, $videoDuration);

            return $lesson;
        }), 'position', 'هذا الترتيب مشغول في المستوى أصلًا، أو وسيط الدرس مكرر؛ حدّث الصفحة وأعد المحاولة.');

        return redirect()->route('admin.lessons.show', $lesson)->with('status', 'تم حفظ الدرس بنجاح.');
    }

    public function show(Lesson $lesson): View
    {
        $lesson->load(['level.pathVersion.pathway', 'media', 'challenge']);

        return view('admin.lessons.show', compact('lesson'));
    }

    public function edit(Lesson $lesson): View
    {
        abort_if($lesson->level->pathVersion->status !== 'draft', 422, 'لا يمكن تعديل درس تابع لإصدار منشور أو مؤرشف.');
        $levels = Level::with('pathVersion.pathway')
            ->whereHas('pathVersion', fn ($query) => $query->where('status', 'draft'))
            ->orderBy('path_version_id')
            ->orderBy('position')
            ->get();
        $video = $lesson->media->firstWhere('kind', 'video');
        $caption = $lesson->media->firstWhere('kind', 'caption');
        $image = $lesson->media->firstWhere('kind', 'image');
        $videoUrl = $video?->storage_key;
        $videoDuration = $video?->duration_seconds;
        $captionUrl = $caption?->storage_key;
        $imageUrl = $image?->storage_key;

        return view('admin.lessons.edit', compact('lesson', 'levels', 'videoUrl', 'videoDuration', 'captionUrl', 'imageUrl'));
    }

    public function update(Request $request, Lesson $lesson, CurriculumVersionGuard $versionGuard): RedirectResponse
    {
        $data = $this->validatedData($request, $lesson);

        $this->guardUnique(fn () => DB::transaction(function () use ($data, $lesson, $versionGuard) {
            $currentLesson = Lesson::query()->whereKey($lesson->id)->firstOrFail();
            $targetLevel = Level::query()->findOrFail($data['level_id']);
            $lockedVersionIds = [
                $currentLesson->level->path_version_id,
                $targetLevel->path_version_id,
            ];
            $versionGuard->lockDraftVersions($lockedVersionIds);
            $currentLesson = Lesson::query()->whereKey($currentLesson->id)->lockForUpdate()->firstOrFail();
            $sourceLevel = Level::query()->whereKey($currentLesson->level_id)->lockForUpdate()->firstOrFail();
            $targetLevel = Level::query()->whereKey($targetLevel->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                in_array((int) $sourceLevel->path_version_id, array_map('intval', $lockedVersionIds), true)
                    && in_array((int) $targetLevel->path_version_id, array_map('intval', $lockedVersionIds), true),
                422,
                'تغير موقع الدرس أو المستوى أثناء الحفظ؛ أعد المحاولة.',
            );

            $videoUrl = $data['video_url'] ?? null;
            $videoDuration = $data['duration_seconds'] ?? null;
            $captionUrl = $data['caption_url'] ?? null;
            $imageUrl = $data['image_url'] ?? null;
            unset($data['video_url'], $data['caption_url'], $data['image_url'], $data['duration_seconds']);

            $currentLesson->update($data);
            $this->saveMedia($currentLesson, $videoUrl, $captionUrl, $imageUrl, $videoDuration);
        }), 'position', 'هذا الترتيب مشغول في المستوى أصلًا، أو وسيط الدرس مكرر؛ حدّث الصفحة وأعد المحاولة.');

        return redirect()->route('admin.lessons.show', $lesson)->with('status', 'تم حفظ الدرس بنجاح.');
    }

    public function destroy(Lesson $lesson, CurriculumVersionGuard $versionGuard): RedirectResponse
    {
        // الدرس المنشور جزء من إصدار يدرسه الأطفال؛ حذفه يكسر تقدمهم،
        // فنرفض برسالة واضحة في صفحة الدروس بدل صفحة خطأ.
        if ($lesson->level->pathVersion->status !== 'draft') {
            return redirect()->route('admin.lessons.index')
                ->with('error', 'لا يمكن حذف درس تابع لإصدار منشور أو مؤرشف، حمايةً لتقدم الأطفال ونتائجهم.');
        }

        DB::transaction(function () use ($lesson, $versionGuard) {
            $currentLesson = Lesson::query()->whereKey($lesson->id)->firstOrFail();
            $pathVersionId = $currentLesson->level->path_version_id;
            $versionGuard->lockDraftVersions([$pathVersionId]);
            $currentLesson = Lesson::query()->whereKey($currentLesson->id)->lockForUpdate()->firstOrFail();
            $currentLevel = Level::query()->whereKey($currentLesson->level_id)->lockForUpdate()->firstOrFail();
            abort_unless(
                (int) $currentLevel->path_version_id === (int) $pathVersionId,
                422,
                'تغير موقع الدرس أثناء الحذف؛ أعد المحاولة.',
            );
            abort_if($currentLesson->progress()->exists(), 422, 'لا يمكن حذف درس له تقدم مسجل للأطفال.');
            abort_if($currentLesson->challenge?->attempts()->exists(), 422, 'لا يمكن حذف درس له محاولات تحديات.');

            // تُبقي الوسائط والتحدي مرتبطة بالدرس المؤرشف حتى تعود معه عند الاستعادة.
            $currentLesson->delete();
        });

        return redirect()->route('admin.lessons.index')
            ->with('status', 'تم نقل الدرس إلى الأرشيف؛ يمكن استعادته من صفحة الأرشيف.');
    }

    public function archive()
    {
        $trashedLessons = Lesson::onlyTrashed()->with('level.pathVersion.pathway')
            ->latest('deleted_at')->orderByDesc('id')->paginate(20);

        return view('admin.lessons.archive', compact('trashedLessons'));
    }

    public function restore($id, CurriculumVersionGuard $versionGuard): RedirectResponse
    {
        $restoredPosition = null;
        $positionChanged = false;
        DB::transaction(function () use ($id, $versionGuard, &$restoredPosition, &$positionChanged) {
            // قراءة بلا قفل أولًا ثم قفل الإصدار (guard) ثم قفل
            // الدرس: نفس ترتيب update، وإلا حدث deadlock بين
            // استعادة/حذف درس مؤرشف وتعديله المتزامن.
            $lesson = Lesson::onlyTrashed()->whereKey($id)->firstOrFail();
            $pathVersionId = $lesson->level->path_version_id;
            $versionGuard->lockDraftVersions([$pathVersionId]);
            $lesson = Lesson::onlyTrashed()->whereKey($lesson->id)->lockForUpdate()->firstOrFail();
            $level = Level::query()->whereKey($lesson->level_id)->lockForUpdate()->firstOrFail();
            abort_unless(
                (int) $level->path_version_id === (int) $pathVersionId,
                422,
                'تغير موقع الدرس أثناء الاستعادة؛ أعد المحاولة.',
            );

            // إن شغل درس آخر نفس الموضع أثناء الأرشفة، يُستعاد الدرس
            // في أول موضع حر بعد آخر درس في المستوى بدل خطأ 500.
            if (Lesson::query()->where('level_id', $lesson->level_id)->where('position', $lesson->position)->exists()) {
                $lesson->position = (int) Lesson::query()->where('level_id', $lesson->level_id)->max('position') + 1;
                $positionChanged = true;
            }
            $restoredPosition = $lesson->position;

            $lesson->restore();
        });

        return redirect()->route('admin.lessons.archive')
            ->with('success', $positionChanged
                ? 'تمت استعادة الدرس بنجاح، لكن موضعه الأصلي كان مشغولًا فوُضع في نهاية المستوى (الترتيب '.$restoredPosition.').'
                : 'تمت استعادة الدرس بنجاح في موضعه الأصلي (الترتيب '.$restoredPosition.').');
    }

    public function forceDelete($id, CurriculumVersionGuard $versionGuard): RedirectResponse
    {
        DB::transaction(function () use ($id, $versionGuard) {
            // قراءة بلا قفل أولًا ثم قفل الإصدار (guard) ثم قفل
            // الدرس: نفس ترتيب update، وإلا حدث deadlock بين
            // استعادة/حذف درس مؤرشف وتعديله المتزامن.
            $lesson = Lesson::onlyTrashed()->whereKey($id)->firstOrFail();
            $pathVersionId = $lesson->level->path_version_id;
            $versionGuard->lockDraftVersions([$pathVersionId]);
            $lesson = Lesson::onlyTrashed()->whereKey($lesson->id)->lockForUpdate()->firstOrFail();
            $level = Level::query()->whereKey($lesson->level_id)->lockForUpdate()->firstOrFail();
            abort_unless(
                (int) $level->path_version_id === (int) $pathVersionId,
                422,
                'تغير موقع الدرس أثناء الحذف؛ أعد المحاولة.',
            );
            abort_if($lesson->progress()->exists(), 422, 'لا يمكن حذف درس له تقدم مسجل للأطفال.');
            abort_if($lesson->challenge?->attempts()->exists(), 422, 'لا يمكن حذف درس له محاولات تحديات.');

            // الحذف النهائي فقط هو ما يزيل الوسائط والتحدي (لا قيود cascade في المخطط).
            $lesson->media()->delete();
            $lesson->challenge()->delete();
            $lesson->forceDelete();
        });

        return redirect()->route('admin.lessons.archive')
            ->with('success', 'تم حذف الدرس نهائيًا من قاعدة البيانات.');
    }

    private function validatedData(Request $request, ?Lesson $lesson = null): array
    {
        // الوسائط المحلية/المزروعة بمفاتيح تخزين غير URL تبقى
        // قابلة للحفظ كما هي عند تعديل الدرس؛ أي قيمة جديدة
        // أخرى يجب أن تكون URL http/https.
        $mediaRule = function (string $kind) use ($lesson) {
            $existing = $lesson?->media->firstWhere('kind', $kind)?->storage_key;

            return ['nullable', 'string', 'max:255', function ($attribute, $value, $fail) use ($existing) {
                if ($value === null || $value === '' || $value === $existing) {
                    return;
                }
                $scheme = strtolower((string) parse_url((string) $value, PHP_URL_SCHEME));
                if (! filter_var($value, FILTER_VALIDATE_URL) || ! in_array($scheme, ['http', 'https'], true)) {
                    $fail('رابط الوسائط يجب أن يكون رابطًا صحيحًا يبدأ بـ http أو https.');
                }
            }];
        };
        $data = $request->validate([
            'level_id' => ['required', 'integer', 'exists:levels,id'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:100000'],
            'code_language' => ['required', Rule::in(['none', 'python', 'java'])],
            'reward_xp' => ['required', 'integer', 'min:0', 'max:10000'],
            'position' => ['required', 'integer', 'min:1', 'max:1000'],
            'video_url' => $mediaRule('video'),
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:86400'],
            'caption_url' => $mediaRule('caption'),
            'image_url' => $mediaRule('image'),
        ]);

        if (! empty($data['duration_seconds']) && empty($data['video_url'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'duration_seconds' => 'مدة الفيديو لا تُحفظ دون رابط فيديو؛ أدخل رابط الفيديو أو احذف المدة.',
            ]);
        }

        validator($data, [
            'position' => [
                Rule::unique('lessons')->where('level_id', $data['level_id'])->ignore($lesson?->id),
            ],
        ], [
            // الموضع يشمل الدروس المؤرشفة (قيد فريد في قاعدة البيانات).
            'position.unique' => 'هذا الترتيب مشغول في المستوى، وقد يكون لدرس مؤرشف؛ اختر ترتيبًا آخر أو استعد الدرس المؤرشف من الأرشيف أو احذفه نهائيًا.',
        ])->validate();

        return $data;
    }

    private function saveMedia(Lesson $lesson, ?string $videoUrl, ?string $captionUrl, ?string $imageUrl, ?int $videoDuration = null): void
    {
        foreach ([
            ['kind' => 'video', 'url' => $videoUrl, 'position' => 1],
            ['kind' => 'caption', 'url' => $captionUrl, 'position' => 2],
            ['kind' => 'image', 'url' => $imageUrl, 'position' => 3],
        ] as $media) {
            if ($media['url']) {
                $values = [
                    'storage_key' => $media['url'],
                    'position' => $media['position'],
                    'alt_text' => $lesson->title,
                ];

                if ($media['kind'] === 'video') {
                    // المدة تُحفظ فقط إن أُدخلت؛ إغفالها يُبقي المدة
                    // المخزنة سابقًا (لا مدة وهمية 60 افتراضيًا).
                    if ($videoDuration !== null) {
                        $values['duration_seconds'] = $videoDuration;
                    }
                } else {
                    $values['duration_seconds'] = null;
                }

                LessonMedia::updateOrCreate(
                    ['lesson_id' => $lesson->id, 'kind' => $media['kind']],
                    $values,
                );
            } else {
                LessonMedia::where('lesson_id', $lesson->id)->where('kind', $media['kind'])->delete();
            }
        }
    }
}
