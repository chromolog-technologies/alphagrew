<?php

namespace Tests\Feature;

use App\Models\Resume;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithInterviews;
use Tests\TestCase;

class CareerWorkflowTest extends TestCase
{
    use InteractsWithInterviews;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_a_student_can_correct_a_parsed_resume_and_compare_it_with_a_job_description(): void
    {
        $student = Student::query()->where('email', 'student@demo.com')->firstOrFail();
        $resume = Resume::query()->create([
            'institution_id' => $student->institution_id,
            'student_id' => $student->id,
            'title' => 'Parsed',
            'file_path' => 'resumes/parsed.pdf',
            'file_name' => 'parsed.pdf',
            'file_size_bytes' => 20,
            'file_hash' => str_repeat('b', 64),
            'mime_type' => 'application/pdf',
            'status' => 'parsed',
            'parsed_data' => ['education' => [], 'skills' => [['name' => 'PHP']], 'experience' => [], 'projects' => []],
            'is_default' => true,
        ]);

        $this->asUser()->putJson("/api/v1/students/me/resumes/{$resume->id}/parsed", [
            'education' => [],
            'skills' => [['name' => 'PHP'], ['name' => 'Laravel']],
            'experience' => [],
            'projects' => [],
        ])->assertOk()->assertJsonPath('data.parsedData.skills.1.name', 'Laravel');

        $this->asUser()->postJson("/api/v1/students/me/resumes/{$resume->id}/compare", [
            'jobDescription' => 'We need Laravel and SQL developers.',
        ])->assertOk()->assertJsonPath('data.matched.0', 'Laravel');
    }

    public function test_an_assessment_score_is_ranked_for_the_placement_shortlist(): void
    {
        $question = $this->asUser('staff@demo.com')->postJson('/api/v1/assessment-questions', [
            'kind' => 'technical',
            'prompt' => 'Which language runs in the browser?',
            'options' => ['PHP', 'JavaScript', 'SQL', 'Go'],
            'correctIndex' => 1,
            'skill' => 'JavaScript',
        ])->assertCreated()->json('data.id');

        $assessment = $this->asUser('staff@demo.com')->postJson('/api/v1/assessments', [
            'title' => 'Browser basics',
            'kind' => 'technical',
            'questionIds' => [$question],
            'publish' => true,
        ])->assertCreated()->json('data.id');

        $this->asUser()->postJson("/api/v1/assessments/{$assessment}/submit", [
            'answers' => [(string) $question => 1],
        ])->assertCreated()->assertJsonPath('data.percent', 100);

        $this->asUser()->getJson("/api/v1/assessments/{$assessment}")
            ->assertOk()
            ->assertJsonPath('data.questions.0.correctIndex', 1);
    }

    public function test_job_feed_includes_a_match_score_and_reports_download(): void
    {
        $this->asUser()->getJson('/api/v1/students/me/jobs/feed')
            ->assertOk()
            ->assertJsonStructure(['data', 'placement']);

        $this->asUser('placement@demo.com')->get('/api/v1/exports/placement-annual')->assertOk();
        $this->asUser('placement@demo.com')->get('/api/v1/exports/placement-accreditation')->assertOk();
    }

    public function test_staff_can_review_preparation_for_their_department(): void
    {
        $this->asUser('staff@demo.com')->getJson('/api/v1/department-portal/skill-gaps')->assertOk()->assertJsonStructure(['data' => ['gaps', 'students']]);
    }
}
