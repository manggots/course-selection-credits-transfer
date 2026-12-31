<?php

namespace Tests\Feature;

use App\Models\Ftn;
use App\Models\Student;
use App\Models\User;
use App\Services\DeputyJourney;
use App\Services\TransferWorkflow;
use App\Support\PresentationStudents;
use Database\Seeders\PresentationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PresentationDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_presentation_data_has_eight_distinct_journeys_and_ten_pending_imports(): void
    {
        config(['app.presentation_demo' => true]);
        $this->seed(PresentationSeeder::class);
        $this->seed(PresentationSeeder::class);

        $this->assertDatabaseCount('students', 8);
        foreach (PresentationStudents::records() as $record) {
            if ($record['number'] > 8) {
                $this->assertDatabaseMissing('students', ['nim' => $record['nim']]);
                continue;
            }
            $student = Student::where('nim', $record['nim'])->firstOrFail();
            $journey = app(DeputyJourney::class)->forStudent($student, app(TransferWorkflow::class));
            $this->assertSame($record['number'], $journey['current_step']);
        }
        $this->assertDatabaseCount('ftns', 1);
        $this->assertTrue(app(TransferWorkflow::class)->readiness(
            Student::findOrFail(Ftn::firstOrFail()->student_id)
        )['ready']);
    }

    public function test_presentation_participant_import_links_the_matching_demo_profile(): void
    {
        config(['app.presentation_demo' => true]);
        $this->seed(PresentationSeeder::class);
        $advisor = User::where('email', 'advisor.demo@example.test')->firstOrFail();
        $record = PresentationStudents::records()[8];
        $csv = "NIM,Student Name,CSA Period,Destination University,Country\n"
            .implode(',', [$record['nim'], $record['name'], $record['period'], $record['university'], $record['country']])."\n";
        $this->actingAs($advisor)->post(route('student-advisor.import.preview'), [
            'file' => UploadedFile::fake()->createWithContent('participant.csv', $csv),
        ])->assertRedirect(route('participants.import'));
        $this->post(route('student-advisor.import.confirm'))->assertRedirect(route('participants.import'));
        $user = User::where('email', $record['email'])->firstOrFail();
        $this->assertDatabaseHas('students', ['user_id' => $user->id, 'nim' => $record['nim'], 'status' => 'active']);
    }
}
