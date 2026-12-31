<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CourseSubmission;
use App\Models\Student;
use App\Services\WorkflowCorrectionManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ParticipantStatusController extends Controller
{
    public function update(Request $request, Student $student): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:nominated,active,completed'],
        ]);

        $previousStatus = $student->status;
        $nextStatus = $validated['status'];

        if ($previousStatus === $nextStatus) {
            return back()->with('status', 'Status mahasiswa tidak berubah.');
        }

        abort_if(
            $nextStatus === 'completed'
                && ($previousStatus !== 'active' || $request->user()->role !== 'deputy_head'),
            403,
            'Only the Deputy Head can mark an active participant completed.',
        );
        abort_if(
            $previousStatus === 'completed'
                && ($nextStatus !== 'active' || $request->user()->role !== 'deputy_head'),
            403,
            'Only the Deputy Head can return a completed participant to active for correction.',
        );

        if ($previousStatus === 'completed' && $nextStatus === 'active') {
            $validated = $request->validate([
                'correction_reason' => ['required', 'string', 'min:5', 'max:2000'],
            ]);
            app(WorkflowCorrectionManager::class)->openManual(
                $student,
                1,
                $validated['correction_reason'],
                (int) $request->user()->id,
            );

            return back()->with('status', "{$student->name} dibuka kembali untuk koreksi. Journey transfer perlu diproses ulang.");
        }

        DB::transaction(function () use ($request, $student, $previousStatus, $nextStatus): void {
            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            abort_unless($lockedStudent->status === $previousStatus, 409, 'Participant status changed; reload and try again.');

            if ($nextStatus === 'completed') {
                abort_unless(
                    $lockedStudent->status === 'active' && $request->user()->role === 'deputy_head',
                    403,
                    'Only the Deputy Head can mark an active participant completed.',
                );
                $pendingCount = CourseSubmission::query()
                    ->where('student_id', $lockedStudent->id)
                    ->where('status', 'pending')
                    ->where('is_active', true)
                    ->count();

                if ($pendingCount > 0) {
                    throw ValidationException::withMessages([
                        'status' => "CSA belum dapat diselesaikan: masih ada {$pendingCount} pengajuan pending.",
                    ]);
                }

                $activeCourseCodes = CourseSubmission::query()
                    ->where('student_id', $lockedStudent->id)
                    ->where('is_active', true)
                    ->whereIn('status', ['pending', 'approved'])
                    ->pluck('course_code')
                    ->map(fn (string $courseCode): string => mb_strtoupper(trim($courseCode)))
                    ->filter()
                    ->unique()
                    ->values();
                $activeCourseCount = $activeCourseCodes->count();

                if ($activeCourseCount < 4) {
                    $missingCount = 4 - $activeCourseCount;

                    throw ValidationException::withMessages([
                        'status' => "CSA belum dapat diselesaikan: rencana aktif saat ini memiliki {$activeCourseCount} course sumber berbeda; kurang {$missingCount} course.",
                    ]);
                }
            }

            $lockedStudent->update(['status' => $nextStatus]);

            AuditLog::create([
                'actor_id' => $request->user()->id,
                'student_id' => $lockedStudent->id,
                'action' => 'student.status_changed',
                'details' => [
                    'from' => $previousStatus,
                    'to' => $nextStatus,
                ],
            ]);
        });

        return back()->with(
            'status',
            $nextStatus === 'completed'
                ? "{$student->name} berhasil ditandai completed dan tersedia pada Mapping & Transfer."
                : "Status {$student->name} berhasil diubah menjadi {$nextStatus}."
        );
    }
}
