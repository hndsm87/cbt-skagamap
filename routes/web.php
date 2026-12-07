<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ExamPackageController;
use App\Http\Controllers\Admin\MonitoringController;
use App\Http\Controllers\Admin\QuestionBankController;
use App\Http\Controllers\Admin\QuestionController;
use App\Http\Controllers\Admin\QuestionImportController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\SsoCallbackController;
use App\Http\Controllers\Exam\ExamEntryController;
use App\Http\Controllers\Exam\ExamRunnerController;
use App\Http\Controllers\Exam\StudentPortalController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $user = Auth::user();

    if ($user && $user->isStaff()) {
        return redirect()->route('admin.dashboard');
    }

    if ($user && $user->isStudentOnly()) {
        return session()->has('cbt_active_exam')
            ? redirect()->route('exam.entry')
            : redirect()->route('exam.portal');
    }

    return redirect()->route('login');
})->name('home');

Route::get('/sso/callback', SsoCallbackController::class)->name('sso.callback');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
});

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::prefix('admin')
    ->middleware(['auth', 'staff'])
    ->name('admin.')
    ->group(function (): void {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::post('/sync', [DashboardController::class, 'sync'])->name('sync');

        Route::resource('exam-packages', ExamPackageController::class);
        Route::get('/exam-packages/{exam_package}/preview', [ExamPackageController::class, 'preview'])
            ->name('exam-packages.preview');
        Route::post('/exam-packages/{exam_package}/schedules', [ExamPackageController::class, 'syncSchedules'])
            ->name('exam-packages.schedules.sync');
        Route::get('/exam-packages/{exam_package}/analysis', [MonitoringController::class, 'analysis'])
            ->name('exam-packages.analysis');

        Route::prefix('monitoring')->name('monitoring.')->group(function (): void {
            Route::get('/', [MonitoringController::class, 'index'])->name('index');
            Route::get('/export-excel', [MonitoringController::class, 'exportExcel'])->name('export-excel');
            Route::post('/schedules/{schedule}/reset-devices', [MonitoringController::class, 'resetScheduleDevices'])->name('schedules.reset-devices');
            Route::post('/attempts/{attempt}/reset-device', [MonitoringController::class, 'resetDevice'])->name('attempts.reset-device');
            Route::post('/attempts/{attempt}/extend-time', [MonitoringController::class, 'extendTime'])->name('attempts.extend-time');
            Route::post('/attempts/{attempt}/force-submit', [MonitoringController::class, 'forceSubmit'])->name('attempts.force-submit');
            Route::post('/attempts/{attempt}/reset-attempt', [MonitoringController::class, 'resetAttempt'])->name('attempts.reset-attempt');
            Route::get('/attempts/{attempt}/grade', [MonitoringController::class, 'gradeForm'])->name('grade');
            Route::post('/attempts/{attempt}/grade', [MonitoringController::class, 'saveGrades'])->name('grade.save');
        });

        Route::get('/question-banks/template-docx', [QuestionImportController::class, 'downloadTemplate'])
            ->name('question-banks.template-docx');

        Route::resource('question-banks', QuestionBankController::class);

        Route::prefix('question-banks/{question_bank}')->group(function (): void {
            Route::get('/import', [QuestionImportController::class, 'showForm'])->name('question-banks.import.form');
            Route::post('/import/preview', [QuestionImportController::class, 'preview'])->name('question-banks.import.preview');
            Route::post('/import/commit', [QuestionImportController::class, 'commit'])->name('question-banks.import.commit');

            Route::get('/questions/create', [QuestionController::class, 'create'])->name('question-banks.questions.create');
            Route::post('/questions', [QuestionController::class, 'store'])->name('question-banks.questions.store');
            Route::get('/questions/{question}/edit', [QuestionController::class, 'edit'])->name('question-banks.questions.edit');
            Route::put('/questions/{question}', [QuestionController::class, 'update'])->name('question-banks.questions.update');
            Route::delete('/questions/{question}', [QuestionController::class, 'destroy'])->name('question-banks.questions.destroy');
        });
    });

Route::prefix('exam')
    ->middleware('auth')
    ->name('exam.')
    ->group(function (): void {
        Route::get('/portal', [StudentPortalController::class, 'index'])->name('portal');
        Route::post('/portal/{exam_package}/unlock', [StudentPortalController::class, 'unlock'])->name('portal.unlock');
        Route::get('/join/{code}', [StudentPortalController::class, 'joinByCode'])->name('join');
    });

Route::prefix('exam')
    ->middleware(['auth', 'exam.browser'])
    ->name('exam.')
    ->group(function (): void {
        Route::get('/entry', ExamEntryController::class)->name('entry');
        Route::post('/start', [ExamRunnerController::class, 'start'])->name('start');
        Route::get('/attempts/{attempt}', [ExamRunnerController::class, 'show'])->name('attempts.show');
        Route::post('/attempts/{attempt}/answer', [ExamRunnerController::class, 'saveAnswer'])->name('attempts.answer');
        Route::post('/attempts/{attempt}/sync-batch', [ExamRunnerController::class, 'syncBatch'])->name('attempts.sync-batch');
        Route::post('/attempts/{attempt}/submit', [ExamRunnerController::class, 'submit'])->name('attempts.submit');
        Route::get('/attempts/{attempt}/result', [ExamRunnerController::class, 'result'])->name('attempts.result');
    });
