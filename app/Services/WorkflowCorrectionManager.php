<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CourseMapping;
use App\Models\Ftn;
use App\Models\Student;
use App\Models\WorkflowCorrection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkflowCorrectionManager
{
    public function openManual(Student $student, int $step, string $reason, int $actorId): WorkflowCorrection
    {
        if ($step < 1 || $step > 7) {
            throw ValidationException::withMessages(['step' => 'Pilih tahap journey yang dapat dikoreksi.']);
        }

        $journey = app(DeputyJourney::class)->forStudent($student, app(TransferWorkflow::class));

        if (($journey['steps'][$step]['status'] ?? null) !== 'completed') {
            throw ValidationException::withMessages(['step' => 'Tahap yang dipilih belum selesai sehingga tidak perlu dibuka kembali.']);
        }

        return $this->open($student, $step, trim($reason), $actorId, 'manual')
            ?? throw new \LogicException('A manual correction was unexpectedly skipped.');
    }

    public function openSystem(
        Student $student,
        int $step,
        string $reason,
        ?int $actorId,
        array $context = [],
    ): ?WorkflowCorrection {
        return $this->open($student, $step, $reason, $actorId, 'system', $context);
    }

    public function resolve(Student $student, int $actorId): void
    {
        WorkflowCorrection::query()
            ->where('student_id', $student->id)
            ->whereNull('resolved_at')
            ->update([
                'resolved_by' => $actorId,
                'resolved_at' => now(),
                'updated_at' => now(),
            ]);
    }

    private function open(
        Student $student,
        int $step,
        string $reason,
        ?int $actorId,
        string $source,
        array $context = [],
    ): ?WorkflowCorrection {
        return DB::transaction(function () use ($student, $step, $reason, $actorId, $source, $context): ?WorkflowCorrection {
            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            $activeCorrection = WorkflowCorrection::query()
                ->where('student_id', $lockedStudent->id)
                ->whereNull('resolved_at')
                ->lockForUpdate()
                ->latest('opened_at')
                ->first();

            if ($activeCorrection !== null && $step >= $activeCorrection->step) {
                if ($source === 'system') {
                    return null;
                }

                throw ValidationException::withMessages([
                    'correction' => 'Koreksi hanya dapat dipindahkan ke tahap yang lebih awal. Selesaikan koreksi aktif terlebih dahulu.',
                ]);
            }

            $transcript = $lockedStudent->transcript()->with('courses')->first();
            $mappingSnapshot = CourseMapping::query()
                ->where('student_id', $lockedStudent->id)
                ->with(['transcriptCourse', 'binusCourse'])
                ->get()
                ->map(fn (CourseMapping $mapping): array => [
                    'course_code' => $mapping->transcriptCourse?->course_code,
                    'binus_course_code' => $mapping->binusCourse?->code,
                    'sks' => $mapping->binusCourse?->sks,
                    'confirmed_at' => $mapping->confirmed_at?->toIso8601String(),
                ])->all();
            $previousFtNIds = Ftn::query()
                ->where('student_id', $lockedStudent->id)
                ->where('status', 'generated')
                ->pluck('id')
                ->all();
            $context = $context + [
                'transcript_version' => $transcript?->version,
                'transcript_snapshot' => $transcript?->courses->map(fn ($course): array => [
                    'course_code' => $course->course_code,
                    'credits' => (float) $course->credits,
                    'original_grade' => $course->original_grade,
                    'review_decision' => $course->review_decision,
                    'review_note' => $course->review_note,
                    'duplicate_status' => $course->duplicate_status,
                    'is_additional' => $course->is_additional,
                    'transfer_eligible' => $course->transfer_eligible,
                ])->values()->all() ?? [],
                'mapping_snapshot' => $mappingSnapshot,
                'invalidated_ftn_ids' => $previousFtNIds,
            ];

            $correction = WorkflowCorrection::create([
                'student_id' => $lockedStudent->id,
                'step' => $step,
                'reason' => $reason,
                'source' => $source,
                'opened_by' => $actorId,
                'opened_at' => now(),
                'context' => $context,
            ]);

            if ($activeCorrection !== null) {
                $activeContext = $activeCorrection->context ?? [];
                $activeContext['superseded_by_correction_id'] = $correction->id;
                $activeContext['superseded_by_step'] = $step;
                $activeContext['superseded_reason'] = $reason;
                $activeCorrection->update([
                    'resolved_by' => $actorId,
                    'resolved_at' => now(),
                    'context' => $activeContext,
                ]);
                AuditLog::create([
                    'actor_id' => $actorId,
                    'student_id' => $lockedStudent->id,
                    'action' => 'workflow.correction.superseded',
                    'details' => [
                        'previous_correction_id' => $activeCorrection->id,
                        'correction_id' => $correction->id,
                        'previous_step' => $activeCorrection->step,
                        'step' => $step,
                        'reason' => $reason,
                    ],
                ]);
            }

            if ($step <= 2) {
                $previousStatus = $lockedStudent->status;
                $lockedStudent->update(['status' => 'active']);
                if ($previousStatus !== 'active') {
                    AuditLog::create([
                        'actor_id' => $actorId,
                        'student_id' => $lockedStudent->id,
                        'action' => 'student.status_changed',
                        'details' => [
                            'from' => $previousStatus,
                            'to' => 'active',
                            'correction_id' => $correction->id,
                        ],
                    ]);
                }
            }

            if ($step <= 3 && $transcript !== null) {
                $transcript->update(['confirmed_at' => null]);
            }

            if ($step <= 4 && $transcript !== null) {
                $transcript->update([
                    'additional_reviewed_by' => null,
                    'additional_reviewed_at' => null,
                    'additional_review_note' => null,
                ]);
            }

            if ($step <= 5 && $transcript !== null) {
                $transcript->courses()->update([
                    'transfer_eligible' => null,
                    'transfer_eligibility_note' => null,
                ]);
            }

            if ($step <= 5) {
                CourseMapping::where('student_id', $lockedStudent->id)->update([
                    'confirmed_by' => null,
                    'confirmed_at' => null,
                ]);
            }

            if ($step <= 6 && $transcript !== null) {
                $transcript->update([
                    'conversion_confirmed_by' => null,
                    'conversion_confirmed_at' => null,
                    'conversion_university_rule_id' => null,
                ]);
            }

            Ftn::where('student_id', $lockedStudent->id)
                ->where('status', 'generated')
                ->update([
                    'status' => 'invalidated',
                    'invalidated_at' => now(),
                    'invalidation_reason' => $reason,
                    'updated_at' => now(),
                ]);

            AuditLog::create([
                'actor_id' => $actorId,
                'student_id' => $lockedStudent->id,
                'action' => $source === 'system' ? 'workflow.correction.system_opened' : 'workflow.correction.opened',
                'details' => [
                    'correction_id' => $correction->id,
                    'step' => $step,
                    'reason' => $reason,
                    'context' => $context,
                ],
            ]);

            return $correction;
        });
    }
}
