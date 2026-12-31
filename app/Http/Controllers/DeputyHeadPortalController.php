<?php

namespace App\Http\Controllers;

use App\Models\CourseSubmission;
use App\Models\Student;
use App\Models\TranscriptCourse;
use App\Models\University;
use App\Services\DeputyJourney;
use App\Services\TransferWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DeputyHeadPortalController extends Controller
{
    public function index(DeputyJourney $journey, TransferWorkflow $workflow): View
    {
        $students = Student::query()
            ->with(['university.rules.gradeTransferRules', 'transcript.courses'])
            ->get();
        $universities = University::with(['currentRule.gradeTransferRules'])->orderBy('name')->get();
        $alerts = [];
        $studentsNeedingActionCount = 0;
        $transcriptReviewCount = 0;

        foreach ($universities->whereNull('currentRule') as $university) {
            $alerts[] = [
                'type' => 'warning',
                'message' => $university->name.' belum memiliki aturan universitas/GTS aktif.',
                'href' => route('universities.index'),
            ];
        }

        foreach ($students as $student) {
            $state = $journey->forStudent($student, $workflow);
            $currentStatus = $state['steps'][$state['current_step']]['status'];

            if (in_array($currentStatus, ['in_progress', 'needs_rework'], true)) {
                $studentsNeedingActionCount++;
            }

            if ($state['transcript_review_required']) {
                $transcriptReviewCount++;
            }

            if ($student->status !== 'completed') {
                continue;
            }

            $periodStart = $student->csaPeriodStartDate();
            $rule = $student->universityRuleForCsaPeriod();

            if ($periodStart === null) {
                $alerts[] = [
                    'type' => 'error',
                    'message' => "{$student->name}: CSA Period tidak valid; GTS dan FTN belum dapat ditentukan.",
                    'href' => route('deputy.transfers.show', $student),
                ];

                continue;
            }

            if ($rule === null) {
                $alerts[] = [
                    'type' => 'error',
                    'message' => "{$student->name}: tidak ada versi aturan universitas/GTS yang berlaku pada awal periode CSA.",
                    'href' => route('deputy.transfers.show', $student),
                ];

                continue;
            }

            $grades = $rule->gradeTransferRules->pluck('source_grade')->all();
            $gaps = ($student->transcript?->courses ?? collect())
                ->filter(fn (TranscriptCourse $course): bool => $course->is_current
                    && $course->duplicate_status !== 'excluded'
                    && ! in_array($course->original_grade, $grades, true))
                ->count();

            if ($gaps > 0) {
                $alerts[] = [
                    'type' => 'error',
                    'message' => "{$student->name}: {$gaps} nilai transkrip belum tercakup GTS — FTN tertahan.",
                    'href' => route('deputy.transfers.show', $student),
                ];
            }
        }

        if ($alerts === []) {
            $alerts[] = ['type' => 'success', 'message' => 'Tidak ada masalah konfigurasi yang terdeteksi.', 'href' => null];
        }

        return view('deputy.dashboard', [
            'activeCount' => $students->where('status', 'active')->count(),
            'pendingCourseReviewCount' => CourseSubmission::query()
                ->where('status', 'pending')
                ->where('is_active', true)
                ->whereHas('student', fn ($query) => $query->where('status', 'active'))
                ->count(),
            'studentsNeedingActionCount' => $studentsNeedingActionCount,
            'transcriptReviewCount' => $transcriptReviewCount,
            'generatedFtnCount' => DB::table('ftns')->where('status', 'generated')->count(),
            'alerts' => $alerts,
        ]);
    }
}
