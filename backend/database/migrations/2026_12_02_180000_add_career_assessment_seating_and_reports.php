<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Review of parsed resumes and interview reports, assessments that can feed a
 * placement shortlist, exam hall seating, and mentor notes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resumes', function (Blueprint $table) {
            $table->timestamp('corrected_at')->nullable()->after('parsed_data');
        });

        Schema::table('ai_interview_evaluations', function (Blueprint $table) {
            $table->string('review_status', 20)->nullable()->after('evaluated_at');
            $table->text('review_notes')->nullable()->after('review_status');
            $table->foreignId('reviewed_by')->nullable()->after('review_notes')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
        });

        Schema::table('job_applications', function (Blueprint $table) {
            $table->decimal('assessment_score', 5, 2)->nullable()->after('eligibility_snapshot');
        });

        Schema::create('assessment_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 20);
            $table->text('prompt');
            $table->json('options');
            $table->unsignedTinyInteger('correct_index');
            $table->string('skill', 120)->nullable();
            $table->unsignedTinyInteger('marks')->default(1);
            $table->timestamps();
        });

        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('title');
            $table->string('kind', 20);
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->foreignId('job_posting_id')->nullable()->constrained('job_postings')->nullOnDelete();
            $table->json('question_ids');
            $table->unsignedSmallInteger('duration_minutes')->default(30);
            $table->unsignedTinyInteger('pass_percent')->default(40);
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('assessment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('assessment_id')->constrained('assessments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->json('answers');
            $table->decimal('score', 6, 2);
            $table->decimal('max_score', 6, 2);
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->unique(['assessment_id', 'student_id']);
        });

        Schema::create('exam_halls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('capacity');
            $table->string('location')->nullable();
            $table->timestamps();
        });

        Schema::create('exam_seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('exam_hall_id')->constrained('exam_halls')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('seat_label', 40);
            $table->timestamps();
            $table->unique(['exam_id', 'student_id']);
        });

        Schema::create('mentor_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->date('follow_up_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentor_notes');
        Schema::dropIfExists('exam_seats');
        Schema::dropIfExists('exam_halls');
        Schema::dropIfExists('assessment_attempts');
        Schema::dropIfExists('assessments');
        Schema::dropIfExists('assessment_questions');
        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropColumn('assessment_score');
        });
        Schema::table('ai_interview_evaluations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['review_status', 'review_notes', 'reviewed_at']);
        });
        Schema::table('resumes', function (Blueprint $table) {
            $table->dropColumn('corrected_at');
        });
    }
};
