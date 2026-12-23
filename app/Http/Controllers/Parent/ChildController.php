<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Http\Controllers\DashboardController;
use App\Models\AssessmentAttempt;
use App\Models\Child;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Pathway;
use App\Models\PathVersion;
use App\Models\User;
use App\Notifications\AvatarUpdatedNotification;
use App\Notifications\ChildCreatedNotification;
use App\Observers\ChildObserver;
use App\Services\EnrollmentEnsurer;
use App\Services\SafeNotifier;
use App\Support\SafeLog;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ChildController extends Controller
{
    /** سقف سخي لأطفال ولي الأمر الواحد (لا يمس العرض الطبيعي). */
    public const MAX_CHILDREN_PER_PARENT = 20;

    public function index(Request $request): View
    {
        // شفاء كسول: طفل أُنشئ بالتزامن مع نشر مساره قد يبقى
        // بلا تسجيل حتى دخوله؛ القائمة تُظهره مسجلًا فورًا.
        foreach ($request->user()->children()->whereDoesntHave('enrollment')->get() as $unenrolled) {
            EnrollmentEnsurer::ensureForChild($unenrolled);
        }
        $children = $request->user()->children()
            ->with(['user', 'enrollment.pathVersion.pathway'])
            ->orderBy('children.id')
            ->get();
        $childrenLimitReached = $children->count() >= self::MAX_CHILDREN_PER_PARENT;

        return view('parent.children.index', compact('children', 'childrenLimitReached'));
    }

    public function create(Request $request): View
    {
        $ageGroups = ['7-9', '10-12', '13-15'];
        // فئة الحجز المرحّلة تُختار مسبقًا.
        $bookingAgeGroup = $request->session()->get('booking_age_group');
        // توكن إرسال واحد: النقر المزدوج أو إعادة إرسال النموذج نفسه
        // لا ينشئ حسابي طفل (لا حذف للطفل، التعطيل فقط).
        $formToken = (string) Str::uuid();
        $childrenLimitReached = $request->user()->children()->count() >= self::MAX_CHILDREN_PER_PARENT;
        $maxChildren = self::MAX_CHILDREN_PER_PARENT;

        return view('parent.children.create', compact('ageGroups', 'bookingAgeGroup', 'formToken', 'childrenLimitReached', 'maxChildren'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateChild($request);

        if ($request->user()->children()->count() >= self::MAX_CHILDREN_PER_PARENT) {
            throw ValidationException::withMessages([
                'display_name' => 'وصلت إلى الحد الأقصى لعدد الأطفال في حسابك ('.self::MAX_CHILDREN_PER_PARENT.')؛ تواصل مع إدارة المنصة إن احتجت أكثر.',
            ]);
        }

        $formToken = $request->input('form_token');
        $formTokenKey = is_string($formToken) && $formToken !== ''
            ? 'child-create-form:'.$request->user()->id.':'.hash('sha256', $formToken)
            : null;
        if ($formTokenKey !== null) {
            try {
                $reserved = Cache::add($formTokenKey, true, 86400);
            } catch (Throwable $e) {
                // فشل الكاش لا يكسر إنشاء الطفل؛ نكمل دون حماية التكرار
                // هذه المرة (حدّ المعدل وسقف الأطفال ما زالا قائمين).
                Log::warning('Child create form token cache failed', ['user_id' => $request->user()->id, ...SafeLog::context($e)]);
                $reserved = true;
                $formTokenKey = null;
            }
            if (! $reserved) {
                return redirect()->route('parent.children.index')
                    ->with('status', 'هذا النموذج أُرسل مسبقًا وتم إنشاء حساب الطفل؛ لم يُنشأ حساب مكرر.');
            }
        }

        // إعادة ترميز الأفاتار قبل المعاملة: داخلها كانت تطيل قفل
        // صف ولي الأمر أثناء معالجة GD لصورة حتى 2000×2000.
        try {
            $uploadedAvatar = $this->storeAvatar($request);
        } catch (Throwable $e) {
            if ($formTokenKey !== null) {
                Cache::forget($formTokenKey);
            }
            throw $e;
        }
        // تصادم اسم مستخدم مولّد مع إنشاء متزامن نادر جدًا؛ نعيد
        // المحاولة باسم جديد بدل صفحة خطأ.
        for ($attempt = 1; ; $attempt++) {
            try {
                [$child, $username, $temporaryPassword] = DB::transaction(function () use ($request, $data, $uploadedAvatar) {
                    // إعادة فحص السقف داخل المعاملة مع قفل صف ولي الأمر:
                    // فحص ما قبل المعاملة وحده كان يسمح لطلبين متوازيين عند
                    // 19 طفلًا بإنشاء طفلين وتجاوز سقف العشرين.
                    User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                    if ($request->user()->children()->count() >= self::MAX_CHILDREN_PER_PARENT) {
                        throw ValidationException::withMessages([
                            'display_name' => 'وصلت إلى الحد الأقصى لعدد الأطفال في حسابك ('.self::MAX_CHILDREN_PER_PARENT.')؛ تواصل مع إدارة المنصة إن احتجت أكثر.',
                        ]);
                    }
                    $username = $this->newUsername();
                    $temporaryPassword = Str::random(12);
                    $user = User::create([
                        'name' => $data['display_name'],
                        'username' => $username,
                        'password' => $temporaryPassword,
                    ]);
                    $user->forceFill([
                        'role' => 'child',
                        'is_active' => true,
                        'must_change_password' => true,
                    ])->save();

                    $child = Child::create([
                        'child_user_id' => $user->id,
                        'parent_user_id' => $request->user()->id,
                        'display_name' => $data['display_name'],
                        'age_group' => $data['age_group'],
                        'avatar' => $uploadedAvatar ?? ($data['avatar'] ?? Child::DEFAULT_AVATAR),
                    ]);

                    // قفل صف المسار (نفس قفل النشر وEnrollmentEnsurer):
                    // اختيار المنشور وإنشاء التسجيل ذرّيان فلا يقع
                    // الطفل على نسخة أُرشفت أثناء نشر أحدث.
                    $pathway = Pathway::query()->where('age_group', $data['age_group'])->lockForUpdate()->first();
                    $pathVersion = $pathway ? PathVersion::query()
                        ->where('pathway_id', $pathway->id)
                        ->where('status', 'published')->orderByDesc('version_no')->first() : null;

                    if ($pathVersion) {
                        Enrollment::create([
                            'child_id' => $child->id,
                            'path_version_id' => $pathVersion->id,
                            'xp_total' => 0,
                        ]);
                    }

                    return [$child, $username, $temporaryPassword];
                });
                break;
            } catch (QueryException $e) {
                if ($attempt >= 3 || ! str_contains($e->getMessage(), 'username')) {
                    if ($uploadedAvatar) {
                        ChildObserver::deleteUploadedAvatarFile($uploadedAvatar);
                    }
                    if ($formTokenKey !== null) {
                        Cache::forget($formTokenKey);
                    }
                    throw $e;
                }
            } catch (Throwable $e) {
                if ($uploadedAvatar) {
                    ChildObserver::deleteUploadedAvatarFile($uploadedAvatar);
                }
                if ($formTokenKey !== null) {
                    Cache::forget($formTokenKey);
                }
                throw $e;
            }
        }

        $request->session()->forget('booking_age_group');
        SafeNotifier::notify($request->user(), new ChildCreatedNotification($child, $child->enrollment()->exists()), 'child-created');

        return redirect()->route('parent.children.show', $child)
            ->with('temporary_username', $username)
            ->with('temporary_password', $temporaryPassword);
    }

    public function show(Child $child): View
    {
        Gate::authorize('view', $child);
        EnrollmentEnsurer::ensureForChild($child);

        $child->load('user');
        $enrollment = $child->enrollment()
            ->with(['pathVersion.pathway', 'lessonProgress'])
            ->first();

        $completedLessons = collect();
        $totalLessons = 0;
        $stars = 0;
        $assessmentAttempts = collect();

        if ($enrollment) {
            // دروس ما قبل مستوى البداية لا تُحتسب (نفس إصلاح لوحة الطفل):
            // الطفل المحدَّد في مستوى متقدم لا يمكنه إكمالها، فعدّها كان
            // يجعل تقدّم ولي الأمر عاجزًا عن بلوغ 100%.
            $lessonIds = Lesson::whereHas('level', function ($query) use ($enrollment) {
                $query->where('path_version_id', $enrollment->path_version_id);
                if ($enrollment->start_level_id !== null && $enrollment->startLevel) {
                    $query->where('position', '>=', $enrollment->startLevel->position);
                }
            })->pluck('id');

            $totalLessons = $lessonIds->count();
            $completedLessons = LessonProgress::where('enrollment_id', $enrollment->id)
                ->whereNotNull('completed_at')
                ->whereIn('lesson_id', $lessonIds)
                ->with('lesson')
                ->orderBy('completed_at')->orderBy('id')
                ->get();
            $stars = $enrollment->challengeAttempts()
                ->where('stars', '>', 0)
                ->get()
                ->groupBy('challenge_id')
                ->sum(fn ($attempts) => $attempts->max('stars'));
            // أحدث المحاولات مرقّمة: طفل بمحاولات كثيرة لا يثقل
            // صفحة ولي الأمر بكل تاريخه دفعة واحدة.
            $assessmentAttempts = AssessmentAttempt::with('assessment:id,kind')
                ->select(['id', 'enrollment_id', 'assessment_id', 'score_percent', 'passed', 'created_at'])
                ->where('enrollment_id', $enrollment->id)
                ->latest()->orderByDesc('id')
                ->paginate(10);
            // محاولة بعد اجتياز سابق لنفس الاختبار تدريبية: رسوبها
            // لا يعني أن الطفل يحتاج إعادة المحاولة للتقدم.
            $firstPassIds = AssessmentAttempt::where('enrollment_id', $enrollment->id)
                ->where('passed', true)
                ->selectRaw('assessment_id, MIN(id) as first_pass_id')
                ->groupBy('assessment_id')
                ->pluck('first_pass_id', 'assessment_id');
            $assessmentAttempts->getCollection()->each(function (AssessmentAttempt $attempt) use ($firstPassIds) {
                $attempt->is_training = isset($firstPassIds[$attempt->assessment_id])
                    && $attempt->id > (int) $firstPassIds[$attempt->assessment_id];
            });
        }

        $completedCount = $completedLessons->count();
        $progressPercent = $totalLessons > 0
            ? (int) floor($completedCount / $totalLessons * 100)
            : 0;
        $badges = $child->badges()->orderByDesc('child_badges.earned_at')->orderByDesc('child_badges.id')->get();
        $lastActivityAt = $enrollment?->last_activity_at;

        return view('parent.children.show', compact(
            'child',
            'enrollment',
            'progressPercent',
            'completedLessons',
            'completedCount',
            'totalLessons',
            'stars',
            'badges',
            'assessmentAttempts',
            'lastActivityAt',
        ));
    }

    /**
     * معاينة لوحة الطفل للعرض فقط: يعرض لوحة التعلم كما يراها الطفل
     * (تقدمه ومساره ودروسه ونقاطه ونجومه وأوسمته) دون أي إجراء تعديل.
     * نفس بيانات وعرض لوحة التعلم (DashboardController::learn) مع
     * شريط معاينة؛ ولي الأمر صاحب الحساب فقط (ChildPolicy::view).
     */
    public function preview(Child $child): View
    {
        Gate::authorize('view', $child);
        EnrollmentEnsurer::ensureForChild($child);

        $enrollment = $child->enrollment()
            ->with(['pathVersion.pathway', 'startLevel'])
            ->first();

        if (! $enrollment) {
            return view('dashboards.learn-waiting', ['previewChild' => $child]);
        }

        // نفس بيانات لوحة التعلم تمامًا (DashboardController::learnData)،
        // مع حساب الأقفال كما يراها الطفل لا كما يراها ولي الأمر.
        return view('dashboards.learn', DashboardController::learnData($enrollment, $child, $child->user)
            + ['previewChild' => $child]);
    }

    public function edit(Child $child): View
    {
        Gate::authorize('update', $child);

        $child->load('user');
        $ageGroups = ['7-9', '10-12', '13-15'];

        return view('parent.children.edit', compact('child', 'ageGroups'));
    }

    public function update(Request $request, Child $child): RedirectResponse
    {
        Gate::authorize('update', $child);

        $data = $this->validateChild($request);
        $uploadedAvatar = $this->storeAvatar($request);
        $presetAvatar = $data['avatar'] ?? null;
        $previousAvatar = null;
        $newAvatar = null;
        $ageGroupChanged = false;

        try {
            DB::transaction(function () use (
                $data,
                $child,
                $uploadedAvatar,
                $presetAvatar,
                &$previousAvatar,
                &$newAvatar,
                &$ageGroupChanged,
            ) {
                $lockedChild = Child::query()->whereKey($child->id)->lockForUpdate()->firstOrFail();
                // السابق والجديد من الصف المقفل نفسه: قراءتهما قبل
                // القفل كانت تترك صورة يتيمة عند تحديثين متزامنين.
                $previousAvatar = $lockedChild->avatar;
                $newAvatar = $uploadedAvatar ?? $presetAvatar ?? $previousAvatar;
                $ageGroupChanged = $data['age_group'] !== $lockedChild->age_group;
                $lockedChild->update([
                    'display_name' => $data['display_name'],
                    'age_group' => $data['age_group'],
                    'avatar' => $newAvatar,
                ]);
                $lockedChild->user()->update(['name' => $data['display_name']]);
            });
        } catch (Throwable $e) {
            if ($uploadedAvatar) {
                ChildObserver::deleteUploadedAvatarFile($uploadedAvatar);
            }
            throw $e;
        }

        if ($previousAvatar !== $newAvatar) {
            // حذف الملف المرفوع السابق صار مسؤولية ChildObserver
            // (التطبيق 7): حدث updated يحذفه بعد تأكيد المعاملة،
            // فلا يتكرر كود الحذف هنا ولا في أي مسار آخر.
            $child->refresh();
            // كتم إشعار فقط: فشل الكاش لا يحوّل نجاح التعديل إلى 500.
            try {
                $notifyAvatar = Cache::add('avatar-updated-notify:'.$child->id, true, 3600);
            } catch (\Throwable) {
                $notifyAvatar = true;
            }
            if ($notifyAvatar && ! SafeNotifier::notify($request->user(), AvatarUpdatedNotification::forChild($child), 'avatar-updated')) {
                try {
                    Cache::forget('avatar-updated-notify:'.$child->id);
                } catch (\Throwable) {
                }
            }
        }

        $response = redirect()->route('parent.children.show', $child);

        return $response->with('status', $ageGroupChanged
            ? ($child->enrollment()->exists()
                ? 'تم تحديث بيانات الطفل، مع الحفاظ على تسجيله وتقدمه في المسار الحالي.'
                : 'تم تحديث بيانات الطفل وفئته العمرية؛ سيظهر مسجلًا في مسار فئته الجديدة عند فتح صفحته إن كان إصدارها منشورًا، أو فور نشره.')
            : 'تم تحديث بيانات الطفل بنجاح.');
    }

    public function updateStatus(Request $request, Child $child): RedirectResponse
    {
        Gate::authorize('update', $child);

        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $child->user->forceFill(['is_active' => $request->boolean('is_active')])->save();

        if (! $request->boolean('is_active')) {
            $child->user->revokeSessionsAndRememberToken();
        }

        return redirect()->route('parent.children.show', $child)
            ->with('status', $request->boolean('is_active') ? 'تم تفعيل حساب الطفل بنجاح.' : 'تم تعطيل حساب الطفل وإبطال جلساته.');
    }

    public function resetPassword(Child $child): RedirectResponse
    {
        Gate::authorize('update', $child);

        // نقر مزدوج متوازٍ: الطلب الثاني لا يغيّر كلمة جديدة، حتى
        // لا يعرض ردٌّ متأخر كلمة مؤقتة لم تعد سارية.
        if (! Cache::add('child-password-reset:'.$child->id, true, 15)) {
            return redirect()->route('parent.children.show', $child)
                ->with('status', 'تمت إعادة تعيين كلمة المرور للتو؛ إن لم تظهر لك الكلمة المؤقتة فانتظر قليلًا ثم أعد التعيين.');
        }

        $temporaryPassword = Str::random(12);
        $user = $child->user;
        // قفل صف المستخدم: تغيير كلمة قيد التنفيذ من الطفل لا
        // يكتب فوق المؤقتة بعد إعادة التعيين.
        $user = DB::transaction(function () use ($user, $temporaryPassword) {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'password' => $temporaryPassword,
                'must_change_password' => true,
                'remember_token' => Str::random(60),
            ])->save();
            // إبطال جلسات الطفل الحالية حتى لا تبقى مفتوحة بالكلمة القديمة.
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $locked->id)->delete();
            }

            return $locked;
        });
        $user->terminateReverbConnections();

        return redirect()->route('parent.children.show', $child)
            ->with('temporary_username', $user->username)
            ->with('temporary_password', $temporaryPassword);
    }

    private function validateChild(Request $request): array
    {
        try {
            return $request->validate([
                'display_name' => ['required', 'string', 'max:255'],
                'age_group' => ['required', Rule::in(['7-9', '10-12', '13-15'])],
                // الصورة الجاهزة من قائمة مسموحة فقط؛ لا مسارات متسللة
                // (../../) ولا روابط خارجية من حقل نصي حر.
                'avatar' => ['nullable', 'string', Rule::in(Child::PRESET_AVATARS)],
                'avatar_file' => ['nullable', 'bail', 'image', 'mimes:jpeg,png,webp', 'max:2048', 'dimensions:max_width=2000,max_height=2000'],
            ], [
                'avatar.in' => 'اختر صورة رمزية من الصور الجاهزة المعروضة أو ارفع صورة من جهازك.',
                'avatar_file.image' => 'ملف الصورة الرمزية يجب أن يكون صورة صالحة.',
                'avatar_file.mimes' => 'صيغة الصورة غير مدعومة؛ الصيغ المسموحة JPEG أو PNG أو WebP.',
                'avatar_file.max' => 'حجم الصورة أكبر من 2 ميغابايت.',
                'avatar_file.dimensions' => 'أبعاد الصورة أكبر من المسموح (2000×2000 بكسل كحد أقصى).',
                'age_group.in' => 'اختر فئة عمرية صحيحة: 7-9 أو 10-12 أو 13-15.',
            ]);
        } catch (ValidationException $e) {
            if ($request->hasFile('avatar_file')) {
                Log::warning('Avatar upload rejected', ['user_id' => $request->user()?->id, 'errors' => $e->errors()]);
            }
            throw $e;
        }
    }

    /**
     * حفظ الصورة المرفوعة على القرص الخاص (local) لا العام، حتى
     * لا يكشفها storage:link؛ العرض عبر ChildAvatarController
     * المحمي فقط. تُعاد ترميز الصورة بـ GD فتسقط بيانات EXIF/GPS
     * وأي حمولة ملحقة، مع تصحيح اتجاه صور الهاتف قبل التجريد.
     */
    private function storeAvatar(Request $request): ?string
    {
        if (! $request->hasFile('avatar_file')) {
            return null;
        }
        $file = $request->file('avatar_file');
        // اسم UUID جديد وامتداد من نوع الملف الحقيقي، لا من اسم المستخدم.
        $extension = $file->extension();
        $name = Str::uuid().'.'.$extension;
        $path = 'uploads/avatars/'.$name;

        $bytes = $this->reEncodeAvatar($file->getRealPath(), $extension);
        if (! Storage::disk('local')->put($path, $bytes)) {
            // قرص ممتلئ/صلاحيات: لا نحفظ مسار صورة غير موجودة ولا
            // نحذف السابقة في التعديل — خطأ تحقق واضح بدل نجاح كاذب.
            throw ValidationException::withMessages([
                'avatar_file' => 'تعذر حفظ الصورة على الخادم؛ جرّب مرة أخرى بعد قليل.',
            ]);
        }

        return $path;
    }

    private function reEncodeAvatar(string $realPath, string $extension): string
    {
        $raw = (string) file_get_contents($realPath);
        $image = function_exists('imagecreatefromstring')
            ? @imagecreatefromstring($raw)
            : false;
        if ($image === false) {
            throw ValidationException::withMessages([
                'avatar_file' => 'تعذر معالجة الصورة؛ جرّب صورة JPEG أو PNG أو WebP أخرى.',
            ]);
        }

        // تصحيح اتجاه EXIF (صور الهاتف) قبل أن تسقط البيانات.
        if (in_array($extension, ['jpg', 'jpeg'], true) && function_exists('exif_read_data')) {
            $exif = @exif_read_data($realPath);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            // الاتجاهات المعكوسة (2/4/5/7) تحتاج قلبًا أيضًا.
            if (in_array($orientation, [2, 5, 7], true)) {
                imageflip($image, IMG_FLIP_HORIZONTAL);
            }
            if ($orientation === 4) {
                imageflip($image, IMG_FLIP_VERTICAL);
            }
            $image = match ($orientation) {
                3 => imagerotate($image, 180, 0) ?: $image,
                6, 7 => imagerotate($image, -90, 0) ?: $image,
                5, 8 => imagerotate($image, 90, 0) ?: $image,
                default => $image,
            };
        }

        // تصغير لحد أقصى 512 بكسل للضلع الأطول: العرض الفعلي
        // للأفاتار لا يتجاوز 112 بكسل، فلا حاجة لتخزين 2000×2000.
        $width = imagesx($image);
        $height = imagesy($image);
        if (max($width, $height) > 512) {
            $scale = 512 / max($width, $height);
            $newWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));
            $resized = imagecreatetruecolor($newWidth, $newHeight);
            if ($resized !== false) {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                imagedestroy($image);
                $image = $resized;
            }
        }

        if (in_array($extension, ['png', 'webp'], true)) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        ob_start();
        $ok = match ($extension) {
            'jpg', 'jpeg' => imagejpeg($image, null, 85),
            'png' => imagepng($image),
            'webp' => function_exists('imagewebp') && imagewebp($image, null, 85),
            default => false,
        };
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        if (! $ok || $bytes === '') {
            throw ValidationException::withMessages([
                'avatar_file' => 'تعذر معالجة الصورة؛ جرّب صورة JPEG أو PNG أو WebP أخرى.',
            ]);
        }

        return $bytes;
    }

    private function newUsername(): string
    {
        do {
            $username = 'hero'.Str::lower(Str::random(8));
        } while (User::where('username', $username)->exists());

        return $username;
    }
}
