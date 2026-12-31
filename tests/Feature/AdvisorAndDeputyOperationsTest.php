<?php

namespace Tests\Feature;

use App\Models\BinusCourse;
use App\Models\CourseMapping;
use App\Models\CourseSubmission;
use App\Models\Ftn;
use App\Models\Student;
use App\Models\Transcript;
use App\Models\TranscriptCourse;
use App\Models\University;
use App\Models\User;
use App\Models\WorkflowCorrection;
use App\Services\DeputyJourney;
use App\Services\TransferWorkflow;
use App\Services\WorkflowCorrectionManager;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdvisorAndDeputyOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_advisor_can_preview_and_confirm_participant_csv_import(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $advisor = User::where('email', 'advisor.demo@example.test')->firstOrFail();
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $this->assertDatabaseCount('students', 5);
        $this->assertSame(2, Student::where('status', 'active')->count());
        $this->assertSame(3, Student::where('status', 'completed')->count());
        $csv = "NIM,Student Name,CSA Period,Destination University,Country\n"
            ."2502090123,Fajar Nugroho,Odd 2026/2027,Rangsit University,Thailand\n"
            ."2502090123,Duplicate Person,Odd 2026/2027,Rangsit University,Thailand\n"
            .",Missing Student,Odd 2026/2027,Korea University,South Korea\n"
            ."2502090125,Invalid Period,Spring 2026/2027,New University,Thailand\n"
            ."2502090124,Intan Permata Sari,Odd 2026/2027,Universiti Malaya,Malaysia\n";

        $this->actingAs($advisor)
            ->post(route('student-advisor.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('participants.csv', $csv),
            ])
            ->assertRedirect(route('participants.import'));

        Student::query()->orderBy('id')->firstOrFail()->update(['status' => 'nominated']);

        $this->get(route('participants.import'))
            ->assertOk()
            ->assertSee('Duplicate')
            ->assertSee('Invalid')
            ->assertSee('Universiti Malaya')
            ->assertSee('Upload file peserta');

        $this->get(route('dashboard.student-advisor'))
            ->assertOk()
            ->assertDontSee('Preview import')
            ->assertSee('data-sidebar-toggle', false)
            ->assertSee('id="portal-sidebar"', false)
            ->assertSee('CSA Cohort Overview')
            ->assertSee('Ringkasan peserta dan pekerjaan yang membutuhkan perhatian Student Advisor.')
            ->assertSee('2 dapat diimport · 1 duplikat · 2 tidak valid.', false)
            ->assertSee('Nominated Participants')
            ->assertSee(route('student-advisor.participants.index'), false)
            ->assertDontSee('View grades')
            ->assertDontSee('Ubah status');

        $this->get(route('student-advisor.participants.index'))
            ->assertOk()
            ->assertSee('View grades')
            ->assertSee('Ubah status')
            ->assertSee('Kredit terhitung')
            ->assertSee('Participant Demo RSU');

        $this->post(route('student-advisor.import.confirm'))
            ->assertRedirect(route('participants.import'));

        $this->assertDatabaseHas('students', [
            'nim' => '2502090123',
            'name' => 'Fajar Nugroho',
            'csa_period' => 'Odd 2026/2027',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('students', [
            'nim' => '2502090124',
            'name' => 'Intan Permata Sari',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('universities', ['name' => 'Universiti Malaya']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'student.imported']);
        $this->assertDatabaseMissing('students', ['nim' => '2502090125']);
        $this->assertDatabaseCount('students', 7);

        $this->actingAs($deputy)
            ->get(route('dashboard.deputy-head'))
            ->assertOk()
            ->assertSee('Universiti Malaya belum memiliki aturan universitas/GTS aktif.');
    }

    public function test_deputy_can_create_versioned_university_rules_and_rule_changes_invalidate_ftn(): void
    {
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-19 12:00:00'));
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $university = University::where('code', 'RSU')->firstOrFail();

        $this->actingAs($deputy)
            ->get(route('universities.index'))
            ->assertOk()
            ->assertSee('Student Journey')
            ->assertSee('Add University &amp; Rules', false);

        $this->post(route('universities.store'), [
            'code' => 'UM',
            'name' => 'Universiti Malaya',
            'country' => 'Malaysia',
            'minimum_credits' => 18,
            'credit_unit' => 'UM credits',
            'valid_from' => '2026-12-01',
            'grade_rules' => "A=A\nB+=AB\nB=B\nE=E\nF=F",
            'notes' => '',
        ])->assertRedirect(route('universities.index'));

        $um = University::where('code', 'UM')->firstOrFail();
        $this->assertDatabaseHas('university_rules', [
            'university_id' => $um->id,
            'version' => 1,
            'is_current' => true,
        ]);
        $rule = $um->rules()->where('version', 1)->firstOrFail();
        $this->assertDatabaseHas('grade_transfer_rules', [
            'university_rule_id' => $rule->id,
            'source_grade' => 'F',
            'binus_grade' => 'F',
        ]);
        $this->assertDatabaseHas('grade_transfer_rules', [
            'university_rule_id' => $rule->id,
            'source_grade' => 'E',
            'binus_grade' => 'E',
        ]);
        $failedStudent = Student::create([
            'university_id' => $um->id,
            'nim' => 'UM-FAILED-001',
            'name' => 'Student with F grade',
            'csa_period' => 'Even 2026/2027',
            'status' => 'completed',
        ]);
        $failedTranscript = Transcript::create([
            'student_id' => $failedStudent->id,
            'file_path' => 'transcripts/failed.csv',
            'uploaded_at' => now(),
            'confirmed_at' => now(),
        ]);
        $failedTranscript->courses()->create([
            'course_code' => 'CS FAIL',
            'course_name' => 'Failed Course',
            'credits' => 3,
            'original_grade' => 'F',
            'category' => 'cs',
            'reviewed' => true,
        ]);
        $this->assertSame('F', app(TransferWorkflow::class)->readiness($failedStudent)['grades']->get('F'));

        $pastStudent = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();
        $futureStudent = Student::create([
            'university_id' => $university->id,
            'nim' => 'FUTURE-RSU-2027',
            'name' => 'Future Period Student',
            'csa_period' => 'Even 2026/2027',
            'status' => 'completed',
        ]);
        $futureTranscript = Transcript::create([
            'student_id' => $futureStudent->id,
            'file_path' => 'transcripts/future.csv',
            'uploaded_at' => now(),
            'confirmed_at' => now(),
        ]);
        $futureCourse = $futureTranscript->courses()->create([
            'course_code' => 'CS FUTURE',
            'course_name' => 'Future CS Course',
            'credits' => 3,
            'original_grade' => 'A',
            'category' => 'cs',
            'reviewed' => true,
        ]);
        $studentId = $futureStudent->id;
        $mapping = CourseMapping::create([
            'student_id' => $studentId,
            'transcript_course_id' => $futureCourse->id,
            'binus_course_id' => BinusCourse::firstOrFail()->id,
            'confirmed_by' => $deputy->id,
            'confirmed_at' => now(),
        ]);
        $ftn = Ftn::create([
            'student_id' => $studentId,
            'university_rule_id' => $university->currentRule->id,
            'version' => 1,
            'status' => 'generated',
            'snapshot' => ['sample' => true],
            'generated_at' => now(),
        ]);
        $pastCourse = TranscriptCourse::query()
            ->whereHas('transcript', fn ($query) => $query->where('student_id', $pastStudent->id))
            ->firstOrFail();
        $pastMapping = CourseMapping::create([
            'student_id' => $pastStudent->id,
            'transcript_course_id' => $pastCourse->id,
            'binus_course_id' => BinusCourse::orderBy('sort_order')->skip(1)->firstOrFail()->id,
            'confirmed_by' => $deputy->id,
            'confirmed_at' => now(),
        ]);
        $pastFtn = Ftn::create([
            'student_id' => $pastStudent->id,
            'university_rule_id' => $university->rules()->where('version', 1)->value('id'),
            'version' => 1,
            'status' => 'generated',
            'snapshot' => ['sample' => true],
            'generated_at' => now(),
        ]);

        $this->put(route('universities.update', $university), [
            'name' => 'Rangsit University',
            'country' => 'Thailand',
            'minimum_credits' => 19,
            'credit_unit' => 'RSU credits',
            'valid_from' => '2027-01-01',
            'grade_rules' => "A=A\nB+=AB\nB=B",
            'notes' => 'Updated rule',
        ])->assertRedirect(route('universities.index'));

        $this->assertDatabaseHas('university_rules', [
            'university_id' => $university->id,
            'version' => 3,
            'is_current' => false,
            'minimum_credits' => 19,
        ]);
        $this->assertDatabaseHas('university_rules', [
            'university_id' => $university->id,
            'version' => 2,
            'is_current' => true,
        ]);
        $this->assertDatabaseHas('ftns', [
            'id' => $ftn->id,
            'status' => 'invalidated',
            'invalidation_reason' => 'Aturan universitas diperbarui.',
        ]);
        $this->assertDatabaseHas('course_mappings', [
            'id' => $mapping->id,
            'confirmed_by' => $deputy->id,
        ]);
        $this->assertDatabaseHas('transcripts', [
            'student_id' => $futureStudent->id,
            'conversion_confirmed_at' => null,
            'conversion_university_rule_id' => null,
        ]);
        $this->assertDatabaseHas('workflow_corrections', [
            'student_id' => $futureStudent->id,
            'step' => 6,
            'source' => 'system',
        ]);
        $this->assertDatabaseHas('course_mappings', [
            'id' => $pastMapping->id,
            'confirmed_by' => $deputy->id,
        ]);
        $this->assertDatabaseHas('ftns', [
            'id' => $pastFtn->id,
            'status' => 'generated',
        ]);
        $this->assertSame(2, $university->fresh()->currentRule?->version);

        $this->actingAs($deputy)
            ->get(route('universities.index'))
            ->assertOk()
            ->assertSee('effective now')
            ->assertSee('scheduled')
            ->assertSee('Demo historical rule for the Even 2025/2026 CSA period.');
    }

    public function test_cs_credit_ratio_uses_entire_transcript_when_additional_flag_changes(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();
        $transcript = $student->transcript()->firstOrFail();
        $transcript->courses()->delete();
        $transcript->courses()->createMany([
            [
                'course_code' => 'CS 900',
                'course_name' => 'CS Credits',
                'credits' => 99,
                'original_grade' => 'A',
                'category' => 'cs',
                'reviewed' => true,
            ],
            [
                'course_code' => 'GEN 900',
                'course_name' => 'Non-CS Credits',
                'credits' => 101,
                'original_grade' => 'A',
                'category' => 'non_cs',
                'reviewed' => true,
            ],
            [
                'course_code' => 'GEN ADD',
                'course_name' => 'Additional Non-CS Credits',
                'credits' => 10,
                'original_grade' => 'A',
                'category' => 'non_cs',
                'is_additional' => true,
                'reviewed' => true,
            ],
        ]);

        $workflow = app(TransferWorkflow::class);
        $readiness = $workflow->readiness($student);
        $csCheck = collect($readiness['checks'])->firstWhere(
            'label',
            'At least 50% of all transcript credits are CS-related',
        );

        $this->assertSame(47.14, $readiness['csPercentage']);
        $this->assertSame(99.0, $readiness['csCredits']);
        $this->assertSame(210.0, $readiness['totalCredits']);
        $this->assertSame(10.0, $readiness['additionalCredits']);
        $this->assertSame(200.0, $readiness['countedCredits']);
        $this->assertFalse($csCheck['ok']);

        $additionalCourse = $student->transcript->courses()->where('course_code', 'GEN ADD')->firstOrFail();
        $additionalCourse->update(['is_additional' => false]);
        $this->assertSame(47.14, $workflow->readiness($student)['csPercentage']);

        $student = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();
        $student->transcript->courses()->delete();
        $student->transcript->courses()->createMany([
            [
                'course_code' => 'CS 900',
                'course_name' => 'CS Credits',
                'credits' => 100,
                'original_grade' => 'A',
                'category' => 'cs',
                'reviewed' => true,
            ],
            [
                'course_code' => 'GEN 900',
                'course_name' => 'Non-CS Credits',
                'credits' => 100,
                'original_grade' => 'A',
                'category' => 'non_cs',
                'reviewed' => true,
            ],
        ]);

        $readiness = $workflow->readiness($student);
        $csCheck = collect($readiness['checks'])->firstWhere(
            'label',
            'At least 50% of all transcript credits are CS-related',
        );

        $this->assertSame(50.0, $readiness['csPercentage']);
        $this->assertTrue($csCheck['ok']);
    }

    public function test_additional_course_is_rejected_when_remaining_credits_fall_below_minimum(): void
    {
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();
        $student->transcript->courses()->delete();
        $student->transcript->courses()->createMany([
            [
                'course_code' => 'CS 910',
                'course_name' => 'Course to mark additional',
                'credits' => 3,
                'original_grade' => 'A',
                'category' => 'cs',
                'reviewed' => true,
            ],
            [
                'course_code' => 'CS 911',
                'course_name' => 'Remaining credits',
                'credits' => 17,
                'original_grade' => 'A',
                'category' => 'cs',
                'reviewed' => true,
            ],
        ]);
        $course = $student->transcript->courses()->where('course_code', 'CS 910')->firstOrFail();

        $this->actingAs($deputy)
            ->from(route('deputy.transfers.show', $student))
            ->post(route('deputy.transfers.additional', [$student, $course]), ['is_additional' => true])
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasErrors('is_additional');

        $this->assertDatabaseHas('transcript_courses', [
            'id' => $course->id,
            'is_additional' => false,
        ]);
    }

    public function test_transfer_uses_gts_effective_on_the_first_day_of_the_csa_period(): void
    {
        $this->travelTo(Carbon::parse('2026-12-19 12:00:00'));
        $this->seed(DatabaseSeeder::class);
        $university = University::where('code', 'RSU')->firstOrFail();
        $this->assertDatabaseHas('university_rules', [
            'university_id' => $university->id,
            'version' => 1,
            'valid_from' => '2025-08-01 00:00:00',
            'valid_until' => '2026-07-31 00:00:00',
        ]);
        $futureRule = $university->rules()->create([
            'version' => 3,
            'minimum_credits' => 20,
            'credit_unit' => 'RSU credits',
            'valid_from' => '2027-01-01',
            'notes' => 'Future test rule.',
            'is_current' => true,
        ]);
        $futureRule->gradeTransferRules()->create([
            'source_grade' => 'A',
            'binus_grade' => 'E',
        ]);
        $university->rules()->where('version', 2)->update(['valid_until' => '2026-12-31']);

        $pastStudent = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();
        $oddStudent = Student::whereHas('user', fn ($query) => $query->where('email', 'student.demo@example.test'))->firstOrFail();
        $futureStudent = Student::create([
            'university_id' => $university->id,
            'nim' => 'FUTURE-RSU-2027',
            'name' => 'Future Period Student',
            'csa_period' => 'Even 2026/2027',
            'status' => 'completed',
        ]);

        $this->assertSame(2, $university->fresh()->currentRule->version);
        $this->assertSame(1, $pastStudent->universityRuleForCsaPeriod()?->version);
        $this->assertSame(2, $oddStudent->universityRuleForCsaPeriod()?->version);
        $this->assertSame(3, $futureStudent->universityRuleForCsaPeriod()?->version);
    }

    public function test_ftn_readiness_blocks_unmapped_grades_and_missing_effective_rules(): void
    {
        $this->travelTo(Carbon::parse('2026-12-19 12:00:00'));
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();
        $student->transcript->courses()->firstOrFail()->update(['original_grade' => 'UNMAPPED']);

        $readiness = app(TransferWorkflow::class)->readiness($student);
        $gtsCheck = collect($readiness['checks'])->firstWhere(
            'label',
            'All counted transcript grades are covered by GTS effective for the CSA period',
        );
        $this->assertFalse($gtsCheck['ok']);

        $this->actingAs($deputy)
            ->from(route('deputy.transfers.show', $student))
            ->post(route('deputy.transfers.generate-ftn', $student))
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasErrors('ftn');

        $university = University::where('code', 'RSU')->firstOrFail();
        $university->rules()->where('version', 2)->update(['valid_until' => '2027-01-31']);
        $noRuleStudent = Student::create([
            'university_id' => $university->id,
            'nim' => 'NO-EFFECTIVE-RULE',
            'name' => 'Student Without Effective Rule',
            'csa_period' => 'Even 2027/2028',
            'status' => 'completed',
        ]);
        Transcript::create([
            'student_id' => $noRuleStudent->id,
            'file_path' => 'transcripts/no-rule.csv',
            'uploaded_at' => now(),
            'confirmed_at' => now(),
        ]);

        $readiness = app(TransferWorkflow::class)->readiness($noRuleStudent);
        $gtsCheck = collect($readiness['checks'])->firstWhere(
            'label',
            'All counted transcript grades are covered by GTS effective for the CSA period',
        );
        $this->assertNull($readiness['rule']);
        $this->assertFalse($gtsCheck['ok']);

        $this->from(route('deputy.transfers.show', $noRuleStudent))
            ->post(route('deputy.transfers.generate-ftn', $noRuleStudent))
            ->assertRedirect(route('deputy.transfers.show', $noRuleStudent))
            ->assertSessionHasErrors('ftn');
    }

    public function test_university_rule_versions_must_be_effective_in_chronological_order(): void
    {
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $university = University::where('code', 'RSU')->firstOrFail();

        $this->from(route('universities.index'))
            ->actingAs($deputy)
            ->put(route('universities.update', $university), [
                'name' => 'Rangsit University',
                'country' => 'Thailand',
                'minimum_credits' => 19,
                'credit_unit' => 'RSU credits',
                'valid_from' => '2026-08-01',
                'grade_rules' => "A=A\nB+=AB",
                'notes' => '',
            ])
            ->assertRedirect(route('universities.index'))
            ->assertSessionHasErrors('valid_from');

        $this->assertDatabaseMissing('university_rules', [
            'university_id' => $university->id,
            'version' => 3,
        ]);
    }

    public function test_deputy_can_complete_transcript_mapping_and_generate_ftn(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = Student::create([
            'user_id' => null,
            'university_id' => University::where('code', 'RSU')->value('id'),
            'nim' => 'JOURNEY-TEST-001',
            'name' => 'Journey Test Participant',
            'csa_period' => 'Even 2025/2026',
            'status' => 'completed',
        ]);
        $csv = "Course Code,Course Name,Credits,Grade,Category\n"
            ."CS 401,Algorithms,3,A,CS\n"
            ."CS 402,Database Systems,3,B+,CS\n"
            ."CS 403,Web Systems,3,A,CS\n"
            ."CS 404,Networks,3,B+,CS\n"
            ."CS 405,Security,3,A,CS\n"
            ."GEN 401,Language,3,B+,Non-CS\n"
            ."GEN 402,Additional Seminar,3,A,Non-CS\n";

        $this->actingAs($deputy)
            ->get(route('deputy.transfers.show', $student))
            ->assertOk()
            ->assertSee('Student Journey')
            ->assertSee('Course Selection &amp; Review', false)
            ->assertSee('FTN Download');

        $this->post(route('deputy.transfers.transcript', $student), [
            'file' => UploadedFile::fake()->createWithContent('transcript.csv', $csv),
        ])->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasNoErrors();

        $courses = TranscriptCourse::whereHas('transcript', fn ($query) => $query->where('student_id', $student->id))->get();
        $this->assertCount(7, $courses, $courses->pluck('course_code')->implode(', '));
        $this->assertSame(7, $courses->where('requires_review', true)->count());

        foreach ($courses as $course) {
            $this->post(route('deputy.transfers.review-course', [$student, $course]), [
                'review_decision' => 'verified',
                'review_note' => 'Deputy reviewed the transcript row.',
            ])->assertRedirect();
        }

        $this->from(route('deputy.transfers.show', $student))
            ->post(route('deputy.transfers.confirm-transcript', $student))
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasErrors('identity_confirmed');

        $this->post(route('deputy.transfers.confirm-transcript', $student), [
            'identity_confirmed' => '1',
        ])->assertRedirect();
        $initialReadiness = app(TransferWorkflow::class)->readiness($student);
        $this->assertTrue(collect($initialReadiness['countedCourses'])->every(
            fn (TranscriptCourse $course): bool => $course->transfer_eligible === null,
        ));
        $this->assertFalse(collect($initialReadiness['checks'])->firstWhere('key', 'eligibility_reviewed')['ok']);

        $additionalCourse = $courses->firstWhere('course_code', 'GEN 402');
        $journeyBeforeAdditional = app(DeputyJourney::class)->forStudent(
            $student->fresh(),
            app(TransferWorkflow::class),
        );
        $this->assertSame('in_progress', $journeyBeforeAdditional['steps'][4]['status']);
        $this->post(route('deputy.transfers.additional', [$student, $additionalCourse]), [
            'is_additional' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('transcript_courses', [
            'id' => $additionalCourse->id,
            'is_additional' => true,
        ]);

        $readiness = app(TransferWorkflow::class)->readiness($student);
        $this->assertSame(21.0, $readiness['totalCredits']);
        $this->assertSame(3.0, $readiness['additionalCredits']);
        $this->assertSame(18.0, $readiness['countedCredits']);
        $this->post(route('deputy.transfers.confirm-additional-review', $student), [
            'review_confirmed' => '1',
            'additional_review_note' => 'Additional courses reviewed.',
        ])->assertRedirect(route('deputy.transfers.show', $student));

        $eligibilityCourses = app(TransferWorkflow::class)->readiness($student)['countedCourses'];
        $firstEligibleCourse = $eligibilityCourses->first();
        $beforeEligibility = app(TransferWorkflow::class)->readiness($student);
        $this->from(route('deputy.transfers.show', $student))
            ->post(route('deputy.transfers.eligibility', [$student, $firstEligibleCourse]), [
                'transfer_eligible' => 0,
            ])
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasErrors('transfer_eligibility_note');
        $this->post(route('deputy.transfers.eligibility', [$student, $firstEligibleCourse]), [
            'transfer_eligible' => 0,
            'transfer_eligibility_note' => 'Deputy reviewed academic transfer criteria.',
        ])->assertRedirect(route('deputy.transfers.show', $student));
        $afterIneligibility = app(TransferWorkflow::class)->readiness($student);
        $this->assertSame($beforeEligibility['countedCredits'], $afterIneligibility['countedCredits']);
        $this->assertSame($beforeEligibility['csPercentage'], $afterIneligibility['csPercentage']);
        $this->post(route('deputy.transfers.eligibility', [$student, $firstEligibleCourse]), [
            'transfer_eligible' => 1,
        ])->assertRedirect(route('deputy.transfers.show', $student));
        foreach ($eligibilityCourses->slice(1) as $sourceCourse) {
            $this->post(route('deputy.transfers.eligibility', [$student, $sourceCourse]), [
                'transfer_eligible' => 1,
            ])->assertRedirect(route('deputy.transfers.show', $student));
        }
        $binusCourses = BinusCourse::orderBy('sort_order')->get();
        $sourceCourses = app(TransferWorkflow::class)->readiness($student)['sourceCourses']->values();
        $sourceForLimit = $sourceCourses->first();
        $fourSksBinus = $binusCourses->first(fn (BinusCourse $course): bool => (int) $course->sks === 4);
        $twoSksBinus = $binusCourses->where('sks', 2)->take(2)->values();

        $this->post(route('deputy.transfers.mapping-add', [$student, $sourceForLimit]), [
            'binus_course_id' => $fourSksBinus->id,
        ])->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasNoErrors();
        $this->post(route('deputy.transfers.mapping-add', [$student, $sourceForLimit]), [
            'binus_course_id' => $twoSksBinus[0]->id,
        ])->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasNoErrors();
        $this->post(route('deputy.transfers.mapping-add', [$student, $sourceForLimit]), [
            'binus_course_id' => $fourSksBinus->id,
        ])
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasErrors('mapping');
        $this->post(route('deputy.transfers.mapping-add', [$student, $sourceCourses->get(1)]), [
            'binus_course_id' => $fourSksBinus->id,
        ])
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasErrors('mapping');
        $this->post(route('deputy.transfers.mapping-add', [$student, $sourceForLimit]), [
            'binus_course_id' => $twoSksBinus[1]->id,
        ])
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasErrors('mapping');

        CourseMapping::where('student_id', $student->id)->delete();

        $threeTwoSks = $binusCourses->where('sks', 2)->take(3)->values();
        foreach ($threeTwoSks as $binus) {
            $this->post(route('deputy.transfers.mapping-add', [$student, $sourceForLimit]), [
                'binus_course_id' => $binus->id,
            ])
                ->assertRedirect(route('deputy.transfers.show', $student))
                ->assertSessionHasNoErrors();
        }
        $this->assertSame(6, (int) CourseMapping::query()
            ->where('student_id', $student->id)
            ->where('transcript_course_id', $sourceForLimit->id)
            ->with('binusCourse')
            ->get()
            ->sum(fn (CourseMapping $mapping): int => (int) $mapping->binusCourse->sks));

        CourseMapping::where('student_id', $student->id)->delete();

        $overLimitIds = [
            $fourSksBinus->id,
            $twoSksBinus[0]->id,
            $twoSksBinus[1]->id,
        ];
        $this->post(route('deputy.transfers.mappings', $student), [
            'mappings' => [$sourceForLimit->id => $overLimitIds],
        ])
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasErrors('mappings');
        $this->post(route('deputy.transfers.mapping-confirm-step', [$student, $sourceForLimit]), [
            'binus_course_ids' => $overLimitIds,
        ])
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasErrors('mapping');

        $mappingData = [];

        foreach ($binusCourses as $index => $binusCourse) {
            $source = $sourceCourses[$index % $sourceCourses->count()];
            $mappingData[$source->id][] = $binusCourse->id;
        }

        $this->post(route('deputy.transfers.mappings', $student), ['mappings' => $mappingData])
            ->assertRedirect(route('deputy.transfers.show', $student));
        $this->assertCount(9, CourseMapping::where('student_id', $student->id)->get());
        $this->assertGreaterThan(
            1,
            CourseMapping::where('student_id', $student->id)->get()->countBy('transcript_course_id')->max(),
        );
        $this->assertTrue(collect(app(TransferWorkflow::class)->readiness($student)['checks'])
            ->firstWhere('key', 'mapping_complete')['ok']);

        $this->post(route('deputy.transfers.confirm-mapping', $student))
            ->assertRedirect(route('deputy.transfers.show', $student));
        $this->assertTrue(collect(app(TransferWorkflow::class)->readiness($student)['checks'])
            ->firstWhere('key', 'mapping_complete')['ok']);
        $this->post(route('deputy.transfers.confirm-conversion', $student), [
            'conversion_confirmed' => '1',
        ])->assertRedirect(route('deputy.transfers.show', $student));
        $this->post(route('deputy.transfers.generate-ftn', $student))
            ->assertRedirect(route('deputy.transfers.show', $student));

        $ftn = Ftn::where('student_id', $student->id)->firstOrFail();
        $this->assertSame('generated', $ftn->status);
        $this->assertSame(1, $ftn->snapshot['journey_version']);
        $this->assertSame(20, $ftn->snapshot['totals']['binus_sks']);
        $this->assertSame(21.0, (float) $ftn->snapshot['totals']['taken']);
        $this->assertSame(3.0, (float) $ftn->snapshot['totals']['additional']);
        $this->assertSame(18.0, (float) $ftn->snapshot['totals']['counted']);
        $this->assertTrue(collect($ftn->snapshot['courses'])->firstWhere('code', 'GEN 402')['is_additional']);
        $this->post(route('deputy.ftns.signature-setting'), [
            'head_of_cs_program_name' => 'Head Program Demo',
        ])->assertRedirect(route('deputy.ftns.index'));
        $this->assertDatabaseHas('ftn_signature_settings', [
            'head_of_cs_program_name' => 'Head Program Demo',
        ]);
        $this->get(route('deputy.ftns.index'))
            ->assertOk()
            ->assertSee('Signature setting')
            ->assertSee('Head Program Demo');
        $this->get(route('deputy.ftns.download', $ftn))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $download = $this->get(route('deputy.ftns.download', $ftn));
        $sourcePath = $download->getFile()->getPathname();
        $docxPath = tempnam(sys_get_temp_dir(), 'ftn_test_').'.docx';
        copy($sourcePath, $docxPath);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($docxPath) === true);
        $documentXml = $zip->getFromName('word/document.xml');
        $footerXml = $zip->getFromName('word/footer1.xml');
        $zip->close();
        @unlink($docxPath);

        $this->assertIsString($documentXml);
        $this->assertIsString($footerXml);
        $this->assertStringNotContainsString('Head Program Demo', $footerXml);
        $this->assertStringContainsString('Nama: Deputy Head Demo', $footerXml);
        $this->assertSame(2, substr_count($footerXml, 'Nama: ________________'));
        $this->assertStringContainsString('<w:tabs>', $footerXml);
        $this->assertStringContainsString("\tPrepared by,", $footerXml);
        $this->assertStringContainsString('Deputy Head of CS Program', $footerXml);
        $this->assertStringContainsString('Head of CS Program', $footerXml);
        $this->assertStringContainsString('Global Class Manager', $footerXml);
        $this->assertSame(3, substr_count($footerXml, 'Nama:'));
        $this->assertStringContainsString('w:val="000000"', $footerXml);
        $this->assertStringNotContainsString('<w:tbl', $footerXml);
        $this->assertStringNotContainsString('Tangerang', $footerXml);
        $this->assertStringContainsString('w:titlePg', $documentXml);
        $this->assertStringContainsString('Generated on:', $documentXml);
        $this->assertStringContainsString('C. Credit summary', $documentXml);
        $this->assertStringContainsString('Total credits taken:', $documentXml);
        $this->assertStringContainsString('Counted credits:', $documentXml);
        $this->assertStringContainsString('Additional Course', $documentXml);
        $this->assertStringContainsString('CS-related credits:', $documentXml);
        $this->assertStringContainsString('Applied GTS:', $documentXml);
        $this->assertStringContainsString('Rule notes:', $documentXml);

        $this->post(route('deputy.journey.reopen-correction', $student), [
            'step' => 6,
            'reason' => 'Review the grade conversion.',
        ])->assertRedirect(route('deputy.transfers.show', $student));
        $this->get(route('deputy.transfers.show', $student))
            ->assertOk()
            ->assertSee('Buka Step 3 untuk koreksi');

        $this->post(route('deputy.journey.reopen-correction', $student), [
            'step' => 3,
            'reason' => 'The source transcript grade needs correction.',
        ])->assertRedirect(route('deputy.transfers.show', $student));

        $corrections = WorkflowCorrection::where('student_id', $student->id)->orderBy('id')->get();
        $this->assertCount(2, $corrections);
        $this->assertNotNull($corrections[0]->resolved_at);
        $this->assertSame(3, $corrections[0]->context['superseded_by_step']);
        $this->assertNull($corrections[1]->resolved_at);
        $this->assertSame(3, $corrections[1]->step);
        $this->assertDatabaseHas('ftns', [
            'id' => $ftn->id,
            'status' => 'invalidated',
        ]);
        $journey = app(DeputyJourney::class)->forStudent($student->fresh(), app(TransferWorkflow::class));
        $this->assertSame('needs_rework', $journey['steps'][3]['status']);
        $this->assertSame('locked', $journey['steps'][4]['status']);
        $this->assertSame('locked', $journey['steps'][6]['status']);
    }

    public function test_csa_completion_step_is_independent_from_course_review_but_pending_blocks_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = Student::where('nim', '2502012345')->firstOrFail();
        $workflow = app(TransferWorkflow::class);
        $journey = app(DeputyJourney::class)->forStudent($student, $workflow);

        $this->assertSame('in_progress', $journey['steps'][1]['status']);
        $this->assertSame('locked', $journey['steps'][2]['status']);

        CourseSubmission::where('student_id', $student->id)
            ->where('status', 'pending')
            ->update(['is_active' => false]);

        $journey = app(DeputyJourney::class)->forStudent($student->fresh(), $workflow);

        $this->assertSame('in_progress', $journey['steps'][1]['status']);
        $this->assertSame('in_progress', $journey['steps'][2]['status']);
        $this->assertTrue($journey['steps'][2]['can_open']);
        $this->assertSame(2, $journey['current_step']);
    }

    public function test_legacy_reviewed_transcript_course_shows_form_until_decision_and_note_are_present(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();
        $course = $student->transcript->courses()->create([
            'course_code' => 'CS LEGACY REVIEW',
            'course_name' => 'Legacy review row',
            'credits' => 3,
            'original_grade' => 'B+',
            'category' => 'cs',
            'requires_review' => true,
            'reviewed' => true,
        ]);

        $this->actingAs($deputy)
            ->get(route('deputy.transfers.show', $student))
            ->assertOk()
            ->assertSee('Pilih keputusan review')
            ->assertSee('Legacy review row')
            ->assertSee('Simpan review');

        $this->post(route('deputy.transfers.review-course', [$student, $course]), [
            'review_decision' => 'discrepancy',
            'review_note' => 'Legacy review details completed.',
        ])->assertRedirect(route('deputy.transfers.show', $student));

        $this->assertDatabaseHas('transcript_courses', [
            'id' => $course->id,
            'reviewed' => true,
            'review_decision' => 'discrepancy',
            'review_note' => 'Legacy review details completed.',
        ]);
        $readiness = app(TransferWorkflow::class)->readiness($student);
        $this->assertTrue(collect($readiness['checks'])->firstWhere('key', 'unapproved_courses_reviewed')['ok']);
    }

    public function test_gts_correction_does_not_unlock_conversion_when_additional_review_is_incomplete(): void
    {
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();

        app(WorkflowCorrectionManager::class)->openSystem(
            $student,
            6,
            'GTS update requires conversion review.',
            $deputy->id,
        );

        $journey = app(DeputyJourney::class)->forStudent($student->fresh(), app(TransferWorkflow::class));
        $this->assertSame('in_progress', $journey['steps'][4]['status']);
        $this->assertSame('locked', $journey['steps'][5]['status']);
        $this->assertSame('locked', $journey['steps'][6]['status']);
        $this->assertFalse($journey['steps'][6]['can_open']);
        $this->assertSame(4, $journey['current_step']);

        $this->actingAs($deputy)
            ->post(route('deputy.transfers.confirm-conversion', $student), [
                'conversion_confirmed' => '1',
            ])
            ->assertStatus(409);
    }

    public function test_reconfirming_transcript_revalidates_dropped_course_approval(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();
        $student->courseSubmissions()->delete();
        $submission = $student->courseSubmissions()->create([
            'submitted_by' => $student->user_id,
            'course_code' => 'CS REVALIDATE',
            'course_name' => 'Revalidation Course',
            'credits' => 3,
            'category' => 'cs',
            'status' => 'approved',
            'is_active' => true,
            'submitted_at' => now(),
            'decided_at' => now(),
            'reviewed_by' => $deputy->id,
            'review_note' => 'Approved before correction.',
        ]);

        $transcript = $student->transcript()->firstOrCreate([
            'student_id' => $student->id,
        ], [
            'uploaded_by' => $deputy->id,
            'file_path' => 'transcripts/revalidate.csv',
            'uploaded_at' => now(),
            'confirmed_at' => now(),
            'version' => 1,
        ]);
        $transcript->courses()->delete();
        $transcript->update([
            'uploaded_by' => $deputy->id,
            'file_path' => 'transcripts/revalidate.csv',
            'uploaded_at' => now(),
            'confirmed_at' => now(),
        ]);
        $course = $transcript->courses()->create([
            'course_submission_id' => $submission->id,
            'course_code' => 'cs revalidate',
            'course_name' => 'Revalidation Course',
            'credits' => 3,
            'original_grade' => 'A',
            'category' => 'cs',
            'requires_review' => false,
            'reviewed' => true,
            'review_decision' => 'verified',
            'review_note' => 'Previously reviewed.',
            'reviewed_by' => $deputy->id,
            'reviewed_at' => now(),
            'is_current' => true,
            'duplicate_status' => 'none',
        ]);

        app(WorkflowCorrectionManager::class)->openManual(
            $student,
            1,
            'Recheck course approval after CSA reopened.',
            $deputy->id,
        );
        $submission->update(['is_active' => false]);

        foreach (['CS REVALIDATE 2', 'CS REVALIDATE 3', 'CS REVALIDATE 4', 'CS REVALIDATE 5'] as $courseCode) {
            $student->courseSubmissions()->create([
                'submitted_by' => $deputy->id,
                'course_code' => $courseCode,
                'course_name' => "Course {$courseCode}",
                'credits' => 3,
                'category' => 'cs',
                'status' => 'approved',
                'is_active' => true,
                'submitted_at' => now(),
                'decided_at' => now(),
                'reviewed_by' => $deputy->id,
            ]);
        }
        $this->actingAs($deputy)
            ->patch(route('staff.students.status', $student), ['status' => 'completed'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($deputy)
            ->from(route('deputy.transfers.show', $student))
            ->post(route('deputy.transfers.confirm-transcript', $student), [
                'identity_confirmed' => '1',
            ])
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasErrors('transcript');

        $course->refresh();
        $this->assertTrue($course->requires_review);
        $this->assertFalse($course->reviewed);
        $this->assertNull($course->review_decision);
        $this->assertNull($course->course_submission_id);

        $this->post(route('deputy.transfers.review-course', [$student, $course]), [
            'review_decision' => 'verified',
            'review_note' => 'Review repeated after dropped approval.',
        ])
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasNoErrors();
        $course->refresh();
        $this->assertTrue($course->reviewed);
        $this->assertTrue($course->requires_review);
        $readinessAfterReview = app(TransferWorkflow::class)->readiness($student->fresh());
        $this->assertTrue(collect($readinessAfterReview['checks'])
            ->firstWhere('key', 'unapproved_courses_reviewed')['ok']);

        $this->post(route('deputy.transfers.confirm-transcript', $student), [
            'identity_confirmed' => '1',
        ])
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('transcripts', [
            'id' => $transcript->id,
            'confirmed_at' => $transcript->fresh()->confirmed_at,
        ]);
    }

    public function test_reconfirming_transcript_keeps_matching_active_approval(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();
        $student->courseSubmissions()->delete();

        foreach (['CS REACTIVE 1', 'CS REACTIVE 2', 'CS REACTIVE 3', 'CS REACTIVE 4'] as $courseCode) {
            $student->courseSubmissions()->create([
                'submitted_by' => $deputy->id,
                'course_code' => $courseCode,
                'course_name' => "Course {$courseCode}",
                'credits' => 3,
                'category' => 'cs',
                'status' => 'approved',
                'is_active' => true,
                'submitted_at' => now(),
                'decided_at' => now(),
                'reviewed_by' => $deputy->id,
            ]);
        }

        $transcript = $student->transcript()->firstOrCreate([
            'student_id' => $student->id,
        ], [
            'uploaded_by' => $deputy->id,
            'file_path' => 'transcripts/reactive.csv',
            'uploaded_at' => now(),
            'confirmed_at' => now(),
            'version' => 1,
        ]);
        $transcript->courses()->delete();
        $transcript->update([
            'uploaded_by' => $deputy->id,
            'file_path' => 'transcripts/reactive.csv',
            'uploaded_at' => now(),
            'confirmed_at' => now(),
        ]);
        $course = $transcript->courses()->create([
            'course_submission_id' => $student->courseSubmissions()->where('course_code', 'CS REACTIVE 1')->firstOrFail()->id,
            'course_code' => 'cs reactive 1',
            'course_name' => 'Active Reapproval Course',
            'credits' => 3,
            'original_grade' => 'A',
            'category' => 'cs',
            'requires_review' => false,
            'reviewed' => true,
            'review_decision' => 'verified',
            'review_note' => 'Previous review.',
            'reviewed_by' => $deputy->id,
            'reviewed_at' => now(),
            'is_current' => true,
            'duplicate_status' => 'none',
        ]);

        app(WorkflowCorrectionManager::class)->openManual(
            $student,
            1,
            'Recheck matching active approval.',
            $deputy->id,
        );
        $this->actingAs($deputy)
            ->patch(route('staff.students.status', $student), ['status' => 'completed'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->post(route('deputy.transfers.confirm-transcript', $student), [
            'identity_confirmed' => '1',
        ])
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasNoErrors();

        $course->refresh();
        $this->assertFalse($course->requires_review);
        $this->assertSame(
            $student->courseSubmissions()->where('course_code', 'CS REACTIVE 1')->firstOrFail()->id,
            $course->course_submission_id,
        );
    }

    public function test_locked_journey_stage_rejects_backend_action(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = Student::where('nim', '2502012345')->firstOrFail();

        $this->actingAs($deputy)
            ->post(route('deputy.transfers.transcript', $student), [
                'file' => UploadedFile::fake()->createWithContent(
                    'transcript.csv',
                    "Course Code,Course Name,Credits,Grade,Category\nCS 999,Locked Stage,3,A,CS\n",
                ),
            ])
            ->assertNotFound();
    }

    public function test_duplicate_transcript_codes_block_confirmation_and_only_one_row_counts(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();
        $this->actingAs($deputy);
        $this->post(route('deputy.journey.reopen-correction', $student), [
            'step' => 3,
            'reason' => 'Duplicate transcript rows need review.',
        ])->assertRedirect(route('deputy.transfers.show', $student));
        $csv = "Course Code,Course Name,Credits,Grade,Category\n"
            ."CS 401,Algorithms Attempt One,3,A,CS\n"
            ." cs   401 ,Algorithms Attempt Two,4,B+,CS\n"
            ."CS 402,Database Systems,3,A,CS\n";

        $this->actingAs($deputy)
            ->post(route('deputy.transfers.transcript', $student), [
                'file' => UploadedFile::fake()->createWithContent('duplicates.csv', $csv),
            ])
            ->assertRedirect(route('deputy.transfers.show', $student));

        $courses = TranscriptCourse::whereHas('transcript', fn ($query) => $query->where('student_id', $student->id))
            ->where('is_current', true)
            ->orderBy('id')
            ->get();
        $this->assertDatabaseHas('transcript_revisions', [
            'transcript_id' => $student->transcript->id,
            'version' => 1,
        ]);
        $duplicates = $courses->take(2);
        $this->assertSame(['pending', 'pending'], $duplicates->pluck('duplicate_status')->all());

        foreach ($courses as $course) {
            $this->post(route('deputy.transfers.review-course', [$student, $course]), [
                'review_decision' => 'verified',
                'review_note' => 'Deputy checked this transcript entry.',
            ])->assertRedirect();
        }

        $this->from(route('deputy.transfers.show', $student))
            ->post(route('deputy.transfers.confirm-transcript', $student), ['identity_confirmed' => '1'])
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasErrors('transcript');

        $this->post(route('deputy.transfers.resolve-duplicate', [$student, $duplicates[0]]), [
            'counted_course_id' => $duplicates[1]->id,
            'resolution_note' => 'Deputy verified the repeat; count one row only.',
        ])->assertRedirect(route('deputy.transfers.show', $student));

        $this->assertDatabaseHas('transcript_courses', [
            'id' => $duplicates[0]->id,
            'duplicate_status' => 'excluded',
        ]);
        $this->assertDatabaseHas('transcript_courses', [
            'id' => $duplicates[1]->id,
            'duplicate_status' => 'counted',
            'duplicate_resolution_note' => 'Deputy verified the repeat; count one row only.',
            'duplicate_resolved_by' => $deputy->id,
        ]);

        $readiness = app(TransferWorkflow::class)->readiness($student);
        $this->assertSame(7.0, $readiness['totalCredits']);
        $this->assertSame(7.0, $readiness['countedCredits']);
        $this->assertCount(2, $readiness['countedCourses']);

        $this->post(route('deputy.transfers.confirm-transcript', $student), [
            'identity_confirmed' => '1',
        ])->assertRedirect(route('deputy.transfers.show', $student));
    }

    public function test_legacy_ftn_snapshot_without_duplicate_status_can_be_downloaded(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();
        $rule = $student->university->rules()->firstOrFail();
        $ftn = Ftn::create([
            'student_id' => $student->id,
            'university_rule_id' => $rule->id,
            'generated_by' => $deputy->id,
            'version' => 1,
            'status' => 'generated',
            'snapshot' => [
                'student' => [
                    'name' => $student->name,
                    'nim' => $student->nim,
                    'period' => $student->csa_period,
                ],
                'university' => ['name' => $student->university->name, 'country' => $student->university->country],
                'rule' => [
                    'version' => $rule->version,
                    'minimum_credits' => (float) $rule->minimum_credits,
                    'credit_unit' => $rule->credit_unit,
                    'valid_from' => $rule->valid_from->toDateString(),
                    'notes' => $rule->notes,
                ],
                'courses' => [[
                    'code' => 'CS 501',
                    'name' => 'Legacy Course',
                    'credits' => 3,
                    'original_grade' => 'A',
                    'converted_grade' => 'A',
                    'category' => 'cs',
                    'is_additional' => false,
                    'binus_courses' => [],
                ]],
                'totals' => [
                    'taken' => 3,
                    'additional' => 0,
                    'counted' => 3,
                    'cs_credits' => 3,
                    'cs_percentage' => 100,
                    'binus_sks' => 0,
                ],
                'generated_at' => now()->toIso8601String(),
            ],
            'generated_at' => now(),
        ]);

        $journey = app(DeputyJourney::class)->forStudent($student, app(TransferWorkflow::class));
        $this->assertNull($journey['valid_ftn']);
        $this->assertFalse($journey['complete']);
        $this->assertSame('in_progress', $journey['steps'][4]['status']);
        $this->assertSame('locked', $journey['steps'][7]['status']);
        $this->assertSame('locked', $journey['steps'][8]['status']);
        $this->assertCount(1, $journey['legacy_ftns']);
        $this->assertDatabaseHas('ftns', [
            'id' => $ftn->id,
            'status' => 'generated',
        ]);

        $this->actingAs($deputy)
            ->get(route('deputy.transfers.show', $student))
            ->assertOk()
            ->assertSee('FTN lama tetap tersimpan')
            ->assertSee('Unduh dokumen lama')
            ->assertSee('Journey baru sebagai selesai');

        $this->get(route('deputy.ftns.index'))
            ->assertOk()
            ->assertSee('Legacy · retained')
            ->assertSee('Download legacy FTN (.docx)');

        $this->get(route('deputy.ftns.download', $ftn))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $this->assertArrayNotHasKey('duplicate_status', $ftn->snapshot['courses'][0]);
    }

    public function test_transcript_cannot_be_confirmed_before_a_file_is_uploaded(): void
    {
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $university = University::where('code', 'RSU')->firstOrFail();
        $student = Student::create([
            'university_id' => $university->id,
            'nim' => 'NO-TRANSCRIPT',
            'name' => 'Student Without Transcript',
            'csa_period' => 'Odd 2026/2027',
            'status' => 'completed',
        ]);

        $this->from(route('deputy.transfers.show', $student))
            ->actingAs($deputy)
            ->post(route('deputy.transfers.confirm-transcript', $student), ['identity_confirmed' => '1'])
            ->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasErrors('transcript');

        $this->assertDatabaseMissing('audit_logs', [
            'student_id' => $student->id,
            'action' => 'transcript.confirmed',
        ]);
        $this->assertDatabaseMissing('transcripts', ['student_id' => $student->id]);
    }

    public function test_students_cannot_access_advisor_or_deputy_management_actions(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = User::where('email', 'student.demo@example.test')->firstOrFail();
        $university = University::firstOrFail();

        $this->actingAs($student)
            ->get(route('deputy.transfers.index'))
            ->assertForbidden();

        $this->post(route('universities.store'), [
            'code' => 'BAD',
            'name' => 'Should Not Save',
            'country' => 'Nowhere',
            'minimum_credits' => 1,
            'credit_unit' => 'credits',
            'valid_from' => now()->toDateString(),
            'grade_rules' => 'A=A',
        ])->assertForbidden();

        $this->assertDatabaseMissing('universities', ['code' => 'BAD']);
        $this->assertNotNull($university);
    }

    public function test_staff_navigation_exposes_role_specific_workflows(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $advisor = User::where('email', 'advisor.demo@example.test')->firstOrFail();
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();

        $this->actingAs($advisor)
            ->get(route('dashboard.student-advisor'))
            ->assertOk()
            ->assertSee('Universities &amp; Rules', false)
            ->assertSee('Course History')
            ->assertSee('Participants')
            ->assertDontSee('Mapping &amp; Transfer', false);

        $this->get(route('participants.import'))
            ->assertOk()
            ->assertSee('Upload file peserta')
            ->assertSee('Download template CSV');

        $this->actingAs($deputy)
            ->get(route('dashboard.deputy-head'))
            ->assertOk()
            ->assertSee('Pending Course Review')
            ->assertSee('View Details')
            ->assertSee('Student Journey')
            ->assertSee('Configuration &amp; Process Alerts', false)
            ->assertDontSee('Upload file peserta')
            ->assertDontSee('name="review_note"', false)
            ->assertSee(route('deputy.transfers.index', ['attention' => 'course_review']), false)
            ->assertSee(route('deputy.transfers.index', ['attention' => 'transcript_review']), false)
            ->assertSee('href="'.route('dashboard.deputy-head').'"', false)
            ->assertSee('href="'.route('deputy.transfers.index').'"', false)
            ->assertSee('href="'.route('deputy.course-selection').'"', false)
            ->assertSee('href="'.route('participants.import').'"', false)
            ->assertSee('href="'.route('universities.index').'"', false)
            ->assertSee('href="'.route('staff.course-history').'"', false)
            ->assertSee('href="'.route('deputy.ftns.index').'"', false)
            ->assertDontSee('dashboard#participant-import', false);

        $this->get(route('deputy.course-selection'))
            ->assertOk()
            ->assertSee('Review status by student')
            ->assertSee('Approval &amp; Change History', false)
            ->assertDontSee('name="review_note"', false)
            ->assertDontSee('name="decision"', false);

        $this->get(route('deputy.transfers.index'))
            ->assertOk()
            ->assertSee('Nama atau NIM')
            ->assertSee('stage')
            ->assertSee('attention');

        $this->get(route('universities.index'))->assertOk();
        $this->get(route('staff.course-history'))->assertOk();

        $this->get(route('deputy.ftns.index'))
            ->assertOk()
            ->assertSee('FTN Records')
            ->assertSee('Lihat versi, status, dan unduh dokumen FTN yang tersedia.');

        $this->actingAs(User::where('email', 'student.demo@example.test')->firstOrFail())
            ->get(route('participants.import'))
            ->assertForbidden();
    }
}
