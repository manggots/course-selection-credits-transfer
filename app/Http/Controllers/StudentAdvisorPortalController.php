<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\University;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentAdvisorPortalController extends Controller
{
    public function index(Request $request): View
    {
        $students = Student::query()
            ->with(['university', 'courseSubmissions', 'transcript.courses'])
            ->orderBy('name')
            ->get();

        $students->each(function (Student $student): void {
            $credits = $student->status === 'completed'
                ? (float) ($student->transcript?->courses->sum('credits') ?? 0)
                : (float) $student->courseSubmissions
                    ->filter(fn ($submission): bool => $submission->is_active && in_array($submission->status, ['pending', 'approved'], true))
                    ->sum('credits');

            $student->setAttribute('display_credits', $credits);
        });

        return view('advisor.dashboard', [
            'students' => $students,
            'activeCount' => Student::where('status', 'active')->count(),
            'completedCount' => Student::where('status', 'completed')->count(),
            'universityCount' => University::count(),
            'importPreview' => $request->session()->get('advisor_import_preview'),
        ]);
    }
}
