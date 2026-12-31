<?php

namespace Tests\Feature;

use App\Models\BinusCourse;
use App\Models\CourseMapping;
use App\Models\CourseSubmission;
use App\Models\Ftn;
use App\Models\Student;
use App\Models\Transcript;
use App\Models\TranscriptCourse;
use App\Models\UniversityRule;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_single_login_page_is_available_and_old_role_urls_redirect_to_it(): void
    {
        $this->withoutVite();

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Welcome back')
            ->assertDontSee('Pilih portal untuk masuk');

        foreach (['student', 'student-advisor', 'deputy-head'] as $role) {
            $this->get("/login/{$role}")->assertRedirect(route('login'));
        }
    }

    public function test_single_login_redirects_demo_accounts_to_their_role_dashboard(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        $accounts = [
            ['role' => 'student', 'email' => 'student.demo@example.test', 'password' => 'Student@2026', 'dashboard' => 'dashboard.student'],
            ['role' => 'student-advisor', 'email' => 'advisor.demo@example.test', 'password' => 'Advisor@2026', 'dashboard' => 'dashboard.student-advisor'],
            ['role' => 'deputy-head', 'email' => 'deputy.head.demo@example.test', 'password' => 'Deputy@2026', 'dashboard' => 'dashboard.deputy-head'],
        ];

        foreach ($accounts as $account) {
            $this->post(route('login.submit'), [
                'email' => $account['email'],
                'password' => $account['password'],
                'remember' => '1',
            ])->assertRedirect(route($account['dashboard']));

            $this->assertAuthenticatedAs(User::where('email', $account['email'])->firstOrFail());
            $this->get(route($account['dashboard']))->assertOk();
            $this->post(route('logout'))->assertRedirect(route('login'));
        }
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        $this->seed(DatabaseSeeder::class);

        $advisor = User::where('email', 'advisor.demo@example.test')->firstOrFail();

        $this->from(route('login'))
            ->post(route('login.submit'), [
                'email' => 'advisor.demo@example.test',
                'password' => 'wrong-password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->from(route('login'))
            ->post(route('login.submit'), [
                'email' => 'advisor.demo@example.test',
                'password' => $advisor->password,
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertNotSame('Advisor@2026', $advisor->password);
        $this->assertGuest();
    }

    public function test_users_cannot_open_another_role_dashboard(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $this->actingAs($student)
            ->get(route('dashboard.student-advisor'))
            ->assertForbidden();

        $this->get(route('student-advisor.participants.index'))
            ->assertForbidden();
    }

    public function test_student_dashboard_shows_student_data_without_other_participants_identity_or_grades(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        TranscriptCourse::where('course_code', 'CS 261')->update(['original_grade' => 'SECRET']);

        $student = User::where('email', 'student.demo@example.test')->firstOrFail();

        $this->actingAs($student)
            ->get(route('dashboard.student'))
            ->assertOk()
            ->assertSee('Student Dashboard')
            ->assertSee('Ringkasan status CSA, rencana kredit, dan pengajuan mata kuliah Anda.')
            ->assertSee('data-sidebar-toggle', false)
            ->assertSee('id="portal-sidebar"', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('Kredit rencana')
            ->assertSee('Rasio kredit CS')
            ->assertSee('Course History')
            ->assertDontSee('CS 261')
            ->assertDontSee('Data Structures &amp; Algorithms', false)
            ->assertDontSee('SECRET')
            ->assertDontSee('Participant Demo RSU')
            ->assertDontSee('DEMO-RSU-2025');
    }

    public function test_student_dashboard_shows_rules_effective_for_their_csa_period(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $student = User::where('email', 'student.demo@example.test')->firstOrFail();
        $student->student->update(['csa_period' => 'Even 2025/2026']);

        $this->actingAs($student)
            ->get(route('dashboard.student'))
            ->assertOk()
            ->assertSee('GTS v1')
            ->assertSee('Aturan berlaku sejak')
            ->assertSee('01 Aug 2025')
            ->assertDontSee('Ajukan Mata Kuliah')
            ->assertDontSee('action="'.route('student.courses.store').'"', false);
    }

    public function test_student_plan_metrics_use_only_active_pending_or_approved_courses(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $student = User::where('email', 'student.demo@example.test')->firstOrFail();
        $student->student->courseSubmissions()->delete();

        foreach ([
            ['CS 601', 'CS Active', 9, 'cs', 'approved', true],
            ['GEN 601', 'Pending Non-CS', 11, 'non_cs', 'pending', true],
            ['CS 602', 'Dropped CS', 10, 'cs', 'approved', false],
            ['CS 603', 'Rejected CS', 10, 'cs', 'rejected', true],
        ] as [$code, $name, $credits, $category, $status, $active]) {
            $student->student->courseSubmissions()->create([
                'submitted_by' => $student->id,
                'course_code' => $code,
                'course_name' => $name,
                'credits' => $credits,
                'category' => $category,
                'status' => $status,
                'is_active' => $active,
                'submitted_at' => now(),
            ]);
        }

        $this->actingAs($student)
            ->get(route('dashboard.student'))
            ->assertOk()
            ->assertSee('20 / 18')
            ->assertSee('45%');
    }

    public function test_student_can_submit_and_withdraw_own_course_submission(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        $student = User::where('email', 'student.demo@example.test')->firstOrFail();

        $this->actingAs($student)
            ->post(route('student.courses.store'), [
                'course_code' => 'cs 399',
                'course_name' => 'Special Topics in Computing',
                'credits' => 3,
                'category' => 'cs',
                'schedule_day' => 'Jumat',
                'schedule_start' => '09:00',
                'schedule_end' => '12:00',
                'description' => 'Demo submission.',
            ])
            ->assertRedirect(route('student.course-selection'));

        $submission = CourseSubmission::where('course_code', 'CS 399')->firstOrFail();
        $this->assertSame($student->student->id, $submission->student_id);
        $this->assertSame($student->id, $submission->submitted_by);
        $this->assertSame('pending', $submission->status);
        $this->assertSame('Jumat 09:00-12:00', $submission->schedule);

        $this->post(route('student.courses.withdraw', $submission))
            ->assertRedirect(route('student.course-selection'));

        $this->assertDatabaseHas('course_submissions', [
            'id' => $submission->id,
            'is_active' => false,
        ]);
    }

    public function test_student_can_resubmit_a_course_after_rejection_without_losing_history(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = User::where('email', 'student.demo@example.test')->firstOrFail();
        $rejected = $student->student->courseSubmissions()->create([
            'submitted_by' => $student->id,
            'course_code' => 'CS 399',
            'course_name' => 'Previously Rejected Course',
            'credits' => 3,
            'category' => 'cs',
            'status' => 'rejected',
            'is_active' => true,
            'submitted_at' => now()->subDay(),
            'decided_at' => now(),
            'review_note' => 'Previous rejection retained.',
        ]);

        $this->actingAs($student)
            ->post(route('student.courses.store'), [
                'course_code' => 'cs 399',
                'course_name' => 'Resubmitted Course',
                'credits' => 3,
                'category' => 'cs',
            ])
            ->assertRedirect(route('student.course-selection'));

        $this->assertDatabaseHas('course_submissions', [
            'id' => $rejected->id,
            'status' => 'rejected',
            'review_note' => 'Previous rejection retained.',
        ]);
        $this->assertDatabaseHas('course_submissions', [
            'student_id' => $student->student->id,
            'course_code' => 'CS 399',
            'course_name' => 'Resubmitted Course',
            'status' => 'pending',
            'is_active' => true,
        ]);

        $this->get(route('dashboard.student'))
            ->assertOk()
            ->assertSee('Pending Review')
            ->assertDontSee('Course Rejected');
    }

    public function test_student_can_prefill_course_submission_from_reference_history(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        $student = User::where('email', 'student.demo@example.test')->firstOrFail();

        $this->actingAs($student)
            ->get(route('student.course-selection', ['prefill_code' => 'CS 261']))
            ->assertOk()
            ->assertSee('value="CS 261"', false)
            ->assertSee('value="Data Structures &amp; Algorithms"', false)
            ->assertSee('Ajukan Mata Kuliah')
            ->assertSee('data-course-submission-form', false)
            ->assertSee('data-course-confirmation-modal', false)
            ->assertSee('images/pop-up-confirmation.png', false)
            ->assertSee('Confirm Course Submission');

        $this->get(route('student.course-history'))
            ->assertOk()
            ->assertSee('Gunakan referensi');

        $this->get(route('universities.index'))
            ->assertOk()
            ->assertSee('Universities &amp; Rules', false);

        $this->get(route('participants.import'))->assertForbidden();
    }

    public function test_student_history_shows_confirmed_courses_and_marks_additional_courses(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        $student = User::where('email', 'student.demo@example.test')->firstOrFail();
        $transcript = Transcript::create([
            'student_id' => $student->student->id,
            'uploaded_at' => now(),
            'confirmed_at' => null,
        ]);
        $transcript->courses()->create([
            'course_code' => 'CS 998',
            'course_name' => 'Unconfirmed Course',
            'credits' => 3,
            'original_grade' => 'A',
            'category' => 'cs',
            'is_additional' => true,
        ]);

        $this->actingAs($student)
            ->get(route('student.course-selection', ['prefill_code' => 'CS 998']))
            ->assertOk()
            ->assertDontSee('CS 998')
            ->assertDontSee('Unconfirmed Course');

        $transcript->update(['confirmed_at' => now()]);

        $this->get(route('student.course-history'))
            ->assertOk()
            ->assertSee('CS 998')
            ->assertSee('Unconfirmed Course')
            ->assertSee('Additional Course');
    }

    public function test_completed_student_does_not_see_course_submission_form(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        $studentUser = User::where('email', 'student.demo@example.test')->firstOrFail();
        $studentUser->student->update(['status' => 'completed']);

        $this->actingAs($studentUser)
            ->get(route('dashboard.student'))
            ->assertOk()
            ->assertDontSee('Ajukan Mata Kuliah')
            ->assertDontSee('action="'.route('student.courses.store').'"', false);

        $this->get(route('student.course-selection'))
            ->assertOk()
            ->assertSee('Pengajuan Mata Kuliah Ditutup')
            ->assertDontSee('action="'.route('student.courses.store').'"', false);

        $approved = $studentUser->student->courseSubmissions()->create([
            'submitted_by' => $studentUser->id,
            'course_code' => 'CS CLOSED APPROVED',
            'course_name' => 'Closed Approved Course',
            'credits' => 3,
            'category' => 'cs',
            'status' => 'approved',
            'is_active' => true,
            'submitted_at' => now(),
        ]);
        $pending = $studentUser->student->courseSubmissions()->create([
            'submitted_by' => $studentUser->id,
            'course_code' => 'CS CLOSED PENDING',
            'course_name' => 'Closed Pending Course',
            'credits' => 3,
            'category' => 'cs',
            'status' => 'pending',
            'is_active' => true,
            'submitted_at' => now(),
        ]);

        $this->get(route('student.course-selection'))
            ->assertOk()
            ->assertDontSee('Tarik pengajuan')
            ->assertDontSee('Drop dari plan aktif')
            ->assertDontSee('Re-add ke plan aktif');

        $this->post(route('student.courses.withdraw', $pending))->assertForbidden();
        $this->post(route('student.courses.drop', $approved))->assertForbidden();
        $this->post(route('student.courses.re-add', $approved))->assertForbidden();

        $this->post(route('student.courses.store'), [
            'course_code' => 'CS CLOSED',
            'course_name' => 'Closed Course',
            'credits' => 3,
            'category' => 'cs',
        ])->assertForbidden();
    }

    public function test_csa_completion_requires_four_distinct_active_source_courses(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = User::where('email', 'student.demo@example.test')->firstOrFail()->student;
        $student->courseSubmissions()->delete();

        foreach ([
            ['CS 701', 'approved', true],
            ['CS 702', 'approved', true],
            ['CS 701', 'approved', true],
            ['CS 703', 'approved', true],
            ['CS 706', 'rejected', true],
            ['CS 704', 'pending', false],
            ['CS 705', 'approved', false],
        ] as [$courseCode, $status, $isActive]) {
            $student->courseSubmissions()->create([
                'submitted_by' => $deputy->id,
                'course_code' => $courseCode,
                'course_name' => "Course {$courseCode}",
                'credits' => 3,
                'category' => 'cs',
                'status' => $status,
                'is_active' => $isActive,
                'submitted_at' => now(),
            ]);
        }

        $this->actingAs($deputy)
            ->patch(route('staff.students.status', $student), ['status' => 'completed'])
            ->assertRedirect()
            ->assertSessionHasErrors('status');
        $this->assertTrue(session()->get('errors')->has('status'));
        $this->assertStringContainsString('memiliki 3 course sumber berbeda', (string) session()->get('errors')->first('status'));
        $this->assertStringContainsString('kurang 1 course', (string) session()->get('errors')->first('status'));
        $this->assertDatabaseHas('students', ['id' => $student->id, 'status' => 'active']);

        $student->courseSubmissions()->create([
            'submitted_by' => $deputy->id,
            'course_code' => 'CS 704',
            'course_name' => 'Fourth Active Course',
            'credits' => 3,
            'category' => 'cs',
            'status' => 'approved',
            'is_active' => true,
            'submitted_at' => now(),
        ]);

        $this->patch(route('staff.students.status', $student), ['status' => 'completed'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('students', ['id' => $student->id, 'status' => 'completed']);
    }

    public function test_student_can_drop_and_re_add_an_approved_course(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        $student = User::where('email', 'student.demo@example.test')->firstOrFail();
        $submission = $student->student->courseSubmissions()->create([
            'submitted_by' => $student->id,
            'course_code' => 'CS 400',
            'course_name' => 'Approved Elective',
            'credits' => 3,
            'category' => 'cs',
            'status' => 'approved',
            'is_active' => true,
            'submitted_at' => now(),
            'decided_at' => now(),
        ]);

        $this->actingAs($student)
            ->post(route('student.courses.drop', $submission))
            ->assertRedirect(route('student.course-selection'));

        $this->assertDatabaseHas('course_submissions', [
            'id' => $submission->id,
            'status' => 'approved',
            'is_active' => false,
        ]);

        $this->post(route('student.courses.re-add', $submission))
            ->assertRedirect(route('student.course-selection'));

        $this->assertDatabaseHas('course_submissions', [
            'id' => $submission->id,
            'status' => 'approved',
            'is_active' => true,
        ]);
    }

    public function test_student_withdrawal_of_pending_course_is_audited(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = User::where('email', 'student.demo@example.test')->firstOrFail();
        $submission = $student->student->courseSubmissions()->create([
            'submitted_by' => $student->id,
            'course_code' => 'CS 410',
            'course_name' => 'Pending Elective',
            'credits' => 3,
            'category' => 'cs',
            'status' => 'pending',
            'is_active' => true,
            'submitted_at' => now(),
        ]);

        $this->actingAs($student)
            ->post(route('student.courses.withdraw', $submission))
            ->assertRedirect(route('student.course-selection'));

        $this->assertDatabaseHas('course_submissions', [
            'id' => $submission->id,
            'status' => 'pending',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'student_id' => $student->student->id,
            'action' => 'course_submission.withdrawn',
        ]);
    }

    public function test_student_cannot_re_add_a_course_code_already_active(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        $student = User::where('email', 'student.demo@example.test')->firstOrFail();
        $inactiveSubmission = $student->student->courseSubmissions()->create([
            'submitted_by' => $student->id,
            'course_code' => 'CS 400',
            'course_name' => 'Approved Elective',
            'credits' => 3,
            'category' => 'cs',
            'status' => 'approved',
            'is_active' => false,
            'submitted_at' => now(),
            'decided_at' => now(),
        ]);
        $activeDuplicate = $student->student->courseSubmissions()->create([
            'submitted_by' => $student->id,
            'course_code' => 'cs 400',
            'course_name' => 'Same Course, Different Case',
            'credits' => 3,
            'category' => 'cs',
            'status' => 'approved',
            'is_active' => true,
            'submitted_at' => now(),
            'decided_at' => now(),
        ]);

        $this->actingAs($student)
            ->post(route('student.courses.re-add', $inactiveSubmission))
            ->assertRedirect(route('student.course-selection'))
            ->assertSessionHasErrors('course_code');

        $this->assertDatabaseHas('course_submissions', [
            'id' => $inactiveSubmission->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('course_submissions', [
            'id' => $activeDuplicate->id,
            'is_active' => true,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'student_id' => $student->student->id,
            'action' => 'course_submission.re_added',
        ]);
    }

    public function test_only_deputy_can_mark_an_active_student_completed(): void
    {
        $this->seed(DatabaseSeeder::class);

        $advisor = User::where('email', 'advisor.demo@example.test')->firstOrFail();
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = User::where('email', 'student.demo@example.test')->firstOrFail()->student;

        $this->actingAs($advisor)
            ->patch(route('staff.students.status', $student), ['status' => 'completed'])
            ->assertForbidden();

        $this->assertDatabaseHas('students', [
            'id' => $student->id,
            'status' => 'active',
        ]);

        $this->actingAs($deputy)
            ->patch(route('staff.students.status', $student), ['status' => 'completed'])
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $student->courseSubmissions()->where('status', 'pending')->update(['is_active' => false]);

        $this->actingAs($deputy)
            ->patch(route('staff.students.status', $student), ['status' => 'completed'])
            ->assertRedirect();

        $this->assertDatabaseHas('students', [
            'id' => $student->id,
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'student_id' => $student->id,
            'action' => 'student.status_changed',
        ]);
    }

    public function test_returning_completed_student_to_active_invalidates_ftn_and_resets_transfer_confirmation(): void
    {
        $this->seed(DatabaseSeeder::class);
        $advisor = User::where('email', 'advisor.demo@example.test')->firstOrFail();
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = Student::where('nim', 'DEMO-RSU-2025')->firstOrFail();
        $student->update(['status' => 'completed']);
        $course = $student->transcript->courses()->firstOrFail();
        $mapping = CourseMapping::create([
            'student_id' => $student->id,
            'transcript_course_id' => $course->id,
            'binus_course_id' => BinusCourse::firstOrFail()->id,
            'confirmed_by' => $deputy->id,
            'confirmed_at' => now(),
        ]);
        $rule = UniversityRule::where('university_id', $student->university_id)->firstOrFail();
        $ftn = Ftn::create([
            'student_id' => $student->id,
            'university_rule_id' => $rule->id,
            'generated_by' => $deputy->id,
            'version' => 1,
            'status' => 'generated',
            'snapshot' => [],
            'generated_at' => now(),
        ]);

        $this->actingAs($advisor)
            ->patch(route('staff.students.status', $student), ['status' => 'active'])
            ->assertForbidden();

        $this->actingAs($deputy)
            ->patch(route('staff.students.status', $student), [
                'status' => 'active',
                'correction_reason' => 'Transcript needs correction.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('ftns', [
            'id' => $ftn->id,
            'status' => 'invalidated',
            'invalidation_reason' => 'Transcript needs correction.',
        ]);
        $this->assertDatabaseHas('course_mappings', [
            'id' => $mapping->id,
            'confirmed_by' => null,
            'confirmed_at' => null,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'student_id' => $student->id,
            'action' => 'student.status_changed',
        ]);
        $this->assertDatabaseHas('workflow_corrections', [
            'student_id' => $student->id,
            'step' => 1,
            'reason' => 'Transcript needs correction.',
            'source' => 'manual',
        ]);

        $this->post(route('deputy.transfers.transcript', $student))->assertNotFound();
        $this->post(route('deputy.transfers.confirm-mapping', $student))->assertNotFound();
        $this->post(route('deputy.transfers.generate-ftn', $student))->assertNotFound();
    }

    public function test_non_student_cannot_access_student_portal(): void
    {
        $this->seed(DatabaseSeeder::class);
        $advisor = User::where('email', 'advisor.demo@example.test')->firstOrFail();

        $this->actingAs($advisor)
            ->get(route('dashboard.student'))
            ->assertForbidden();
    }

    public function test_student_advisor_can_view_cohort_and_full_transcript_history(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $advisor = User::where('email', 'advisor.demo@example.test')->firstOrFail();
        $unconfirmedStudent = Student::create([
            'university_id' => Student::firstOrFail()->university_id,
            'nim' => 'STAFF-HIDDEN-001',
            'name' => 'Unconfirmed History Student',
            'csa_period' => 'Odd 2026/2027',
            'status' => 'completed',
        ]);
        $unconfirmedTranscript = Transcript::create([
            'student_id' => $unconfirmedStudent->id,
            'uploaded_at' => now(),
        ]);
        $unconfirmedTranscript->courses()->create([
            'course_code' => 'CS STAFF HIDDEN',
            'course_name' => 'Unconfirmed Staff Course',
            'credits' => 3,
            'original_grade' => 'A',
            'category' => 'cs',
        ]);

        $this->actingAs($advisor)
            ->get(route('dashboard.student-advisor'))
            ->assertOk()
            ->assertSee('CSA Cohort Overview')
            ->assertSee('CSA participants')
            ->assertDontSee('Mahasiswa Demo')
            ->assertDontSee('Participant Demo RSU');

        $this->get(route('student-advisor.participants.index'))
            ->assertOk()
            ->assertSee('Mahasiswa Demo')
            ->assertSee('Participant Demo RSU');

        $this->get(route('staff.course-history'))
            ->assertOk()
            ->assertSee('B+')
            ->assertSee('Participant Demo RSU')
            ->assertSee('AB')
            ->assertDontSee('Unconfirmed Staff Course');

        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $this->actingAs($deputy)
            ->get(route('staff.course-history'))
            ->assertOk()
            ->assertSee('Student Journey')
            ->assertSee('Course History &amp; Transcripts', false);
    }

    public function test_deputy_head_can_review_submissions_and_decisions_are_audited(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $submission = CourseSubmission::where('course_code', 'CS 335')->firstOrFail();
        $journeyUrl = route('deputy.transfers.show', $submission->student_id);

        $this->actingAs($deputy)
            ->get($journeyUrl)
            ->assertOk()
            ->assertSee('Course Selection &amp; Review', false)
            ->assertSee('Data Science');

        $this->post(route('deputy.submissions.approve', $submission), [
            'review_note' => 'Approved after review.',
            'return_to' => 'journey',
        ])->assertRedirect($journeyUrl);

        $this->assertDatabaseHas('course_submissions', [
            'id' => $submission->id,
            'status' => 'approved',
            'reviewed_by' => $deputy->id,
            'review_note' => 'Approved after review.',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $deputy->id,
            'student_id' => $submission->student_id,
            'action' => 'course_submission.approved',
        ]);
    }

    public function test_course_decisions_from_journey_return_to_the_same_participant(): void
    {
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $student = Student::where('nim', '2502012345')->firstOrFail();
        $approveSubmission = CourseSubmission::where('course_code', 'CS 335')->firstOrFail();
        $rejectSubmission = CourseSubmission::where('course_code', 'CSE 372')->firstOrFail();

        $this->actingAs($deputy)
            ->get(route('deputy.transfers.show', $student))
            ->assertOk()
            ->assertSee('name="return_to" value="journey"', false);

        $this->post(route('deputy.submissions.approve', $approveSubmission), [
            'review_note' => 'Reviewed in participant journey.',
            'return_to' => 'journey',
        ])->assertRedirect(route('deputy.transfers.show', $student));

        $this->post(route('deputy.submissions.reject', $rejectSubmission), [
            'review_note' => 'Rejected in participant journey.',
            'return_to' => 'journey',
        ])->assertRedirect(route('deputy.transfers.show', $rejectSubmission->student_id));
    }

    public function test_student_cannot_access_staff_history_or_review_submissions(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = User::where('email', 'student.demo@example.test')->firstOrFail();
        $submission = CourseSubmission::where('course_code', 'CS 335')->firstOrFail();

        $this->actingAs($student)
            ->get(route('staff.course-history'))
            ->assertForbidden();

        $this->post(route('deputy.submissions.approve', $submission))
            ->assertForbidden();
    }
}
