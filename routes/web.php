<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CourseReviewController;
use App\Http\Controllers\DeputyCourseSelectionController;
use App\Http\Controllers\DeputyHeadPortalController;
use App\Http\Controllers\ParticipantImportController;
use App\Http\Controllers\ParticipantStatusController;
use App\Http\Controllers\StaffCourseHistoryController;
use App\Http\Controllers\StudentAdvisorPortalController;
use App\Http\Controllers\StudentPortalController;
use App\Http\Controllers\TransferWorkflowController;
use App\Http\Controllers\UniversityRulesController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');

Route::redirect('/login/{role}', '/login')
    ->whereIn('role', ['student', 'student-advisor', 'deputy-head']);

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1')
    ->name('login.submit');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/universities', [UniversityRulesController::class, 'index'])
        ->middleware('role:student,student_advisor,deputy_head')
        ->name('universities.index');

    Route::post('/deputy-head/universities', [UniversityRulesController::class, 'store'])
        ->middleware('role:deputy_head')
        ->name('universities.store');

    Route::put('/deputy-head/universities/{university}', [UniversityRulesController::class, 'update'])
        ->middleware('role:deputy_head')
        ->name('universities.update');

    Route::get('/student/dashboard', [StudentPortalController::class, 'index'])
        ->middleware('role:student')
        ->name('dashboard.student');

    Route::get('/student/course-selection', [StudentPortalController::class, 'courseSelection'])
        ->middleware('role:student')
        ->name('student.course-selection');

    Route::get('/student/course-history', [StudentPortalController::class, 'courseHistory'])
        ->middleware('role:student')
        ->name('student.course-history');

    Route::post('/student/courses', [StudentPortalController::class, 'storeCourse'])
        ->middleware('role:student')
        ->name('student.courses.store');

    Route::post('/student/courses/{submission}/withdraw', [StudentPortalController::class, 'withdrawCourse'])
        ->middleware('role:student')
        ->name('student.courses.withdraw');

    Route::post('/student/courses/{submission}/drop', [StudentPortalController::class, 'dropCourse'])
        ->middleware('role:student')
        ->name('student.courses.drop');

    Route::post('/student/courses/{submission}/re-add', [StudentPortalController::class, 'reAddCourse'])
        ->middleware('role:student')
        ->name('student.courses.re-add');

    Route::get('/student-advisor/dashboard', [StudentAdvisorPortalController::class, 'index'])
        ->middleware('role:student_advisor')
        ->name('dashboard.student-advisor');

    Route::get('/student-advisor/participants', [StudentAdvisorPortalController::class, 'participants'])
        ->middleware('role:student_advisor')
        ->name('student-advisor.participants.index');

    Route::get('/participants/import', [ParticipantImportController::class, 'index'])
        ->middleware('role:student_advisor,deputy_head')
        ->name('participants.import');

    Route::get('/student-advisor/import-template', [ParticipantImportController::class, 'template'])
        ->middleware('role:student_advisor,deputy_head')
        ->name('student-advisor.import-template');

    Route::post('/student-advisor/import/preview', [ParticipantImportController::class, 'preview'])
        ->middleware('role:student_advisor,deputy_head')
        ->name('student-advisor.import.preview');

    Route::post('/student-advisor/import/confirm', [ParticipantImportController::class, 'confirm'])
        ->middleware('role:student_advisor,deputy_head')
        ->name('student-advisor.import.confirm');

    Route::patch('/staff/students/{student}/status', [ParticipantStatusController::class, 'update'])
        ->middleware('role:student_advisor,deputy_head')
        ->name('staff.students.status');

    Route::get('/deputy-head/dashboard', [DeputyHeadPortalController::class, 'index'])
        ->middleware('role:deputy_head')
        ->name('dashboard.deputy-head');

    Route::get('/deputy-head/course-selection', [DeputyCourseSelectionController::class, 'index'])
        ->middleware('role:deputy_head')
        ->name('deputy.course-selection');

    Route::get('/deputy-head/transfers', [TransferWorkflowController::class, 'index'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.index');

    Route::get('/deputy-head/transfers/{student}', [TransferWorkflowController::class, 'show'])
        ->whereNumber('student')
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.show');

    Route::post('/deputy-head/students/{student}/reopen-correction', [TransferWorkflowController::class, 'reopenCorrection'])
        ->middleware('role:deputy_head')
        ->name('deputy.journey.reopen-correction');

    Route::post('/deputy-head/transfers/{student}/transcript', [TransferWorkflowController::class, 'uploadTranscript'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.transcript');

    Route::post('/deputy-head/transfers/{student}/confirm-transcript', [TransferWorkflowController::class, 'confirmTranscript'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.confirm-transcript');

    Route::post('/deputy-head/transfers/{student}/courses/{course}/review', [TransferWorkflowController::class, 'reviewCourse'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.review-course');

    Route::post('/deputy-head/transfers/{student}/additional-review', [TransferWorkflowController::class, 'confirmAdditionalReview'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.confirm-additional-review');

    Route::post('/deputy-head/transfers/{student}/courses/{course}/eligibility', [TransferWorkflowController::class, 'setTransferEligibility'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.eligibility');

    Route::post('/deputy-head/transfers/{student}/courses/{course}/resolve-duplicate', [TransferWorkflowController::class, 'resolveDuplicate'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.resolve-duplicate');

    Route::post('/deputy-head/transfers/{student}/courses/{course}/additional', [TransferWorkflowController::class, 'toggleAdditional'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.additional');

    Route::post('/deputy-head/transfers/{student}/mappings', [TransferWorkflowController::class, 'saveMappings'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.mappings');

    Route::post('/deputy-head/transfers/{student}/courses/{course}/mapping-confirm', [TransferWorkflowController::class, 'confirmMappingStep'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.mapping-confirm-step');

    Route::post('/deputy-head/transfers/{student}/courses/{course}/mapping-add', [TransferWorkflowController::class, 'addMapping'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.mapping-add');

    Route::delete('/deputy-head/transfers/{student}/courses/{course}/mapping/{binusCourse}', [TransferWorkflowController::class, 'removeMapping'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.mapping-remove');

    Route::post('/deputy-head/transfers/{student}/confirm-mapping', [TransferWorkflowController::class, 'confirmMapping'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.confirm-mapping');

    Route::post('/deputy-head/transfers/{student}/confirm-conversion', [TransferWorkflowController::class, 'confirmConversion'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.confirm-conversion');

    Route::post('/deputy-head/transfers/{student}/generate-ftn', [TransferWorkflowController::class, 'generateFtn'])
        ->middleware('role:deputy_head')
        ->name('deputy.transfers.generate-ftn');

    Route::get('/deputy-head/ftn-generator', [TransferWorkflowController::class, 'ftnIndex'])
        ->middleware('role:deputy_head')
        ->name('deputy.ftns.index');

    Route::post('/deputy-head/ftn-generator/signature-setting', [TransferWorkflowController::class, 'updateFtnSignatureSetting'])
        ->middleware('role:deputy_head')
        ->name('deputy.ftns.signature-setting');

    Route::get('/deputy-head/ftns/{ftn}/download', [TransferWorkflowController::class, 'downloadFtn'])
        ->middleware('role:deputy_head')
        ->name('deputy.ftns.download');

    Route::get('/staff/course-history', [StaffCourseHistoryController::class, 'index'])
        ->middleware('role:student_advisor,deputy_head')
        ->name('staff.course-history');

    Route::post('/deputy-head/submissions/{submission}/approve', [CourseReviewController::class, 'approve'])
        ->middleware('role:deputy_head')
        ->name('deputy.submissions.approve');

    Route::post('/deputy-head/submissions/{submission}/reject', [CourseReviewController::class, 'reject'])
        ->middleware('role:deputy_head')
        ->name('deputy.submissions.reject');
});
