<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Models\Lesson;
use App\Models\Level;
use App\Models\PathVersion;
use App\Models\Pathway;
use App\Services\EnrollmentEnsurer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * الصفحات العامة للمنصة (الواجهة التسويقية).
 *
 * ملاحظة تصميمية: نموذج الحجز لا يخزّن أي بيانات ولا ينشئ حسابًا بنفسه،
 * بل يتحقق من الاسم والبريد والفئة العمرية ثم يحوّل الزائر إلى التسجيل
 * الحالي لولي الأمر (parent.register) مع تعبئة البريد مسبقًا عبر withInput،
 * لأن صفحة التسجيل تقرأ old('email'). لا يوجد أي منطق مصادقة مكرر هنا.
 */
class PublicPagesController extends Controller
{
    /**
     * الصفحة الرئيسية: إحصاءات حية من النسخ المنشورة فقط في قاعدة
     * البيانات (لا أرقام مكتوبة يدويًا)، لتطابق ما يراه الزائر فعلًا.
     */
    public function home(): View
    {
        $publishedVersionIds = PathVersion::where('status', 'published')->pluck('id');
        $levelIds = Level::whereIn('path_version_id', $publishedVersionIds)->pluck('id');

        $stats = [
            'pathways' => Pathway::whereHas('publishedVersion')->count(),
            'levels' => $levelIds->count(),
            'lessons' => Lesson::whereIn('level_id', $levelIds)->count(),
        ];

        return view('welcome', compact('stats'));
    }

    /**
     * عناوين الدروس المعروضة من النسخة المنشورة في قاعدة البيانات
     * (لا عناوين مكتوبة يدويًا)، لتظهر دروس المسارات الثلاثة كما زُرعت فعلًا.
     * مع كل درس: موضعه وفيديو يوتيوب التعليمي المرتبط به من
     * config/kodi_videos.php (رابط فقط، لا تضمين).
     */
    public function pathways(): View
    {
        $videoMap = config('kodi_videos', []);

        $publishedVersionIds = PathVersion::where('status', 'published')->pluck('id');
        $publishedLevelIds = Level::whereIn('path_version_id', $publishedVersionIds)->pluck('id');
        $stats = [
            'pathways' => Pathway::whereHas('publishedVersion')->count(),
            'levels' => $publishedLevelIds->count(),
            'lessons' => Lesson::whereIn('level_id', $publishedLevelIds)->count(),
            'challenge_kinds' => Challenge::whereHas('lesson', fn ($q) => $q->whereIn('level_id', $publishedLevelIds))
                ->distinct()->count('kind'),
        ];

        // أعمدة العرض فقط: عناوين الدروس ومواضعها وعدادات، بلا body
        // الدرس ولا config/grading_key التحدي ولا نصوص الأسئلة.
        $seededLessons = Pathway::query()
            ->select(['id', 'age_group', 'slug'])
            ->with([
                'publishedVersion:id,pathway_id',
                'publishedVersion.levels' => fn ($query) => $query
                    ->select(['id', 'path_version_id', 'title', 'position'])
                    ->withCount(['lessons as challenges_count' => fn ($q) => $q->whereHas('challenge')]),
                'publishedVersion.levels.lessons' => fn ($query) => $query
                    ->select(['id', 'level_id', 'title', \Illuminate\Support\Facades\DB::raw('LEFT(body, 500) as body'), 'position'])
                    ->with('challenge:id,lesson_id,kind'),
                'publishedVersion.levels.assessment' => fn ($query) => $query
                    ->select(['id', 'level_id'])
                    ->withCount('questions'),
            ])
            ->get()
            ->mapWithKeys(function (Pathway $pathway) use ($videoMap) {
                $levels = $pathway->publishedVersion?->levels ?? collect();

                return [
                    $pathway->age_group => $levels->map(fn (Level $level) => [
                        'level' => 'المستوى '.(['الأول', 'الثاني', 'الثالث'][$level->position - 1] ?? $level->position),
                        'level_title' => $level->title,
                        'level_position' => $level->position,
                        'challenges_count' => (int) $level->challenges_count,
                        'questions_count' => (int) ($level->assessment?->questions_count ?? 0),
                        'items' => $level->lessons->map(fn (Lesson $lesson) => [
                            'title' => $lesson->title,
                            'position' => $lesson->position,
                            // وصف الدرس من محتواه المنشور نفسه (أول سطر)
                            // ونوع التحدي الحقيقي، لا من مصفوفة ثابتة
                            // كانت تكذب بعد نشر منهج جديد.
                            'desc' => trim(strtok((string) $lesson->body, "\n") ?: ''),
                            'challenge_kind' => $lesson->challenge?->kind,
                            'video' => Lesson::youtubeEntryFor($pathway->slug, (int) $level->position, (int) $lesson->position, (string) $lesson->title),
                        ])->all(),
                    ])->all(),
                ];
            })
            ->all();

        return view('public.pathways', compact('seededLessons', 'videoMap', 'stats'));
    }

    public function howItWorks(): View
    {
        return view('public.how-it-works');
    }

    /**
     * نقطة الدخول العامة لاختبار تحديد المستوى (GET /placement):
     * يوجّه كل زائر حسب حالته دون تغيير منطق الاختبار نفسه.
     * - زائر: إلى تسجيل الدخول (ويعود هنا بعد الدخول عبر intended).
     * - طفل بلا نتيجة تحديد مستوى: إلى صفحة اختبار تحديد المستوى
     *   لمساره (نفس بحث DashboardController::learn: نسخة المسار
     *   المسجّل فيها → أول تقييم kind=placement).
     * - طفل أتمّ التحديد (start_level_id مثبّت) أو بلا تسجيل: لوحته.
     * - ولي أمر / مدير: لوحته الخاصة.
     */
    public function placementStart(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->guest(route('login'));
        }

        // هذا المسار خارج مجموعة auth+active، فكان يتجاوز فحص
        // التفعيل وتغيير كلمة المرور المؤقتة وينشئ Enrollment
        // لطفل معطَّل. نطبّق الفحصين نفسيهما هنا قبل أي إنشاء.
        $isActive = (bool) $user->is_active;
        if ($user->isChild()) {
            $isActive = $isActive && (bool) $user->childProfile?->parent?->is_active;
        }
        if (! $isActive) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'identity' => 'تم تعطيل الحساب أو حساب ولي الأمر المرتبط به.',
            ]);
        }
        if ($user->must_change_password) {
            return redirect()->route('password.change')
                ->with('status', 'غيّر كلمة مرورك المؤقتة أولًا، ثم تابع من لوحتك.');
        }

        if ($user->role === 'admin') {
            return redirect()->route('admin.dashboard')
                ->with('status', 'اختبار تحديد المستوى مخصّص للأطفال فقط، ولا يُعرض لمدير المنصة.');
        }

        if ($user->role === 'parent') {
            return redirect()->route('parent.dashboard')
                ->with('status', 'اختبار تحديد المستوى مخصّص للأطفال؛ سجّل الدخول بحساب الطفل ليظهر له الاختبار.');
        }

        // إنشاء كسول كلوحة الطفل: طفل أُنشئ قبل نشر مساره يُسجَّل هنا
        // أيضًا فيصل للاختبار مباشرة بدل المرور بلوحته أولًا.
        $child = $user->childProfile;
        $enrollment = $child
            ? EnrollmentEnsurer::ensureForChild($child)
            : null;

        if (! $enrollment) {
            return redirect()->route('learn.dashboard')
                ->with('status', 'مسارك غير متاح بعد؛ ستظهر رحلة التعلم هنا فور نشر إصدار لفئتك العمرية.');
        }
        if ($enrollment->start_level_id !== null) {
            return redirect()->route('learn.dashboard')
                ->with('status', 'أكملت اختبار تحديد المستوى أصلًا؛ تابع رحلة التعلم من لوحتك.');
        }

        $placementAssessment = $enrollment->pathVersion->assessments()
            ->where('kind', 'placement')
            ->first();

        if (! $placementAssessment) {
            return redirect()->route('learn.dashboard')
                ->with('status', 'اختبار تحديد المستوى غير متاح بعد؛ سيظهر في لوحتك فور إتاحته.');
        }

        return redirect()->route('learn.assessments.show', $placementAssessment);
    }

    public function booking(Request $request): View
    {
        $requestedAgeGroup = $request->query('age_group');
        $selectedAgeGroup = is_string($requestedAgeGroup)
            && in_array($requestedAgeGroup, ['7-9', '10-12', '13-15'], true)
            ? $requestedAgeGroup
            : null;

        return view('public.booking', compact('selectedAgeGroup'));
    }

    public function storeBooking(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'age_group' => ['required', 'string', 'in:7-9,10-12,13-15'],
        ]);

        // الحجز لولي الأمر أو الزائر فقط: المدير/الطفل المسجَّل يعود
        // للوحته برسالة واضحة بدل التحويل لصفحة تسجيل الزوار التي
        // ترتد به صامتًا إلى لوحته وتضيع رسالة الحجز.
        // الفئة تُحفظ قبل تحويل تغيير كلمة المرور حتى لا تضيع.
        if ($request->user()?->isParent()) {
            $request->session()->put('booking_age_group', $data['age_group']);
        }
        if ($request->user()?->must_change_password) {
            return redirect()->route('password.change')
                ->with('status', 'غيّر كلمة مرورك المؤقتة أولًا، ثم تابع من لوحتك.');
        }
        if ($request->user()?->isAdmin()) {
            return redirect()->route('admin.dashboard')
                ->with('status', 'الحجز مخصّص لأولياء الأمور؛ أنت مسجّل كمدير للمنصة.');
        }
        if ($request->user()?->isChild()) {
            return redirect()->route('learn.dashboard')
                ->with('status', 'الحجز مخصّص لأولياء الأمور؛ تابع تعلّمك من لوحتك.');
        }

        // الفئة العمرية تُرحَّل حتى إنشاء حساب الطفل فلا يعيد اختيارها.
        $request->session()->put('booking_age_group', $data['age_group']);

        if ($request->user()?->isParent()) {
            return redirect()
                ->route('parent.children.create')
                ->with('status', 'أهلًا بك! أنشئ حساب طفلك الآن — فئته العمرية مختارة مسبقًا من الحجز.');
        }

        return redirect()
            ->route('parent.register')
            ->withInput($request->only('name', 'email', 'age_group'))
            ->with('status', 'أهلًا بك! أكمل إنشاء حساب ولي الأمر — اسمك وبريدك وفئة طفلك العمرية معبّأة مسبقًا — ثم أنشئ حساب طفلك وابدأ رحلة التعلم.');
    }
}
