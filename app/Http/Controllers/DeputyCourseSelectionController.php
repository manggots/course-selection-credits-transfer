<?php

namespace App\Http\Controllers;

use App\Models\CourseSubmission;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeputyCourseSelectionController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
        ]);
        $students = Student::query()
            ->whereHas('courseSubmissions')
            ->with(['university.rules.gradeTransferRules', 'courseSubmissions'])
            ->orderBy('name')
            ->get();
        $selectedStudent = $students->firstWhere('id', (int) ($filters['student_id'] ?? 0)) ?? $students->first();

        return view('deputy.course-selection', [
            'students' => $students,
            'selectedStudent' => $selectedStudent,
            'activePlan' => $selectedStudent
                ? $selectedStudent->courseSubmissions
                    ->where('is_active', true)
                    ->whereIn('status', ['pending', 'approved'])
                    ->sortBy('course_code')
                : collect(),
            'submissionHistory' => $selectedStudent
                ? $selectedStudent->courseSubmissions->sortByDesc('submitted_at')
                : collect(),
            'pendingSubmissions' => CourseSubmission::query()
                ->where('status', 'pending')
                ->where('is_active', true)
                ->whereHas('student', fn ($query) => $query->where('status', 'active'))
                ->with('student.university')
                ->orderBy('submitted_at')
                ->get(),
        ]);
    }
}
