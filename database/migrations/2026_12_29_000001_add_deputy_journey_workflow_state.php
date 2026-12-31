<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transcripts', function (Blueprint $table): void {
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('additional_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('additional_reviewed_at')->nullable();
            $table->text('additional_review_note')->nullable();
            $table->foreignId('conversion_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('conversion_confirmed_at')->nullable();
            $table->foreignId('conversion_university_rule_id')->nullable()->constrained('university_rules')->nullOnDelete();
        });

        Schema::table('transcript_courses', function (Blueprint $table): void {
            $table->boolean('is_current')->default(true);
            $table->string('review_decision', 32)->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->boolean('transfer_eligible')->nullable();
            $table->text('transfer_eligibility_note')->nullable();
        });

        Schema::create('transcript_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transcript_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_path')->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->json('courses');
            $table->timestamps();
            $table->unique(['transcript_id', 'version']);
        });

        Schema::create('workflow_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('step');
            $table->text('reason');
            $table->string('source', 32)->default('manual');
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('opened_at');
            $table->timestamp('resolved_at')->nullable();
            $table->json('context')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_corrections');
        Schema::dropIfExists('transcript_revisions');

        Schema::table('transcript_courses', function (Blueprint $table): void {
            $table->dropForeign(['reviewed_by']);
            $table->dropColumn([
                'is_current',
                'review_decision',
                'review_note',
                'reviewed_by',
                'reviewed_at',
                'transfer_eligible',
                'transfer_eligibility_note',
            ]);
        });

        Schema::table('transcripts', function (Blueprint $table): void {
            $table->dropForeign(['additional_reviewed_by']);
            $table->dropForeign(['conversion_confirmed_by']);
            $table->dropForeign(['conversion_university_rule_id']);
            $table->dropColumn([
                'version',
                'additional_reviewed_by',
                'additional_reviewed_at',
                'additional_review_note',
                'conversion_confirmed_by',
                'conversion_confirmed_at',
                'conversion_university_rule_id',
            ]);
        });
    }
};
