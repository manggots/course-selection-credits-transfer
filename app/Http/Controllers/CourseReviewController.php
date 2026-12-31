<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CourseSubmission;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CourseReviewController extends Controller
{
    public function approve(Request $request, CourseSubmission $submission): RedirectResponse
    {
        $validated = $request->validate([
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->decide($request, $submission, 'approved', $validated['review_note'] ?? null);
    }

    public function reject(Request $request, CourseSubmission $submission): RedirectResponse
    {
        $validated = $request->validate([
            'review_note' => ['required', 'string', 'max:2000'],
        ]);

        return $this->decide($request, $submission, 'rejected', $validated['review_note']);
    }

    private function decide(
        Request $request,
        CourseSubmission $submission,
        string $decision,
        ?string $reviewNote,
    ): RedirectResponse {
        $returnTo = $request->validate([
            'return_to' => ['nullable', 'in:journey'],
        ])['return_to'] ?? null;

        DB::transaction(function () use ($request, $submission, $decision, $reviewNote): void {
            $student = Student::query()->lockForUpdate()->findOrFail($submission->student_id);
            $lockedSubmission = CourseSubmission::query()->lockForUpdate()->findOrFail($submission->id);

            abort_unless($student->status === 'active', 409, 'Course review is available only while the participant is active.');
            abort_unless(
                $lockedSubmission->status === 'pending' && $lockedSubmission->is_active,
                409,
                'This submission has already been reviewed.',
            );

            $lockedSubmission->update([
                'status' => $decision,
                'reviewed_by' => $request->user()->id,
                'decided_at' => now(),
                'review_note' => $reviewNote,
            ]);

            AuditLog::create([
                'actor_id' => $request->user()->id,
                'student_id' => $lockedSubmission->student_id,
                'action' => 'course_submission.'.$decision,
                'details' => [
                    'course_submission_id' => $lockedSubmission->id,
                    'course_code' => $lockedSubmission->course_code,
                ],
            ]);
        });

        $response = $returnTo === 'journey'
            ? redirect()->route('deputy.transfers.show', $submission->student_id)
            : redirect()->route('dashboard.deputy-head');

        return $response->with('status', 'Course submission '.$decision.'.');
    }
}
