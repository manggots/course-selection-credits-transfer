<?php

namespace App\Services;

use App\Models\BinusCourse;
use App\Models\CourseMapping;
use App\Models\Student;

class TransferWorkflow
{
    public function readiness(Student $student): array
    {
        $student->loadMissing(['university.rules.gradeTransferRules', 'transcript.courses']);
        $courses = $student->transcript?->courses ?? collect();
        $mappings = CourseMapping::query()
            ->where('student_id', $student->id)
            ->with(['transcriptCourse', 'binusCourse'])
            ->get();
        $universityRule = $student->universityRuleForCsaPeriod();
        $grades = $universityRule?->gradeTransferRules->pluck('binus_grade', 'source_grade') ?? collect();
        $totalCredits = (float) $courses->sum('credits');
        $additionalCredits = (float) $courses->where('is_additional', true)->sum('credits');
        $countedCourses = $courses->where('is_additional', false);
        $countedCredits = $totalCredits - $additionalCredits;
        $csCredits = (float) $countedCourses->where('category', 'cs')->sum('credits');
        $csPercentage = $countedCredits > 0 ? round($csCredits / $countedCredits * 100, 2) : 0;
        $meetsCsCreditMinimum = $countedCredits > 0 && $csCredits >= $countedCredits / 2;
        $binusCourses = BinusCourse::orderBy('sort_order')->get();
        $mappedIds = $mappings->pluck('binus_course_id')->all();
        $mappedSks = (int) $mappings->sum(fn (CourseMapping $mapping): int => (int) $mapping->binusCourse->sks);
        $minimumCredits = (float) ($universityRule?->minimum_credits ?? 0);
        $sourceCourses = $courses->where('is_additional', false);
        $everySourceCourseMapped = $sourceCourses->isNotEmpty()
            && $sourceCourses->every(
                fn ($course): bool => $mappings->where('transcript_course_id', $course->id)->isNotEmpty(),
            );

        $checks = [
            ['label' => 'Transcript uploaded and confirmed', 'ok' => $student->transcript?->confirmed_at !== null],
            ['label' => 'Courses without prior approval reviewed', 'ok' => ! $courses->contains(fn ($course): bool => $course->requires_review && ! $course->reviewed)],
            ['label' => 'Counted credits meet university minimum', 'ok' => $minimumCredits > 0 && $countedCredits >= $minimumCredits],
            ['label' => 'At least 50% of counted credits are CS-related', 'ok' => $meetsCsCreditMinimum],
            ['label' => 'All transcript grades are covered by GTS effective for the CSA period', 'ok' => $universityRule !== null && ! $courses->contains(fn ($course): bool => ! $grades->has($course->original_grade))],
            ['label' => 'Every source course has at least one BINUS elective match', 'ok' => $everySourceCourseMapped],
            ['label' => 'All BINUS courses mapped exactly once (20 SKS)', 'ok' => $binusCourses->count() === 9 && count($mappedIds) === 9 && count(array_unique($mappedIds)) === 9 && $mappedSks === 20],
            ['label' => 'Mapping and grade conversion confirmed', 'ok' => $mappings->isNotEmpty() && $mappings->every(fn (CourseMapping $mapping): bool => $mapping->confirmed_at !== null)],
        ];

        return [
            'checks' => $checks,
            'ready' => collect($checks)->every(fn (array $check): bool => $check['ok']),
            'courses' => $courses,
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
