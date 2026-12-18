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
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table: {$table}");
        }

        $this->assertTrue(Schema::hasColumn('users', 'role'));
    }

    public function test_binus_elective_catalog_totals_twenty_sks(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('binus_courses', 9);
        $this->assertSame(20, (int) BinusCourse::sum('sks'));
    }
}
