<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CourseSubmission;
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
        abort_unless($submission->status === 'pending' && $submission->is_active, 409, 'This submission has already been reviewed.');

        DB::transaction(function () use ($request, $submission, $decision, $reviewNote): void {
            $submission->update([
                'status' => $decision,
                'reviewed_by' => $request->user()->id,
                'decided_at' => now(),
                'review_note' => $reviewNote,
            ]);

            AuditLog::create([
                'actor_id' => $request->user()->id,
                'student_id' => $submission->student_id,
                'action' => 'course_submission.'.$decision,
                'details' => [
                    'course_submission_id' => $submission->id,
                    'course_code' => $submission->course_code,
                ],
            ]);
        });

        return redirect()
            ->route('dashboard.deputy-head')
            ->with('status', 'Course submission '.$decision.'.');
    }
}
