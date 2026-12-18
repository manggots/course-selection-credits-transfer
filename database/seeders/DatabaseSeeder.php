<?php

namespace Database\Seeders;

use App\Models\BinusCourse;
use App\Models\CourseSubmission;
use App\Models\GradeTransferRule;
use App\Models\Student;
use App\Models\Transcript;
use App\Models\TranscriptCourse;
use App\Models\University;
use App\Models\UniversityRule;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $courses = [
            ['code' => 'GLOB6032001', 'name' => 'Elective Course 4', 'sks' => 4, 'sort_order' => 1],
            ['code' => 'GLOB6033001', 'name' => 'Elective Course 5', 'sks' => 2, 'sort_order' => 2],
            ['code' => 'GLOB6034001', 'name' => 'Elective Course 6', 'sks' => 2, 'sort_order' => 3],
            ['code' => 'GLOB6035001', 'name' => 'Elective Course 7', 'sks' => 2, 'sort_order' => 4],
            ['code' => 'GLOB6036001', 'name' => 'Elective Course 8', 'sks' => 2, 'sort_order' => 5],
            ['code' => 'GLOB6037001', 'name' => 'Elective Course 9', 'sks' => 2, 'sort_order' => 6],
            ['code' => 'GLOB6038001', 'name' => 'Elective Course 10', 'sks' => 2, 'sort_order' => 7],
            ['code' => 'GLOB6039001', 'name' => 'Elective Course 11', 'sks' => 2, 'sort_order' => 8],
            ['code' => 'GLOB6040001', 'name' => 'Elective Course 12', 'sks' => 2, 'sort_order' => 9],
        ];

        foreach ($courses as $course) {
            BinusCourse::updateOrCreate(['code' => $course['code']], $course);
        }

        $demoUsers = [
            [
                'name' => 'Mahasiswa Demo',
                'email' => 'student.demo@example.test',
                'password' => 'Student@2026',
                'role' => 'student',
            ],
            [
                'name' => 'Student Advisor Demo',
                'email' => 'advisor.demo@example.test',
                'password' => 'Advisor@2026',
                'role' => 'student_advisor',
            ],
            [
                'name' => 'Deputy Head Demo',
                'email' => 'deputy.head.demo@example.test',
                'password' => 'Deputy@2026',
                'role' => 'deputy_head',
            ],
        ];

        foreach ($demoUsers as $demoUser) {
            User::updateOrCreate(
                ['email' => $demoUser['email']],
                $demoUser + ['email_verified_at' => now()],
            );
        }

        $studentUser = User::where('email', 'student.demo@example.test')->firstOrFail();
        $deputyUser = User::where('email', 'deputy.head.demo@example.test')->firstOrFail();

        $universities = [
            [
                'university' => University::updateOrCreate(
                    ['code' => 'RSU'],
                    ['name' => 'Rangsit University', 'country' => 'Thailand'],
                ),
                'version' => 2,
                'minimum_credits' => 18,
                'credit_unit' => 'RSU credits',
                'valid_from' => '2026-08-01',
                'notes' => 'Maximum load 21 credits per semester. Thai Language & Culture is recommended for exchange students.',
                'grades' => [
                    'A' => 'A', 'B+' => 'AB', 'B' => 'B', 'C+' => 'BC',
                    'C' => 'C', 'D+' => 'D', 'D' => 'D', 'F' => 'E',
                ],
            ],
            [
                'university' => University::updateOrCreate(
                    ['code' => 'KU'],
                    ['name' => 'Korea University', 'country' => 'South Korea'],
                ),
                'version' => 1,
                'minimum_credits' => 15,
                'credit_unit' => 'KU credits',
                'valid_from' => '2026-07-01',
                'notes' => 'Exchange students may take up to 19 credits. Some courses require department approval.',
                'grades' => [
                    'A+' => 'A', 'A' => 'A', 'B+' => 'AB', 'B' => 'B', 'C+' => 'BC',
                    'C' => 'C', 'D+' => 'D', 'D' => 'D', 'F' => 'E',
                ],
            ],
        ];

        foreach ($universities as $universityData) {
            $rule = UniversityRule::updateOrCreate(
                [
                    'university_id' => $universityData['university']->id,
                    'version' => $universityData['version'],
                ],
                [
                    'minimum_credits' => $universityData['minimum_credits'],
                    'credit_unit' => $universityData['credit_unit'],
                    'valid_from' => $universityData['valid_from'],
                    'valid_until' => null,
                    'notes' => $universityData['notes'],
                    'is_current' => true,
                ],
            );

            foreach ($universityData['grades'] as $sourceGrade => $binusGrade) {
                GradeTransferRule::updateOrCreate(
                    [
                        'university_rule_id' => $rule->id,
                        'source_grade' => $sourceGrade,
                    ],
                    ['binus_grade' => $binusGrade],
                );
            }
        }

        $historicalRsuRule = UniversityRule::updateOrCreate(
            [
                'university_id' => $universities[0]['university']->id,
                'version' => 1,
            ],
            [
                'minimum_credits' => 18,
                'credit_unit' => 'RSU credits',
                'valid_from' => '2025-08-01',
                'valid_until' => '2026-07-31',
                'notes' => 'Demo historical rule for the Even 2025/2026 CSA period.',
                'is_current' => false,
            ],
        );

        foreach ($universities[0]['grades'] as $sourceGrade => $binusGrade) {
            GradeTransferRule::updateOrCreate(
                [
                    'university_rule_id' => $historicalRsuRule->id,
                    'source_grade' => $sourceGrade,
                ],
                ['binus_grade' => $binusGrade],
            );
        }

        $student = Student::updateOrCreate(
            ['user_id' => $studentUser->id],
            [
                'university_id' => $universities[0]['university']->id,
                'nim' => '2502012345',
                'name' => 'Mahasiswa Demo',
                'csa_period' => 'Odd 2026/2027',
                'status' => 'active',
            ],
        );

        $demoSubmissions = [
            [
                'course_code' => 'CS 261',
                'course_name' => 'Data Structures & Algorithms',
                'credits' => 3,
                'description' => 'Abstract data types, trees, graphs, hashing, and algorithm analysis.',
                'category' => 'cs',
                'schedule' => 'Mon & Wed 09:00-10:30',
                'status' => 'approved',
                'is_active' => true,
                'submitted_at' => '2026-09-02 09:00:00',
                'decided_at' => '2026-09-05 09:00:00',
                'review_note' => 'Approved — core CS content verified.',
            ],
            [
                'course_code' => 'CS 264',
                'course_name' => 'Database Systems',
                'credits' => 3,
                'description' => 'Relational model, SQL, normalization, transactions, and indexing.',
                'category' => 'cs',
                'schedule' => 'Tue & Thu 13:00-14:30',
                'status' => 'approved',
                'is_active' => true,
                'submitted_at' => '2026-09-02 09:00:00',
                'decided_at' => '2026-09-05 09:00:00',
                'review_note' => 'Approved — verified against course history.',
            ],
            [
                'course_code' => 'CS 312',
                'course_name' => 'Web Programming',
                'credits' => 3,
                'description' => 'Client-server web development, REST APIs, and modern frameworks.',
                'category' => 'cs',
                'schedule' => 'Mon & Fri 10:45-12:15',
                'status' => 'approved',
                'is_active' => true,
                'submitted_at' => '2026-09-02 09:00:00',
                'decided_at' => '2026-09-05 09:00:00',
                'review_note' => 'Approved.',
            ],
            [
                'course_code' => 'CS 335',
                'course_name' => 'Data Science',
                'credits' => 3,
                'description' => 'Data wrangling, visualization, statistics, and machine learning basics.',
                'category' => 'cs',
                'schedule' => 'Wed 13:00-16:00',
                'status' => 'pending',
                'is_active' => true,
                'submitted_at' => '2026-09-20 09:00:00',
                'decided_at' => null,
                'review_note' => null,
            ],
            [
                'course_code' => 'GEN 251',
                'course_name' => 'Thai Language & Culture',
                'credits' => 3,
                'description' => 'Conversational Thai and cultural studies for exchange students.',
                'category' => 'non_cs',
                'schedule' => 'Tue 09:00-12:00',
                'status' => 'approved',
                'is_active' => true,
                'submitted_at' => '2026-09-02 09:00:00',
                'decided_at' => '2026-09-05 09:00:00',
                'review_note' => 'Approved as non-CS credit.',
            ],
        ];

        foreach ($demoSubmissions as $submission) {
            CourseSubmission::updateOrCreate(
                [
                    'student_id' => $student->id,
                    'course_code' => $submission['course_code'],
                ],
                $submission + [
                    'submitted_by' => $studentUser->id,
                    'reviewed_by' => $submission['status'] === 'approved' ? $deputyUser->id : null,
                ],
            );
        }

        $secondActiveStudent = Student::updateOrCreate(
            ['nim' => '2502067890', 'csa_period' => 'Odd 2026/2027'],
            [
                'user_id' => null,
                'university_id' => $universities[1]['university']->id,
                'name' => 'Salsabila Zahra Ramadhani',
                'status' => 'active',
            ],
        );

        foreach ([
            ['CSE 327', 'Data Science', 'cs', 'approved'],
            ['CSE 342', 'Computer Vision', 'cs', 'approved'],
            ['CSE 356', 'Human-Computer Interaction', 'cs', 'approved'],
            ['KORE 101', 'Korean Language I', 'non_cs', 'approved'],
            ['CSE 372', 'Software Engineering', 'cs', 'pending'],
        ] as [$code, $name, $category, $status]) {
            CourseSubmission::updateOrCreate(
                ['student_id' => $secondActiveStudent->id, 'course_code' => $code],
                [
                    'submitted_by' => $studentUser->id,
                    'reviewed_by' => $status === 'approved' ? $deputyUser->id : null,
                    'course_name' => $name,
                    'credits' => 3,
                    'description' => $name.' course.',
                    'category' => $category,
                    'schedule' => null,
                    'status' => $status,
                    'is_active' => true,
                    'submitted_at' => $status === 'pending' ? '2026-09-21 09:00:00' : '2026-09-03 09:00:00',
                    'decided_at' => $status === 'pending' ? null : '2026-09-06 09:00:00',
                    'review_note' => $status === 'pending' ? null : 'Approved.',
                ],
            );
        }

        $pastStudent = Student::updateOrCreate(
            [
                'nim' => 'DEMO-RSU-2025',
                'csa_period' => 'Even 2025/2026',
            ],
            [
                'user_id' => null,
                'university_id' => $universities[0]['university']->id,
                'name' => 'Participant Demo RSU',
                'status' => 'completed',
            ],
        );

        $transcript = Transcript::updateOrCreate(
            ['student_id' => $pastStudent->id],
            ['confirmed_at' => '2026-07-10 12:00:00'],
        );

        foreach ([
            ['CS 261', 'Data Structures & Algorithms', 3, 'B+', 'cs'],
            ['CS 264', 'Database Systems', 3, 'A', 'cs'],
            ['GEN 251', 'Thai Language & Culture', 3, 'A', 'non_cs'],
            ['CS 335', 'Data Science', 3, 'A', 'cs'],
            ['CS 341', 'Computer Networks', 3, 'B+', 'cs'],
            ['GEN 355', 'Global Studies', 3, 'A', 'non_cs'],
        ] as [$code, $name, $credits, $grade, $category]) {
            TranscriptCourse::updateOrCreate(
                [
                    'transcript_id' => $transcript->id,
                    'course_code' => $code,
                ],
                [
                    'course_submission_id' => null,
                    'course_name' => $name,
                    'credits' => $credits,
                    'original_grade' => $grade,
                    'category' => $category,
                    'requires_review' => false,
                    'reviewed' => true,
                    'is_additional' => false,
                ],
            );
        }

        $completedParticipants = [
            [
                'nim' => '2402111222',
                'name' => 'Andi Wijaya Santoso',
                'period' => 'Even 2025/2026',
                'university' => $universities[0]['university'],
                'courses' => [
                    ['CS 241', 'Discrete Mathematics', 'B+'],
                    ['CS 252', 'Operating Systems', 'A'],
                    ['CS 261', 'Data Structures & Algorithms', 'A'],
                    ['CS 264', 'Database Systems', 'B+'],
                    ['CS 312', 'Web Programming', 'A'],
                    ['CS 335', 'Data Science', 'B+'],
                    ['GEN 251', 'Thai Language & Culture', 'A'],
                ],
            ],
            [
                'nim' => '2402155666',
                'name' => 'Bernadette Aurelia',
                'period' => 'Odd 2025/2026',
                'university' => $universities[1]['university'],
                'courses' => [
                    ['CSE 211', 'Programming Fundamentals', 'A+'],
                    ['CSE 327', 'Data Science', 'A'],
                    ['CSE 342', 'Computer Vision', 'B+'],
                    ['CSE 356', 'Human-Computer Interaction', 'A'],
                    ['CSE 372', 'Software Engineering', 'B'],
                    ['KORE 101', 'Korean Language I', 'A'],
                ],
            ],
        ];

        foreach ($completedParticipants as $participantData) {
            $participant = Student::updateOrCreate(
                ['nim' => $participantData['nim'], 'csa_period' => $participantData['period']],
                [
                    'user_id' => null,
                    'university_id' => $participantData['university']->id,
                    'name' => $participantData['name'],
                    'status' => 'completed',
                ],
            );
            $participantTranscript = Transcript::updateOrCreate(
                ['student_id' => $participant->id],
                ['confirmed_at' => '2026-07-10 12:00:00'],
            );

            foreach ($participantData['courses'] as [$code, $name, $grade]) {
                TranscriptCourse::updateOrCreate(
                    ['transcript_id' => $participantTranscript->id, 'course_code' => $code],
                    [
                        'course_submission_id' => null,
                        'course_name' => $name,
                        'credits' => 3,
                        'original_grade' => $grade,
                        'category' => str_starts_with($code, 'GEN') || str_starts_with($code, 'KORE') ? 'non_cs' : 'cs',
                        'requires_review' => false,
                        'reviewed' => true,
                        'is_additional' => false,
                    ],
                );
            }
        }

    }
}
