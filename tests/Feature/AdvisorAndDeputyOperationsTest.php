<?php

namespace Tests\Feature;

use App\Models\BinusCourse;
use App\Models\CourseMapping;
use App\Models\Ftn;
use App\Models\Student;
use App\Models\Transcript;
use App\Models\TranscriptCourse;
use App\Models\University;
use App\Models\User;
use App\Services\TransferWorkflow;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
            ->assertRedirect(route('dashboard.student-advisor'));

        $this->get(route('dashboard.student-advisor'))
            ->assertOk()
            ->assertSee('Duplicate')
            ->assertSee('Invalid')
            ->assertSee('Universiti Malaya')
            ->assertSee('Import CSA Participants (Excel)')
            ->assertSee('View grades');

        $this->post(route('student-advisor.import.confirm'))
            ->assertRedirect(route('dashboard.student-advisor'));

        $this->assertDatabaseHas('students', [
            'nim' => '2502090123',
            'name' => 'Fajar Nugroho',
            'csa_period' => 'Odd 2026/2027',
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
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-19 12:00:00'));
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $university = University::where('code', 'RSU')->firstOrFail();

        $this->actingAs($deputy)
            ->get(route('universities.index'))
            ->assertOk()
            ->assertSee('Add University &amp; Rules', false);

        $this->post(route('universities.store'), [
            'code' => 'UM',
            'name' => 'Universiti Malaya',
            'country' => 'Malaysia',
            'minimum_credits' => 18,
            'credit_unit' => 'UM credits',
            'valid_from' => '2026-12-01',
            'grade_rules' => "A=A\nB+=AB\nB=B",
            'notes' => '',
        ])->assertRedirect(route('universities.index'));

        $this->assertDatabaseHas('university_rules', [
            'university_id' => University::where('code', 'UM')->value('id'),
            'version' => 1,
            'is_current' => true,
        ]);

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
            'confirmed_by' => null,
            'confirmed_at' => null,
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

    public function test_cs_credit_readiness_does_not_round_up_values_below_fifty_percent(): void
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
                'course_code' => 'CS ADD',
                'course_name' => 'Additional CS Credits',
                'credits' => 10,
                'original_grade' => 'A',
                'category' => 'cs',
                'is_additional' => true,
                'reviewed' => true,
            ],
        ]);

        $workflow = app(TransferWorkflow::class);
        $readiness = $workflow->readiness($student);
        $csCheck = collect($readiness['checks'])->firstWhere(
            'label',
            'At least 50% of counted credits are CS-related',
        );

        $this->assertSame(49.5, $readiness['csPercentage']);
        $this->assertSame(210.0, $readiness['totalCredits']);
        $this->assertSame(10.0, $readiness['additionalCredits']);
        $this->assertSame(200.0, $readiness['countedCredits']);
        $this->assertFalse($csCheck['ok']);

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
            'At least 50% of counted credits are CS-related',
        );

        $this->assertSame(50.0, $readiness['csPercentage']);
        $this->assertTrue($csCheck['ok']);
    }

    public function test_transfer_uses_gts_effective_on_the_first_day_of_the_csa_period(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-19 12:00:00'));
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
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-19 12:00:00'));
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();
        $student->transcript->courses()->firstOrFail()->update(['original_grade' => 'UNMAPPED']);

        $readiness = app(TransferWorkflow::class)->readiness($student);
        $gtsCheck = collect($readiness['checks'])->firstWhere(
            'label',
            'All transcript grades are covered by GTS effective for the CSA period',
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
            'All transcript grades are covered by GTS effective for the CSA period',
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
        $student = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();
        $csv = "Course Code,Course Name,Credits,Grade,Category\n"
            ."CS 401,Algorithms,3,A,CS\n"
            ."CS 402,Database Systems,3,B+,CS\n"
            ."CS 403,Web Systems,3,A,CS\n"
            ."CS 404,Networks,3,B+,CS\n"
            ."CS 405,Security,3,A,CS\n"
            ."GEN 401,Language,3,B+,Non-CS\n";

        $this->actingAs($deputy)
            ->get(route('deputy.transfers.show', $student))
            ->assertOk()
            ->assertSee('Transcript &amp; Transfer Workflow', false);

        $this->post(route('deputy.transfers.transcript', $student), [
            'file' => UploadedFile::fake()->createWithContent('transcript.csv', $csv),
        ])->assertRedirect(route('deputy.transfers.show', $student))
            ->assertSessionHasNoErrors();

        $courses = TranscriptCourse::whereHas('transcript', fn ($query) => $query->where('student_id', $student->id))->get();
        $this->assertCount(6, $courses, $courses->pluck('course_code')->implode(', '));
        $this->assertSame(6, $courses->where('requires_review', true)->count());

        foreach ($courses as $course) {
            $this->post(route('deputy.transfers.review-course', [$student, $course]))->assertRedirect();
        }

        $this->post(route('deputy.transfers.confirm-transcript', $student))->assertRedirect();
        $binusCourses = BinusCourse::orderBy('sort_order')->get();
        $mappingData = [];

        foreach ($binusCourses as $index => $binusCourse) {
            $source = $courses[$index % $courses->count()];
            $mappingData[$source->id][] = $binusCourse->id;
        }

        $this->post(route('deputy.transfers.mappings', $student), ['mappings' => $mappingData])
            ->assertRedirect(route('deputy.transfers.show', $student));
        $this->assertCount(9, CourseMapping::where('student_id', $student->id)->get());

        $this->post(route('deputy.transfers.confirm-mapping', $student))
            ->assertRedirect(route('deputy.transfers.show', $student));
        $this->post(route('deputy.transfers.generate-ftn', $student))
            ->assertRedirect(route('deputy.ftns.index'));

        $ftn = Ftn::where('student_id', $student->id)->firstOrFail();
        $this->assertSame('generated', $ftn->status);
        $this->assertSame(20, $ftn->snapshot['totals']['binus_sks']);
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
        $this->assertStringContainsString('CS-related credits:', $documentXml);
        $this->assertStringContainsString('Applied GTS:', $documentXml);
        $this->assertStringContainsString('Rule notes:', $documentXml);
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
            ->post(route('deputy.transfers.confirm-transcript', $student))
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
            ->assertSee('History &amp; Transcripts', false)
            ->assertDontSee('Mapping &amp; Transfer', false);

        $this->actingAs($deputy)
            ->get(route('dashboard.deputy-head'))
            ->assertOk()
            ->assertSee('Quick Links')
            ->assertSee('Mapping &amp; Transfer', false)
            ->assertSee('Configuration Alerts');

        $this->get(route('deputy.course-selection'))
            ->assertOk()
            ->assertSee('Pending Review Queue')
            ->assertSee('Approval &amp; Change History', false);

        $this->get(route('deputy.ftns.index'))
            ->assertOk()
            ->assertSee('FTN readiness');
    }
}
