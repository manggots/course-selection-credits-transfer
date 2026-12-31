<?php

namespace Tests\Feature;

use App\Models\BinusCourse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CourseTransferSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_core_course_transfer_tables_exist(): void
    {
        foreach ([
            'universities',
            'university_rules',
            'grade_transfer_rules',
            'students',
            'course_submissions',
            'transcripts',
            'transcript_courses',
            'binus_courses',
            'course_mappings',
            'ftns',
            'audit_logs',
            'transcript_revisions',
            'workflow_corrections',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table: {$table}");
        }

        $this->assertTrue(Schema::hasColumn('users', 'role'));
        $this->assertTrue(Schema::hasColumns('transcript_courses', [
            'duplicate_status',
            'duplicate_resolution_note',
            'duplicate_resolved_by',
            'duplicate_resolved_at',
            'is_current',
            'review_decision',
            'review_note',
            'reviewed_by',
            'reviewed_at',
            'transfer_eligible',
            'transfer_eligibility_note',
        ]));
        $this->assertTrue(Schema::hasColumns('transcripts', [
            'version',
            'additional_reviewed_by',
            'additional_reviewed_at',
            'additional_review_note',
            'conversion_confirmed_by',
            'conversion_confirmed_at',
            'conversion_university_rule_id',
        ]));
    }

    public function test_binus_elective_catalog_totals_twenty_sks(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('binus_courses', 9);
        $this->assertSame(20, (int) BinusCourse::sum('sks'));
    }
}
