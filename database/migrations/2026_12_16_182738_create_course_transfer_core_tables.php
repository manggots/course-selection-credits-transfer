<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['student', 'student_advisor', 'deputy_head'])
                ->default('student')
                ->after('password');
        });

        Schema::create('universities', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('country');
            $table->timestamps();
        });

        Schema::create('university_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('university_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->decimal('minimum_credits', 6, 2);
            $table->string('credit_unit', 50);
            $table->date('valid_from');
            $table->date('valid_until')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_current')->default(true);
            $table->timestamps();
            $table->unique(['university_id', 'version']);
            $table->index(['university_id', 'is_current']);
        });

        Schema::create('grade_transfer_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('university_rule_id')->constrained()->cascadeOnDelete();
            $table->string('source_grade', 10);
            $table->string('binus_grade', 10);
            $table->timestamps();
            $table->unique(['university_rule_id', 'source_grade']);
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('university_id')->constrained()->restrictOnDelete();
            $table->string('nim', 30);
            $table->string('name');
            $table->string('csa_period', 50);
            $table->enum('status', ['nominated', 'active', 'completed'])->default('nominated');
            $table->timestamps();
            $table->unique(['nim', 'csa_period']);
            $table->index(['university_id', 'csa_period']);
        });

        Schema::create('course_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('course_code', 50);
            $table->string('course_name');
            $table->decimal('credits', 6, 2);
            $table->text('description')->nullable();
            $table->enum('category', ['cs', 'non_cs']);
            $table->string('schedule')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->boolean('is_active')->default(true);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'is_active', 'status']);
        });

        Schema::create('transcripts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_path')->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('transcript_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transcript_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_submission_id')->nullable()->constrained()->nullOnDelete();
            $table->string('course_code', 50);
            $table->string('course_name');
            $table->decimal('credits', 6, 2);
            $table->string('original_grade', 10);
            $table->enum('category', ['cs', 'non_cs']);
            $table->boolean('requires_review')->default(false);
            $table->boolean('reviewed')->default(false);
            $table->boolean('is_additional')->default(false);
            $table->timestamps();
            $table->index(['transcript_id', 'course_code']);
        });

        Schema::create('binus_courses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->unsignedTinyInteger('sks');
            $table->unsignedTinyInteger('sort_order')->unique();
            $table->timestamps();
        });

        Schema::create('course_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transcript_course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('binus_course_id')->constrained()->restrictOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'binus_course_id']);
            $table->index(['student_id', 'transcript_course_id']);
        });

        Schema::create('ftns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('university_rule_id')->constrained()->restrictOnDelete();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('version');
            $table->enum('status', ['generated', 'invalidated'])->default('generated');
            $table->json('snapshot');
            $table->string('file_path')->nullable();
            $table->timestamp('generated_at');
            $table->timestamp('invalidated_at')->nullable();
            $table->string('invalidation_reason')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'version']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 100);
            $table->json('details')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('ftns');
        Schema::dropIfExists('course_mappings');
        Schema::dropIfExists('binus_courses');
        Schema::dropIfExists('transcript_courses');
        Schema::dropIfExists('transcripts');
        Schema::dropIfExists('course_submissions');
        Schema::dropIfExists('students');
        Schema::dropIfExists('grade_transfer_rules');
        Schema::dropIfExists('university_rules');
        Schema::dropIfExists('universities');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
