<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\University;
use App\Services\TransferWorkflow;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentAdvisorPortalController extends Controller
{
    public function index(Request $request): View
    {
        $importPreview = $request->session()->get('advisor_import_preview', []);
        $importablePreviewRows = is_array($importPreview)
            ? collect($importPreview)->whereIn('status', ['valid', 'new'])->count()
            : 0;
        $duplicatePreviewRows = is_array($importPreview)
            ? collect($importPreview)->where('status', 'duplicate')->count()
            : 0;
        $invalidPreviewRows = is_array($importPreview)
            ? collect($importPreview)->whereIn('status', ['missing', 'invalid'])->count()
            : 0;

        return view('advisor.dashboard', [
            'participantCount' => Student::count(),
            'nominatedCount' => Student::where('status', 'nominated')->count(),
            'activeCount' => Student::where('status', 'active')->count(),
            'completedCount' => Student::where('status', 'completed')->count(),
            'universityCount' => University::count(),
            'importablePreviewRows' => $importablePreviewRows,
            'duplicatePreviewRows' => $duplicatePreviewRows,
            'invalidPreviewRows' => $invalidPreviewRows,
        ]);
    }

    public function participants(TransferWorkflow $transferWorkflow): View
    {
        $students = Student::query()
            ->with(['university', 'courseSubmissions', 'transcript.courses'])
            ->orderBy('name')
            ->get();

        $students->each(function (Student $student) use ($transferWorkflow): void {
            $credits = $student->status === 'completed'
                ? (float) ($transferWorkflow->readiness($student)['countedCredits'] ?? 0)
                : (float) $student->courseSubmissions
                    ->filter(fn ($submission): bool => $submission->is_active && in_array($submission->status, ['pending', 'approved'], true))
                    ->sum('credits');

            $student->setAttribute('display_credits', $credits);
        });

        return view('advisor.participants-index', [
            'students' => $students,
        ]);
    }
}
