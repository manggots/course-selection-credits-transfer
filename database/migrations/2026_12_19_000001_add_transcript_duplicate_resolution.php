<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transcript_courses', function (Blueprint $table) {
            $table->enum('duplicate_status', ['none', 'pending', 'counted', 'excluded'])
                ->default('none')
                ->after('is_additional');
            $table->text('duplicate_resolution_note')->nullable()->after('duplicate_status');
            $table->foreignId('duplicate_resolved_by')->nullable()->after('duplicate_resolution_note')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('duplicate_resolved_at')->nullable()->after('duplicate_resolved_by');
        });

        DB::table('transcript_courses')
            ->orderBy('transcript_id')
            ->orderBy('id')
            ->get(['id', 'transcript_id', 'course_code'])
            ->groupBy('transcript_id')
            ->each(function ($courses): void {
                $duplicates = $courses->groupBy(
                    fn (object $course): string => mb_strtoupper(
                        preg_replace('/\s+/', ' ', trim($course->course_code)) ?? trim($course->course_code),
                    ),
                )->filter(fn ($group): bool => $group->count() > 1);

                foreach ($duplicates as $group) {
                    DB::table('transcript_courses')
                        ->whereIn('id', $group->pluck('id'))
                        ->update(['duplicate_status' => 'pending']);

                    $transcriptId = $group->first()->transcript_id;
                    $studentId = DB::table('transcripts')->where('id', $transcriptId)->value('student_id');
                    DB::table('transcripts')->where('id', $transcriptId)->update([
                        'confirmed_at' => null,
                        'updated_at' => now(),
                    ]);
                    DB::table('course_mappings')->where('student_id', $studentId)->update([
                        'confirmed_by' => null,
                        'confirmed_at' => null,
                        'updated_at' => now(),
                    ]);
                    DB::table('ftns')->where('student_id', $studentId)->where('status', 'generated')->update([
                        'status' => 'invalidated',
                        'invalidated_at' => now(),
                        'invalidation_reason' => 'Duplikasi course transkrip membutuhkan verifikasi.',
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('transcript_courses', function (Blueprint $table) {
            $table->dropForeign(['duplicate_resolved_by']);
            $table->dropColumn([
                'duplicate_status',
                'duplicate_resolution_note',
                'duplicate_resolved_by',
                'duplicate_resolved_at',
            ]);
        });
    }
};
