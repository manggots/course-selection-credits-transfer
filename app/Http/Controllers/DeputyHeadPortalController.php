<?php

namespace App\Http\Controllers;

use App\Models\CourseSubmission;
use App\Models\Student;
use App\Models\University;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DeputyHeadPortalController extends Controller
{
    public function index(Request $request): View
    {
        $pendingSubmissions = CourseSubmission::query()
            ->where('status', 'pending')
            ->where('is_active', true)
            ->with(['student.university.rules.gradeTransferRules', 'student.courseSubmissions'])
            ->orderBy('submitted_at')
            ->get();
        $completedStudents = Student::query()
            ->where('status', 'completed')
            ->with(['university.rules.gradeTransferRules', 'transcript.courses'])
            ->get();
        $universities = University::with(['currentRule.gradeTransferRules'])->orderBy('name')->get();
        $alerts = [];

        foreach ($universities->whereNull('currentRule') as $university) {
            $alerts[] = [
                'type' => 'warning',
                'message' => $university->name.' belum memiliki aturan universitas/GTS aktif.',
            ];
        }

        foreach ($completedStudents as $student) {
            $periodStart = $student->csaPeriodStartDate();
            $rule = $student->universityRuleForCsaPeriod();

            if ($periodStart === null) {
                $alerts[] = [
                    'type' => 'error',
                    'message' => "{$student->name}: CSA Period tidak valid; GTS dan FTN belum dapat ditentukan.",
                ];

                continue;
            }

            if ($rule === null) {
                $alerts[] = [
                    'type' => 'error',
                    'message' => "{$student->name}: tidak ada versi aturan universitas/GTS yang berlaku pada awal periode CSA.",
                ];

                continue;
            }

            $grades = $rule?->gradeTransferRules->pluck('source_grade')->all() ?? [];
            $gaps = ($student->transcript?->courses ?? collect())
                ->filter(fn ($course): bool => ! in_array($course->original_grade, $grades, true))
                ->count();

            if ($gaps > 0) {
                $alerts[] = [
                    'type' => 'error',
                    'message' => "{$student->name}: {$gaps} nilai transkrip belum tercakup GTS — FTN tertahan.",
                ];
            }
        }

        if ($pendingSubmissions->isNotEmpty()) {
            $alerts[] = [
                'type' => 'info',
                'message' => $pendingSubmissions->count().' pengajuan mata kuliah menunggu review.',
            ];
        }

        if ($alerts === []) {
            $alerts[] = ['type' => 'success', 'message' => 'Tidak ada masalah konfigurasi yang terdeteksi.'];
        }

        return view('deputy.dashboard', [
            'pendingSubmissions' => $pendingSubmissions,
            'activeCount' => Student::where('status', 'active')->count(),
            'universityCount' => University::count(),
            'generatedFtnCount' => DB::table('ftns')->where('status', 'generated')->count(),
            'universities' => $universities,
            'students' => Student::with('university')->orderBy('name')->get(),
            'alerts' => $alerts,
            'importPreview' => $request->session()->get('advisor_import_preview'),
        ]);
    }
}
