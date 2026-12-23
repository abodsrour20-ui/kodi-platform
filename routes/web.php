<?php

use App\Http\Controllers\Admin\ChallengeController as AdminChallengeController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\LessonController as AdminLessonController;
use App\Http\Controllers\Admin\LevelController as AdminLevelController;
use App\Http\Controllers\Admin\PathVersionController as AdminPathVersionController;
use App\Http\Controllers\Admin\PathwayController as AdminPathwayController;
use App\Http\Controllers\Admin\QuizController as AdminQuizController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\UserDataController as AdminUserDataController;
use App\Http\Controllers\AssessmentAttemptController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredParentController;
use App\Http\Controllers\Auth\TemporaryPasswordController;
use App\Http\Controllers\ChallengeAttemptController;
use App\Http\Controllers\ChildAvatarController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\LessonMediaController;
use App\Http\Controllers\LessonProgressController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Parent\ChildController;
use App\Http\Controllers\Public\PublicPagesController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    // معاينة المدير للصفحة العامة دون تسجيل خروج.
    if (Auth::check() && $request->query('preview') === '1' && Auth::user()->isAdmin() && Auth::user()->is_active && ! Auth::user()->must_change_password) {
        return app(PublicPagesController::class)->home();
    }
    if (Auth::check()) {
        $user = Auth::user();

        if ($user->must_change_password) {
            return redirect()->route('password.change');
        }

        return match ($user->role) {
            'admin' => redirect()->route('admin.dashboard'),
            'parent' => redirect()->route('parent.dashboard'),
            default => redirect()->route('learn.dashboard'),
        };
    }

    return app(PublicPagesController::class)->home();
})->middleware('throttle:public-pages')->name('home');

// الصفحات العامة للمنصة (واجهة تسويقية بنفس أصول Vite المبنية — لا تمس لوحات التطبيق).
Route::get('/pathways', [PublicPagesController::class, 'pathways'])->middleware('throttle:public-pages')->name('public.pathways');
Route::get('/how-it-works', [PublicPagesController::class, 'howItWorks'])->middleware('throttle:public-pages')->name('public.how-it-works');
Route::get('/placement', [PublicPagesController::class, 'placementStart'])
    ->middleware(['auth.session', 'throttle:placement'])
    ->name('placement.start');
Route::get('/booking', [PublicPagesController::class, 'booking'])->middleware('throttle:public-pages')->name('public.booking');
Route::post('/booking', [PublicPagesController::class, 'storeBooking'])
    ->middleware('throttle:booking')
    ->name('public.booking.store');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->middleware('throttle:public-pages')->name('login');
    // بلا throttle وسيط: القفل داخل المتحكم يحتسب المحاولات
    // الفاشلة فقط، فالدخول الصحيح المتكرر لا يقفل صاحبه.
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->name('login.store');

    Route::get('/parent/register', [RegisteredParentController::class, 'create'])->middleware('throttle:public-pages')->name('parent.register');
    Route::post('/parent/register', [RegisteredParentController::class, 'store'])
        ->middleware('throttle:parent-register')
        ->name('parent.register.store');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->middleware('throttle:public-pages')->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:password-email')
        ->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->middleware('throttle:public-pages')->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware(['auth', 'throttle:account-actions'])
    ->name('logout');

// auth.session: إبطال أي جلسة (بأي محرك جلسات) عند تغيير كلمة
// المرور، لا جلسات قاعدة البيانات فقط.
Route::middleware(['auth', 'auth.session', 'active', 'throttle:authenticated-pages'])->group(function () {
    Route::get('/children/{child}/avatar', [ChildAvatarController::class, 'show'])->middleware('throttle:avatar')->name('children.avatar');
    Route::get('/notifications', [NotificationController::class, 'index'])->middleware('password.change')->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->middleware(['password.change', 'throttle:account-actions'])->name('notifications.read-all');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->middleware(['password.change', 'throttle:account-actions'])->name('notifications.read');
    Route::post('/broadcast-failure', function (Request $request) {
        Log::warning('Broadcast connection failed', ['user_id' => $request->user()->id]);

        return response()->noContent();
    })->middleware(['password.change', 'throttle:broadcast-failure'])->name('broadcast.failure');

    Route::get('/password/change', [TemporaryPasswordController::class, 'edit'])
        ->name('password.change');
    Route::put('/password/change', [TemporaryPasswordController::class, 'update'])
        ->middleware('throttle:password-change')
        ->name('password.change.update');

    Route::prefix('admin')->name('admin.')->middleware(['role:admin', 'password.change'])->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('reports', [AdminReportController::class, 'index'])->name('reports.index');
        Route::get('users/export', [AdminUserDataController::class, 'export'])
            ->middleware('throttle:users-export')
            ->name('users.export');
        Route::post('users/import', [AdminUserDataController::class, 'import'])
            ->middleware('throttle:users-import')
            ->name('users.import');
        Route::resource('users', AdminUserController::class)->only(['index', 'show', 'edit', 'update']);
        Route::post('pathways/{pathway}/versions/{version}/publish', [AdminPathVersionController::class, 'publish'])
            ->name('pathways.versions.publish');
        Route::resource('pathways.versions', AdminPathVersionController::class)
            ->scoped()
            ->names([
                'index' => 'pathways.versions.index',
                'create' => 'pathways.versions.create',
                'store' => 'pathways.versions.store',
                'show' => 'pathways.versions.show',
                'edit' => 'pathways.versions.edit',
                'update' => 'pathways.versions.update',
                'destroy' => 'pathways.versions.destroy',
            ]);
        Route::resource('pathways', AdminPathwayController::class);
        Route::resource('levels', AdminLevelController::class);

        Route::get('lessons/archive', [AdminLessonController::class, 'archive'])->name('lessons.archive');
        Route::post('lessons/{id}/restore', [AdminLessonController::class, 'restore'])->name('lessons.restore');
        Route::delete('lessons/{id}/force-delete', [AdminLessonController::class, 'forceDelete'])->name('lessons.forceDelete');

        Route::resource('lessons', AdminLessonController::class);
        Route::resource('challenges', AdminChallengeController::class);
        Route::resource('quizzes', AdminQuizController::class);
    });

    Route::prefix('parent')->name('parent.')->middleware(['role:parent', 'password.change'])->group(function () {
        Route::get('/', [DashboardController::class, 'parent'])->name('dashboard');
        Route::patch('/children/{child}/status', [ChildController::class, 'updateStatus'])
            ->middleware('throttle:parent-child-ops')
            ->name('children.status');
        Route::post('/children/{child}/reset-password', [ChildController::class, 'resetPassword'])
            ->middleware('throttle:parent-child-ops')
            ->name('children.reset-password');
        Route::match(['put', 'patch'], '/children/{child}', [ChildController::class, 'update'])
            ->middleware('throttle:parent-child-ops')
            ->name('children.update');
        Route::post('/children', [ChildController::class, 'store'])
            ->middleware('throttle:child-create')
            ->name('children.store');
        Route::resource('children', ChildController::class)
            ->only(['index', 'create', 'show', 'edit'])
            ->names([
                'index' => 'children.index',
                'create' => 'children.create',
                'show' => 'children.show',
                'edit' => 'children.edit',
            ]);
        // معاينة لوحة الطفل للعرض فقط (لولي الأمر صاحب الحساب) — بلا أي تعديل.
        Route::get('/children/{child}/preview', [ChildController::class, 'preview'])
            ->name('children.preview');
    });

    Route::prefix('learn')->name('learn.')->middleware([
        'role:child,admin',
        'password.change',
    ])->group(function () {
        Route::get('/', [DashboardController::class, 'learn'])
            ->middleware('role:child')
            ->name('dashboard');
        Route::get('/lessons/{lesson}', [LessonController::class, 'show'])->name('lessons.show');
        Route::post('/lessons/{lesson}/video-progress', [LessonProgressController::class, 'updateVideo'])
            ->middleware(['role:child', 'throttle:video-progress'])
            ->name('lessons.video-progress.update');
        Route::post('/lessons/{lesson}/read', [LessonProgressController::class, 'markRead'])
            ->middleware(['role:child', 'throttle:lesson-read'])
            ->name('lessons.read.store');
        Route::post('/challenges/{challenge}/attempts', [ChallengeAttemptController::class, 'store'])
            ->middleware(['role:child', 'throttle:challenge-attempts'])
            ->name('challenges.attempts.store');
        Route::get('/assessments/{assessment}', [AssessmentAttemptController::class, 'show'])
            ->middleware('role:child')
            ->name('assessments.show');
        Route::post('/assessments/{assessment}/attempts', [AssessmentAttemptController::class, 'store'])
            ->middleware(['role:child', 'throttle:assessment-attempts'])
            ->name('assessments.attempts.store');
    });

    Route::get('/media/{media}', [LessonMediaController::class, 'show'])
        ->middleware(['role:child,admin', 'password.change', 'throttle:media'])
        ->name('media.show');
});
