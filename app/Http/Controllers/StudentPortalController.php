<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CourseSubmission;
use App\Models\Student;
use App\Models\TranscriptCourse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StudentPortalController extends Controller
{
    public function index(Request $request): View
    {
        return $this->portalPage($request, 'dashboard');
    }

    public function courseSelection(Request $request): View
    {
        return $this->portalPage($request, 'course-selection');
    }

    public function courseHistory(Request $request): View
    {
        return $this->portalPage($request, 'course-history');
    }

    private function portalPage(Request $request, string $activePage): View
    {
        $student = $this->studentFor($request);
        $student->load('university.rules.gradeTransferRules');
        $periodStart = $student->csaPeriodStartDate();
        $studentRule = $student->universityRuleForCsaPeriod();
        $student->university->setRelation('currentRule', $studentRule);

        $submissions = $student->courseSubmissions()
            ->latest('submitted_at')
            ->latest('id')
            ->get();

        $activePlan = $submissions->filter(
            fn (CourseSubmission $submission): bool => $submission->is_active && $submission->status !== 'rejected',
        );
        $activeCourseCount = $activePlan
            ->pluck('course_code')
            ->map(fn (string $courseCode): string => mb_strtoupper(trim($courseCode)))
            ->filter()
            ->unique()
            ->count();
        $currentSubmissionByCourse = $submissions
            ->where('is_active', true)
            ->unique(fn (CourseSubmission $submission): string => mb_strtoupper(trim($submission->course_code)));
        $plannedCredits = (float) $activePlan->sum('credits');
        $csCredits = (float) $activePlan->where('category', 'cs')->sum('credits');
        $csPercentage = $plannedCredits > 0 ? round($csCredits / $plannedCredits * 100, 2) : 0;
        $minimumCredits = (float) ($studentRule?->minimum_credits ?? 0);

        $prefill = null;
        $prefillCode = mb_strtoupper(trim((string) $request->query('prefill_code', '')));
        $history = collect();

        if ($activePage === 'course-history' || ($activePage === 'course-selection' && $prefillCode !== '')) {
            $history = TranscriptCourse::query()
                ->select(['id', 'transcript_id', 'course_code', 'course_name', 'credits', 'category', 'is_additional', 'duplicate_status'])
                ->whereHas('transcript', fn ($query) => $query->whereNotNull('confirmed_at'))
                ->where('is_current', true)
                ->whereHas('transcript.student', fn ($query) => $query->where('university_id', $student->university_id))
                ->where('duplicate_status', '!=', 'excluded')
                ->with(['transcript.student:id,csa_period,university_id'])
                ->orderBy('course_code')
                ->get();
        }

        if ($prefillCode !== '') {
            $reference = $history->first(
                fn (TranscriptCourse $course): bool => mb_strtoupper($course->course_code) === $prefillCode,
            );

            if ($reference) {
                $prefill = [
                    'course_code' => $reference->course_code,
                    'course_name' => $reference->course_name,
                    'credits' => (float) $reference->credits,
                    'category' => $reference->category === 'cs' ? 'cs' : 'non_cs',
                ];
            }
        }

        return view('student.dashboard', [
            'student' => $student,
            'submissions' => $submissions,
            'plannedCredits' => $plannedCredits,
            'csCredits' => $csCredits,
            'csPercentage' => $csPercentage,
            'minimumCredits' => $minimumCredits,
            'csaPeriodValid' => $periodStart !== null,
            'pendingCount' => $submissions->where('is_active', true)->where('status', 'pending')->count(),
            'approvedCount' => $activePlan->where('status', 'approved')->count(),
            'rejectedCount' => $currentSubmissionByCourse->where('status', 'rejected')->count(),
            'rejectedActionableCount' => $student->status === 'active'
                ? $currentSubmissionByCourse->where('status', 'rejected')->count()
                : 0,
            'activeCourseCount' => $activeCourseCount,
            'missingActiveCourseCount' => max(0, 4 - $activeCourseCount),
            'history' => $history,
            'prefill' => $prefill,
            'activePage' => $activePage,
        ]);
    }

    public function storeCourse(Request $request): RedirectResponse
    {
        $student = $this->studentFor($request);
        abort_unless($student->status === 'active', 403, 'Only active students can submit courses.');

        $validated = $request->validate([
            'course_code' => ['required', 'string', 'max:50'],
            'course_name' => ['required', 'string', 'max:255'],
            'credits' => ['required', 'numeric', 'min:0.5', 'max:30'],
            'category' => ['required', 'in:cs,non_cs'],
            'schedule' => ['nullable', 'string', 'max:255'],
            'schedule_day' => ['nullable', 'string', 'in:Senin,Selasa,Rabu,Kamis,Jumat,Sabtu,Minggu'],
            'schedule_start' => ['nullable', 'date_format:H:i'],
            'schedule_end' => ['nullable', 'date_format:H:i'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $schedule = $validated['schedule'] ?? null;

        if ($request->filled('schedule_day') || $request->filled('schedule_start') || $request->filled('schedule_end')) {
            if (! $request->filled('schedule_day') || ! $request->filled('schedule_start') || ! $request->filled('schedule_end')) {
                throw ValidationException::withMessages([
                    'schedule_day' => 'Pilih hari, jam mulai, dan jam selesai untuk jadwal.',
                ]);
            }

            if ($validated['schedule_end'] <= $validated['schedule_start']) {
                throw ValidationException::withMessages([
                    'schedule_end' => 'Jam selesai harus lebih akhir dari jam mulai.',
                ]);
            }

            $schedule = $validated['schedule_day'].' '.$validated['schedule_start'].'-'.$validated['schedule_end'];
        }

        $courseCode = mb_strtoupper(trim($validated['course_code']));

        DB::transaction(function () use ($student, $request, $courseCode, $validated, $schedule): void {
            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            abort_unless($lockedStudent->status === 'active', 403, 'Only active students can submit courses.');

            if ($this->hasActiveCourse($lockedStudent, $courseCode)) {
                throw ValidationException::withMessages([
                    'course_code' => 'This course is already in your active plan.',
                ]);
            }

            $lockedStudent->courseSubmissions()->create([
                'submitted_by' => $request->user()->id,
                'course_code' => $courseCode,
                'course_name' => $validated['course_name'],
                'credits' => $validated['credits'],
                'category' => $validated['category'],
                'schedule' => $schedule,
                'description' => $validated['description'] ?? null,
                'status' => 'pending',
                'is_active' => true,
                'submitted_at' => now(),
            ]);
        });

        return redirect()
            ->route('student.course-selection')
            ->with('status', 'Course submitted for Deputy Head review.');
    }

    public function withdrawCourse(Request $request, CourseSubmission $submission): RedirectResponse
    {
        $student = $this->studentFor($request);
        abort_unless($submission->student_id === $student->id, 404);
        abort_unless($student->status === 'active', 403, 'Course changes are closed after CSA is completed.');
        abort_unless($submission->status === 'pending' && $submission->is_active, 403);

        DB::transaction(function () use ($request, $student, $submission): void {
            $submission->update(['is_active' => false]);
            AuditLog::create([
                'actor_id' => $request->user()->id,
                'student_id' => $student->id,
                'action' => 'course_submission.withdrawn',
                'details' => [
                    'course_submission_id' => $submission->getKey(),
                    'course_code' => $submission->getAttribute('course_code'),
                ],
            ]);
        });

        return redirect()
            ->route('student.course-selection')
            ->with('status', 'Pending course submission withdrawn.');
    }

    public function dropCourse(Request $request, CourseSubmission $submission): RedirectResponse
    {
        $student = $this->studentFor($request);
        abort_unless($submission->student_id === $student->id, 404);
        abort_unless($student->status === 'active', 403, 'Course changes are closed after CSA is completed.');
        abort_unless($submission->status === 'approved' && $submission->is_active, 409);

        DB::transaction(function () use ($request, $submission): void {
            $submission->update([
                'is_active' => false,
                'review_note' => trim(($submission->review_note ? $submission->review_note."\n" : '').'Dropped '.now()->format('d M Y').' (add-drop). Approval retained in history.'),
            ]);

            AuditLog::create([
                'actor_id' => $request->user()->id,
                'student_id' => $submission->student_id,
                'action' => 'course_submission.dropped',
                'details' => [
                    'course_submission_id' => $submission->id,
                    'course_code' => $submission->course_code,
                ],
            ]);
        });

        return redirect()
            ->route('student.course-selection')
            ->with('status', 'Course dropped; approval remains in history.');
    }

    public function reAddCourse(Request $request, CourseSubmission $submission): RedirectResponse
    {
        $student = $this->studentFor($request);
        abort_unless($submission->student_id === $student->id, 404);
        abort_unless($student->status === 'active', 403, 'Course changes are closed after CSA is completed.');
        abort_unless($submission->status === 'approved' && ! $submission->is_active, 409);

        if ($this->hasActiveCourse($student, $submission->course_code, $submission->id)) {
            return redirect()
                ->route('student.course-selection')
                ->withErrors(['course_code' => 'This course is already in your active plan.']);
        }

        DB::transaction(function () use ($request, $submission): void {
            $submission->update([
                'is_active' => true,
                'review_note' => trim(($submission->review_note ? $submission->review_note."\n" : '').'Re-added '.now()->format('d M Y').' to the active plan.'),
            ]);

            AuditLog::create([
                'actor_id' => $request->user()->id,
                'student_id' => $submission->student_id,
                'action' => 'course_submission.re_added',
                'details' => [
                    'course_submission_id' => $submission->id,
                    'course_code' => $submission->course_code,
                ],
            ]);
        });

        return redirect()
            ->route('student.course-selection')
            ->with('status', 'Course restored to the active plan.');
    }

    private function studentFor(Request $request): Student
    {
        $student = $request->user()->student;

        abort_if($student === null, 403, 'This account is not linked to a student profile.');

        return $student;
    }

    private function hasActiveCourse(Student $student, string $courseCode, ?int $exceptSubmissionId = null): bool
    {
        $query = $student->courseSubmissions()
            ->where('is_active', true)
            ->whereIn('status', ['pending', 'approved'])
            ->whereRaw('UPPER(course_code) = ?', [mb_strtoupper(trim($courseCode))]);

        if ($exceptSubmissionId !== null) {
            $query->where('id', '!=', $exceptSubmissionId);
        }

        return $query->exists();
    }
}
