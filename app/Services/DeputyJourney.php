<?php

namespace App\Services;

use App\Models\CourseSubmission;
use App\Models\Ftn;
use App\Models\Student;
use App\Models\WorkflowCorrection;

class DeputyJourney
{
    private const STEPS = [
        1 => ['key' => 'course_selection', 'title' => 'Course Selection & Review'],
        2 => ['key' => 'csa_completion', 'title' => 'CSA Completion'],
        3 => ['key' => 'transcript', 'title' => 'Transcript Upload & Verification'],
        4 => ['key' => 'additional', 'title' => 'Additional Course Review'],
        5 => ['key' => 'mapping', 'title' => 'Course Mapping'],
        6 => ['key' => 'conversion', 'title' => 'Grade Conversion'],
        7 => ['key' => 'final_review', 'title' => 'Final Review & FTN Generation'],
        8 => ['key' => 'download', 'title' => 'FTN Download'],
    ];

    public function forStudent(Student $student, TransferWorkflow $workflow): array
    {
        $student->loadMissing(['university', 'transcript.courses']);

        $pendingCount = CourseSubmission::query()
            ->where('student_id', $student->id)
            ->where('status', 'pending')
            ->where('is_active', true)
            ->count();
        $activeCourseCount = CourseSubmission::query()
            ->where('student_id', $student->id)
            ->where('is_active', true)
            ->whereIn('status', ['pending', 'approved'])
            ->pluck('course_code')
            ->map(fn (string $courseCode): string => mb_strtoupper(trim($courseCode)))
            ->filter()
            ->unique()
            ->count();
        $missingActiveCourseCount = max(0, 4 - $activeCourseCount);
        $readiness = $workflow->readiness($student);
        $checks = collect($readiness['checks'])->keyBy('key');
        $generatedFtns = Ftn::query()
            ->where('student_id', $student->id)
            ->where('status', 'generated')
            ->orderByDesc('version')
            ->get();
        $journeyFtn = $generatedFtns->first(
            fn (Ftn $ftn): bool => (int) ($ftn->snapshot['journey_version'] ?? 0) === 1,
        );
        $validFtn = $readiness['ready'] ? $journeyFtn : null;
        $legacyFtns = $generatedFtns->filter(
            fn (Ftn $ftn): bool => ! array_key_exists('journey_version', $ftn->snapshot),
        )->values();
        $correction = WorkflowCorrection::query()
            ->where('student_id', $student->id)
            ->whereNull('resolved_at')
            ->latest('opened_at')
            ->first();

        $transcriptConfirmed = $checks->get('transcript_confirmed')['ok'] ?? false;
        $transcriptReviewed = ($checks->get('unapproved_courses_reviewed')['ok'] ?? false)
            && ($checks->get('duplicates_resolved')['ok'] ?? false);
        $transcriptReviewRequired = $student->status === 'completed'
            && $student->transcript?->confirmed_at === null
            && (! ($checks->get('unapproved_courses_reviewed')['ok'] ?? true)
                || ! ($checks->get('duplicates_resolved')['ok'] ?? true));
        $stepThreeComplete = $transcriptConfirmed && $transcriptReviewed;
        $stepFourComplete = $student->transcript?->additional_reviewed_at !== null;
        $stepFiveComplete = ($checks->get('eligibility_reviewed')['ok'] ?? false)
            && ($checks->get('eligible_courses_mapped')['ok'] ?? false)
            && ($checks->get('mapping_complete')['ok'] ?? false)
            && ($checks->get('mapping_confirmed')['ok'] ?? false);
        $stepSixComplete = ($checks->get('gts_coverage')['ok'] ?? false)
            && ($checks->get('conversion_confirmed')['ok'] ?? false);
        $stepSevenComplete = $readiness['ready'] && $validFtn !== null;

        $steps = [
            1 => $this->step(1, $student->status === 'completed' ? 'completed' : ($student->status === 'active' ? 'in_progress' : 'locked'),
                $student->status === 'nominated' ? 'Peserta harus berstatus active sebelum pengajuan dapat direview.' : null),
            2 => $this->step(2, $student->status === 'completed'
                ? 'completed'
                : ($student->status !== 'active' || $pendingCount > 0 || $activeCourseCount < 4 ? 'locked' : 'in_progress'),
                $student->status !== 'active'
                    ? 'Peserta harus berstatus active.'
                    : ($pendingCount > 0
                        ? "{$pendingCount} pengajuan pending harus direview atau ditarik terlebih dahulu."
                        : ($activeCourseCount < 4
                            ? "Rencana aktif memiliki {$activeCourseCount}/4 course sumber berbeda; kurang {$missingActiveCourseCount} course."
                            : null))),
            3 => $this->step(3, $student->status !== 'completed'
                ? 'locked'
                : ($stepThreeComplete ? 'completed' : 'in_progress'),
                $student->status !== 'completed' ? 'Selesaikan CSA terlebih dahulu.' : $this->firstFailedReason($checks, [
                    'transcript_confirmed',
                    'unapproved_courses_reviewed',
                    'duplicates_resolved',
                ])),
            4 => $this->step(4, ! $stepThreeComplete
                ? 'locked'
                : ($stepFourComplete ? 'completed' : 'in_progress'),
                ! $stepThreeComplete ? 'Konfirmasi transkrip terlebih dahulu.' : null),
            5 => $this->step(5, ! $stepFourComplete
                ? 'locked'
                : ($stepFiveComplete ? 'completed' : 'in_progress'),
                ! $stepFourComplete ? 'Konfirmasi pemeriksaan additional course terlebih dahulu.' : $this->firstFailedReason($checks, [
                    'eligibility_reviewed',
                    'eligible_courses_mapped',
                    'mapping_complete',
                    'mapping_confirmed',
                ])),
            6 => $this->step(6, ! $stepFiveComplete
                ? 'locked'
                : ($stepSixComplete ? 'completed' : 'in_progress'),
                ! $stepFiveComplete ? 'Selesaikan dan konfirmasi mapping terlebih dahulu.' : $this->firstFailedReason($checks, [
                    'gts_coverage',
                    'conversion_confirmed',
                ])),
            7 => $this->step(7, ! $stepSixComplete
                ? 'locked'
                : ($stepSevenComplete ? 'completed' : 'in_progress'),
                ! $stepSixComplete ? 'Konfirmasi hasil konversi terlebih dahulu.' : $this->firstFailedReason($checks, [
                    'minimum_credits',
                    'cs_credit_minimum',
                ])),
            8 => $this->step(8, $stepSevenComplete ? 'completed' : 'locked',
                $stepSevenComplete ? null : 'FTN valid akan tersedia setelah berhasil dibuat.'),
        ];

        if ($correction !== null) {
            $firstIncomplete = collect($steps)
                ->filter(fn (array $step, int $number): bool => $number >= $correction->step
                    && $step['status'] === 'in_progress')
                ->keys()
                ->first();

            if ($firstIncomplete !== null) {
                $steps[$firstIncomplete]['status'] = 'needs_rework';
                $steps[$firstIncomplete]['reason'] = $correction->reason;
            }
        }

        $currentStep = collect($steps)
            ->search(fn (array $step): bool => in_array($step['status'], ['needs_rework', 'in_progress'], true));
        $currentStep = $currentStep === false ? 8 : $currentStep;

        if ($student->status === 'active' && $pendingCount === 0 && $correction === null) {
            $currentStep = 2;
        }

        foreach ($steps as $number => &$step) {
            $step['number'] = $number;
            $step['can_open'] = $step['status'] !== 'locked';
            $step['active'] = $number === $currentStep;
        }
        unset($step);

        return [
            'steps' => $steps,
            'current_step' => $currentStep,
            'progress' => collect($steps)->where('status', 'completed')->count(),
            'complete' => $stepSevenComplete,
            'pending_count' => $pendingCount,
            'active_course_count' => $activeCourseCount,
            'missing_active_course_count' => $missingActiveCourseCount,
            'transcript_review_required' => $transcriptReviewRequired,
            'readiness' => $readiness,
            'valid_ftn' => $validFtn,
            'legacy_ftns' => $legacyFtns,
            'correction' => $correction,
        ];
    }

    private function step(int $number, string $status, ?string $reason = null): array
    {
        return [
            'key' => self::STEPS[$number]['key'],
            'title' => self::STEPS[$number]['title'],
            'status' => $status,
            'reason' => $reason,
        ];
    }

    private function firstFailedReason($checks, array $keys): ?string
    {
        foreach ($keys as $key) {
            $check = $checks->get($key);

            if ($check && ! $check['ok']) {
                return $check['reason'] ?? $check['label'];
            }
        }

        return null;
    }
}
