<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\TranscriptCourse;
use App\Models\University;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffCourseHistoryController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'university_id' => ['nullable', 'integer', 'exists:universities,id'],
            'period' => ['nullable', 'string', 'max:50'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $query = TranscriptCourse::query()
            ->with(['transcript.student.university.rules.gradeTransferRules'])
            ->whereHas('transcript', fn ($transcriptQuery) => $transcriptQuery->whereNotNull('confirmed_at'))
            ->where('is_current', true)
            ->where('duplicate_status', '!=', 'excluded')
            ->whereHas('transcript.student', function ($studentQuery) use ($filters): void {
                if (! empty($filters['university_id'])) {
                    $studentQuery->where('university_id', $filters['university_id']);
                }

                if (! empty($filters['period'])) {
                    $studentQuery->where('csa_period', $filters['period']);
                }

                if (! empty($filters['student_id'])) {
                    $studentQuery->whereKey($filters['student_id']);
                }
            });

        if (! empty($filters['q'])) {
            $search = $filters['q'];

            $query->where(function ($courseQuery) use ($search): void {
                $courseQuery
                    ->where('course_code', 'like', "%{$search}%")
                    ->orWhere('course_name', 'like', "%{$search}%")
                    ->orWhereHas('transcript.student', function ($studentQuery) use ($search): void {
                        $studentQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('nim', 'like', "%{$search}%");
                    });
            });
        }

        return view('staff.course-history', [
            'history' => $query->orderBy('course_code')->get(),
            'filters' => $filters,
            'universities' => University::orderBy('name')->get(['id', 'name']),
            'students' => Student::orderBy('name')->get(['id', 'name', 'nim']),
            'periods' => Student::query()->distinct()->orderBy('csa_period')->pluck('csa_period'),
            'backRoute' => $request->user()->role === 'student_advisor'
                ? 'dashboard.student-advisor'
                : 'dashboard.deputy-head',
            'isDeputy' => $request->user()->role === 'deputy_head',
            'roleLabel' => $request->user()->role === 'student_advisor'
                ? 'Student Advisor'
                : 'Deputy Head',
        ]);
    }
}
