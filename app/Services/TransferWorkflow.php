<?php

namespace App\Services;

use App\Models\BinusCourse;
use App\Models\CourseMapping;
use App\Models\Student;

class TransferWorkflow
{
    public function readiness(Student $student): array
    {
        $student->load(['university.rules.gradeTransferRules', 'transcript.courses']);
        $courses = $student->transcript?->courses ?? collect();
        $mappings = CourseMapping::query()
            ->where('student_id', $student->id)
            ->with(['transcriptCourse', 'binusCourse'])
            ->get();
        $universityRule = $student->universityRuleForCsaPeriod();
        $grades = $universityRule?->gradeTransferRules->pluck('binus_grade', 'source_grade') ?? collect();
        $creditCourses = $courses->whereNotIn('duplicate_status', ['pending', 'excluded']);
        $totalCredits = (float) $creditCourses->sum('credits');
        $additionalCredits = (float) $creditCourses->where('is_additional', true)->sum('credits');
        $countedCourses = $creditCourses->where('is_additional', false);
        $countedCredits = $totalCredits - $additionalCredits;
        $csCredits = (float) $creditCourses->where('category', 'cs')->sum('credits');
        $csPercentage = $totalCredits > 0 ? round($csCredits / $totalCredits * 100, 2) : 0;
        $meetsCsCreditMinimum = $totalCredits > 0 && $csCredits >= $totalCredits / 2;
        $binusCourses = BinusCourse::orderBy('sort_order')->get();
        $mappedIds = $mappings->pluck('binus_course_id')->all();
        $mappedSks = (int) $mappings->sum(fn (CourseMapping $mapping): int => (int) $mapping->binusCourse->sks);
        $minimumCredits = (float) ($universityRule?->minimum_credits ?? 0);
        $eligibilityReviewed = $countedCourses->every(fn ($course): bool => $course->transfer_eligible !== null);
        $sourceCourses = $countedCourses->filter(fn ($course): bool => $course->transfer_eligible === true);
        $ineligibleCourses = $countedCourses->filter(fn ($course): bool => $course->transfer_eligible === false);
        $hasMinimumSourceCourses = $sourceCourses->count() >= 4;
        $mappingSksBySourceWithinLimit = $sourceCourses->every(
            fn ($course): bool => (int) $mappings
                ->where('transcript_course_id', $course->id)
                ->sum(fn (CourseMapping $mapping): int => (int) $mapping->binusCourse->sks) <= 6,
        );
        $everySourceCourseMapped = $sourceCourses->every(
            fn ($course): bool => $mappings->where('transcript_course_id', $course->id)->isNotEmpty(),
        );
        $mappingConfirmed = $mappings->isNotEmpty()
            && $mappings->every(fn (CourseMapping $mapping): bool => $mapping->confirmed_at !== null);
        $conversionConfirmed = $student->transcript?->conversion_confirmed_at !== null
            && $student->transcript?->conversion_university_rule_id === $universityRule?->id;

        $checks = [
            [
                'key' => 'transcript_confirmed',
                'label' => 'Transcript uploaded and confirmed',
                'ok' => $student->transcript?->confirmed_at !== null,
                'reason' => 'Unggah transkrip dan selesaikan pemeriksaan sebelum konfirmasi.',
            ],
            [
                'key' => 'unapproved_courses_reviewed',
                'label' => 'Courses without prior approval reviewed',
                'ok' => ! $courses->contains(fn ($course): bool => $course->requires_review
                    && (! $course->reviewed || $course->review_decision === null || trim((string) $course->review_note) === '')),
                'reason' => 'Catat keputusan dan alasan review untuk setiap course Requires Review.',
            ],
            [
                'key' => 'duplicates_resolved',
                'label' => 'Duplicate course codes resolved',
                'ok' => ! $courses->contains(fn ($course): bool => $course->duplicate_status === 'pending'),
                'reason' => 'Selesaikan seluruh kelompok kode course duplikat.',
            ],
            [
                'key' => 'additional_reviewed',
                'label' => 'Additional course review confirmed',
                'ok' => $student->transcript?->additional_reviewed_at !== null,
                'reason' => 'Konfirmasi pemeriksaan additional course, termasuk pilihan No Additional Course.',
            ],
            [
                'key' => 'minimum_credits',
                'label' => 'Counted credits meet university minimum',
                'ok' => $minimumCredits > 0 && $countedCredits >= $minimumCredits,
                'reason' => 'Kredit setelah pengurangan additional belum memenuhi minimum universitas.',
            ],
            [
                'key' => 'cs_credit_minimum',
                'label' => 'At least 50% of all transcript credits are CS-related',
                'ok' => $meetsCsCreditMinimum,
                'reason' => 'Rasio kredit CS belum memenuhi minimum 50%.',
            ],
            [
                'key' => 'gts_coverage',
                'label' => 'All counted transcript grades are covered by GTS effective for the CSA period',
                'ok' => $universityRule !== null && ! $creditCourses->contains(fn ($course): bool => ! $grades->has($course->original_grade)),
                'reason' => 'GTS untuk periode CSA belum tersedia atau belum mencakup seluruh nilai transkrip.',
            ],
            [
                'key' => 'eligibility_reviewed',
                'label' => 'Transfer eligibility reviewed for every counted course',
                'ok' => $eligibilityReviewed,
                'reason' => 'Tetapkan kelayakan transfer secara manual untuk setiap course yang diperhitungkan.',
            ],
            [
                'key' => 'eligible_courses_mapped',
                'label' => 'Every eligible source course has at least one BINUS elective match',
                'ok' => $eligibilityReviewed && $everySourceCourseMapped,
                'reason' => 'Petakan seluruh course yang dinyatakan eligible.',
            ],
            [
                'key' => 'mapping_complete',
                'label' => 'All BINUS courses mapped exactly once (20 SKS)',
                'ok' => $binusCourses->count() === 9
                    && $hasMinimumSourceCourses
                    && $mappingSksBySourceWithinLimit
                    && count($mappedIds) === 9
                    && count(array_unique($mappedIds)) === 9
                    && $mappedSks === 20,
                'reason' => 'Mapping harus menggunakan minimal 4 course sumber, tepat 9 elective BINUS, dan 20 SKS tanpa elective berulang.',
            ],
            [
                'key' => 'mapping_confirmed',
                'label' => 'Mapping confirmed',
                'ok' => $mappingConfirmed,
                'reason' => 'Konfirmasi mapping setelah seluruh pemeriksaan mapping terpenuhi.',
            ],
            [
                'key' => 'conversion_confirmed',
                'label' => 'Grade conversion confirmed for the applicable GTS version',
                'ok' => $conversionConfirmed,
                'reason' => 'Periksa hasil konversi otomatis lalu konfirmasi dengan GTS yang berlaku.',
            ],
        ];

        return [
            'checks' => $checks,
            'ready' => collect($checks)->every(fn (array $check): bool => $check['ok']),
            'courses' => $courses,
            'creditCourses' => $creditCourses,
            'countedCourses' => $countedCourses,
            'sourceCourses' => $sourceCourses,
            'ineligibleCourses' => $ineligibleCourses,
            'eligibilityReviewed' => $eligibilityReviewed,
            'mappingConfirmed' => $mappingConfirmed,
            'conversionConfirmed' => $conversionConfirmed,
            'mappings' => $mappings,
            'binusCourses' => $binusCourses,
            'totalCredits' => $totalCredits,
            'additionalCredits' => $additionalCredits,
            'countedCredits' => $countedCredits,
            'csCredits' => $csCredits,
            'csPercentage' => $csPercentage,
            'minimumCredits' => $minimumCredits,
            'rule' => $universityRule,
            'grades' => $grades,
        ];
    }
}
