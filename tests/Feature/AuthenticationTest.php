<?php

namespace Tests\Feature;

use App\Models\CourseSubmission;
use App\Models\Transcript;
use App\Models\TranscriptCourse;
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

        $this->from(route('login'))
            ->post(route('login.submit'), [
                'email' => 'advisor.demo@example.test',
                'password' => 'wrong-password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_users_cannot_open_another_role_dashboard(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $this->actingAs($student)
            ->get(route('dashboard.student-advisor'))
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
            ->assertSee('Rencana Mata Kuliah Aktif')
            ->assertSee('CS 261')
            ->assertSee('Data Structures &amp; Algorithms', false)
            ->assertSee('Course History')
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
            ->assertSee('Rules v1')
            ->assertSee('Berlaku sejak 01 Aug 2025');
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
            ->assertRedirect(route('dashboard.student'));

        $submission = CourseSubmission::where('course_code', 'CS 399')->firstOrFail();
        $this->assertSame($student->student->id, $submission->student_id);
        $this->assertSame($student->id, $submission->submitted_by);
        $this->assertSame('pending', $submission->status);
        $this->assertSame('Jumat 09:00-12:00', $submission->schedule);

        $this->post(route('student.courses.withdraw', $submission))
            ->assertRedirect(route('dashboard.student'));

        $this->assertDatabaseHas('course_submissions', [
            'id' => $submission->id,
            'is_active' => false,
        ]);
    }

    public function test_student_can_prefill_course_submission_from_reference_history(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);

        $student = User::where('email', 'student.demo@example.test')->firstOrFail();

        $this->actingAs($student)
            ->get(route('dashboard.student', ['prefill_code' => 'CS 261']))
            ->assertOk()
            ->assertSee('value="CS 261"', false)
            ->assertSee('value="Data Structures &amp; Algorithms"', false)
            ->assertSee('Gunakan referensi');
    }

    public function test_student_history_excludes_unconfirmed_transcripts(): void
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
        ]);

        $this->actingAs($student)
            ->get(route('dashboard.student', ['prefill_code' => 'CS 998']))
            ->assertOk()
            ->assertDontSee('CS 998')
            ->assertDontSee('Unconfirmed Course');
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
            ->assertSee('Pengajuan Mata Kuliah Ditutup')
            ->assertDontSee('Ajukan Mata Kuliah')
            ->assertDontSee('action="'.route('student.courses.store').'"', false);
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
            ->assertRedirect(route('dashboard.student'));

        $this->assertDatabaseHas('course_submissions', [
            'id' => $submission->id,
            'status' => 'approved',
            'is_active' => false,
        ]);

        $this->post(route('student.courses.re-add', $submission))
            ->assertRedirect(route('dashboard.student'));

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
            ->assertRedirect(route('dashboard.student'));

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
            ->assertRedirect(route('dashboard.student'))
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

    public function test_staff_can_mark_a_student_completed(): void
    {
        $this->seed(DatabaseSeeder::class);

        $advisor = User::where('email', 'advisor.demo@example.test')->firstOrFail();
        $student = User::where('email', 'student.demo@example.test')->firstOrFail()->student;

        $this->actingAs($advisor)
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

        $this->actingAs($advisor)
            ->get(route('dashboard.student-advisor'))
            ->assertOk()
            ->assertSee('CSA Cohort Overview')
            ->assertSee('Mahasiswa Demo')
            ->assertSee('Participant Demo RSU');

        $this->get(route('staff.course-history'))
            ->assertOk()
            ->assertSee('B+')
            ->assertSee('Participant Demo RSU')
            ->assertSee('AB');
    }

    public function test_deputy_head_can_review_submissions_and_decisions_are_audited(): void
    {
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $deputy = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();
        $submission = CourseSubmission::where('course_code', 'CS 335')->firstOrFail();

        $this->actingAs($deputy)
            ->get(route('dashboard.deputy-head'))
            ->assertOk()
            ->assertSee('Workflow Control Center')
            ->assertSee('Data Science');

        $this->post(route('deputy.submissions.approve', $submission), [
            'review_note' => 'Approved after review.',
        ])->assertRedirect(route('dashboard.deputy-head'));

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
