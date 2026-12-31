<?php

namespace Database\Seeders;

use App\Models\BinusCourse;
use App\Models\CourseMapping;
use App\Models\CourseSubmission;
use App\Models\Ftn;
use App\Models\GradeTransferRule;
use App\Models\Student;
use App\Models\Transcript;
use App\Models\University;
use App\Models\UniversityRule;
use App\Models\User;
use App\Services\TransferWorkflow;
use App\Support\PresentationStudents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PresentationSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing') || ! config('app.presentation_demo')) {
            throw new RuntimeException('Aktifkan PRESENTATION_DEMO hanya pada lingkungan local/testing.');
        }

        DB::transaction(function (): void {
            $advisor = User::firstOrCreate(['email' => 'advisor.demo@example.test'], [
                'name' => 'Student Advisor Demo', 'password' => 'Advisor@2026', 'role' => 'student_advisor',
            ]);
            $deputy = User::firstOrCreate(['email' => 'deputy.head.demo@example.test'], [
                'name' => 'Deputy Head Demo', 'password' => 'Deputy@2026', 'role' => 'deputy_head',
            ]);

            $catalog = [];
            for ($i = 0; $i < 9; $i++) {
                $catalog[] = BinusCourse::firstOrCreate(
                    ['code' => 'GLOB'.(6032001 + $i * 1000)],
                    ['name' => 'Elective Course '.($i + 4), 'sks' => $i === 0 ? 4 : 2, 'sort_order' => $i + 1],
                );
            }
            if (array_sum(array_map(fn ($c) => (int) $c->sks, $catalog)) !== 20) {
                throw new RuntimeException('Katalog elective harus berjumlah 20 SKS.');
            }

            foreach (PresentationStudents::records() as $record) {
                $university = University::firstOrCreate(
                    ['name' => $record['university']],
                    ['code' => $record['country'] === 'Thailand' ? 'RSU' : 'KU', 'country' => $record['country']],
                );
                if (! $university->ruleForDate('2026-08-01')) {
                    $rule = UniversityRule::create([
                        'university_id' => $university->id, 'version' => ((int) $university->rules()->max('version')) + 1,
                        'minimum_credits' => $record['country'] === 'Thailand' ? 18 : 15,
                        'credit_unit' => 'Credits', 'valid_from' => '2026-08-01', 'is_current' => true,
                    ]);
                    foreach (['A' => 'A', 'B+' => 'AB', 'B' => 'B', 'C+' => 'BC', 'C' => 'C', 'F' => 'E'] as $from => $to) {
                        GradeTransferRule::create(['university_rule_id' => $rule->id, 'source_grade' => $from, 'binus_grade' => $to]);
                    }
                }
                $user = User::firstOrCreate(['email' => $record['email']], [
                    'name' => $record['name'], 'password' => 'Student'.$record['number'].'@2026', 'role' => 'student',
                ]);
                if ($user->role !== 'student') {
                    throw new RuntimeException('Email demo sudah digunakan untuk peran lain.');
                }
                if ($record['number'] > 8) {
                    continue;
                }
                if (Student::where('user_id', $user->id)->exists()
                    || Student::where('nim', $record['nim'])->where('csa_period', $record['period'])->exists()) {
                    continue;
                }

                $number = $record['number'];
                $student = Student::create([
                    'user_id' => $user->id, 'university_id' => $university->id,
                    'nim' => $record['nim'], 'name' => $record['name'], 'csa_period' => $record['period'],
                    'status' => $number <= 2 ? 'active' : 'completed',
                ]);
                $courses = [
                    ['CSE 201', 'Programming Fundamentals', 4, 'A', 'cs'],
                    ['CSE 202', 'Data Structures', 4, 'B+', 'cs'],
                    ['CSE 203', 'Database Systems', 4, 'A', 'cs'],
                    ['CSE 204', 'Computer Networks', 4, 'B', 'cs'],
                    ['GEN 201', 'Academic Communication', 3, 'B+', 'non_cs'],
                    ['GEN 202', 'Professional Ethics', 3, 'A', 'non_cs'],
                ];
                $submissions = [];
                foreach ($courses as $index => [$code, $name, $credits, $grade, $category]) {
                    $pending = $number === 1 && $index >= 4;
                    $submissions[] = CourseSubmission::create([
                        'student_id' => $student->id, 'submitted_by' => $user->id,
                        'reviewed_by' => $pending ? null : $deputy->id,
                        'course_code' => $code, 'course_name' => $name, 'credits' => $credits,
                        'category' => $category, 'status' => $pending ? 'pending' : 'approved',
                        'is_active' => true, 'submitted_at' => now()->subDays(10),
                        'decided_at' => $pending ? null : now()->subDays(8),
                        'review_note' => $pending ? null : 'Approved for presentation.',
                    ]);
                }
                if ($number <= 3) {
                    continue;
                }
                $transcript = Transcript::create([
                    'student_id' => $student->id, 'uploaded_by' => $deputy->id,
                    'file_path' => null, 'uploaded_at' => now()->subDays(6),
                    'confirmed_at' => now()->subDays(5), 'version' => 1,
                    'additional_reviewed_by' => $number >= 5 ? $deputy->id : null,
                    'additional_reviewed_at' => $number >= 5 ? now()->subDays(4) : null,
                ]);
                $transcriptCourses = [];
                foreach ($courses as $index => [$code, $name, $credits, $grade, $category]) {
                    $transcriptCourses[] = $transcript->courses()->create([
                        'course_submission_id' => $submissions[$index]->id, 'course_code' => $code,
                        'course_name' => $name, 'credits' => $credits, 'original_grade' => $grade,
                        'category' => $category, 'is_current' => true, 'duplicate_status' => 'none',
                        'requires_review' => false, 'reviewed' => false, 'is_additional' => false,
                        'transfer_eligible' => $number >= 5 ? $index < 4 : null,
                        'transfer_eligibility_note' => $number >= 5 && $index >= 4 ? 'General course, not mapped.' : null,
                    ]);
                }
                if ($number < 5) {
                    continue;
                }
                $groups = [[0, 1], [2, 3, 4], [5, 6], [7, 8]];
                foreach ($groups as $source => $indices) {
                    if ($number === 5 && $source > 0) {
                        break;
                    }
                    foreach ($indices as $index) {
                        CourseMapping::create([
                            'student_id' => $student->id, 'transcript_course_id' => $transcriptCourses[$source]->id,
                            'binus_course_id' => $catalog[$index]->id,
                            'confirmed_by' => $number >= 6 ? $deputy->id : null,
                            'confirmed_at' => $number >= 6 ? now()->subDays(3) : null,
                        ]);
                    }
                }
                if ($number >= 7) {
                    $rule = $student->universityRuleForCsaPeriod();
                    $transcript->update([
                        'conversion_confirmed_by' => $deputy->id, 'conversion_confirmed_at' => now()->subDays(2),
                        'conversion_university_rule_id' => $rule->id,
                    ]);
                }
                if ($number === 8) {
                    $this->createFtn($student, $deputy);
                }
            }
        });
    }

    private function createFtn(Student $student, User $deputy): void
    {
        $data = app(TransferWorkflow::class)->readiness($student);
        if (! $data['ready']) {
            throw new RuntimeException('FTN demo belum memenuhi seluruh prasyarat.');
        }
        $courses = $data['courses']->map(fn ($course) => [
            'code' => $course->course_code, 'name' => $course->course_name, 'credits' => (float) $course->credits,
            'original_grade' => $course->original_grade, 'converted_grade' => $data['grades']->get($course->original_grade),
            'category' => $course->category, 'is_additional' => $course->is_additional,
            'duplicate_status' => $course->duplicate_status, 'transfer_eligible' => $course->transfer_eligible,
            'binus_courses' => $data['mappings']->where('transcript_course_id', $course->id)->map(fn ($mapping) => [
                'code' => $mapping->binusCourse->code, 'name' => $mapping->binusCourse->name, 'sks' => (int) $mapping->binusCourse->sks,
            ])->values()->all(),
        ])->values()->all();
        $rule = $data['rule'];
        Ftn::create([
            'student_id' => $student->id, 'university_rule_id' => $rule->id, 'generated_by' => $deputy->id,
            'version' => 1, 'status' => 'generated', 'generated_at' => now(),
            'snapshot' => [
                'journey_version' => 1,
                'student' => ['name' => $student->name, 'nim' => $student->nim, 'period' => $student->csa_period],
                'university' => ['name' => $student->university->name, 'country' => $student->university->country],
                'rule' => ['version' => $rule->version, 'minimum_credits' => (float) $rule->minimum_credits,
                    'credit_unit' => $rule->credit_unit, 'valid_from' => $rule->valid_from->toDateString(), 'notes' => $rule->notes],
                'courses' => $courses,
                'totals' => ['taken' => $data['totalCredits'], 'additional' => $data['additionalCredits'],
                    'counted' => $data['countedCredits'], 'cs_credits' => $data['csCredits'],
                    'cs_percentage' => $data['csPercentage'], 'binus_sks' => 20],
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }
}
