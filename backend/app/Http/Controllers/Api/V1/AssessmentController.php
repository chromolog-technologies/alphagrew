<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentQuestion;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\StudentSkill;
use App\Services\Skills\SkillResolver;
use App\Support\Campus\CampusPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Question bank, published aptitude and technical tests, and the scores placement
 * officers use when they shortlist.
 */
class AssessmentController extends Controller
{
    public function questions(Request $request): JsonResponse
    {
        $this->author($request);

        $questions = AssessmentQuestion::query()
            ->when($request->query('kind'), fn ($q, $kind) => $q->where('kind', $kind))
            ->latest('id')
            ->limit(200)
            ->get();

        return response()->json(['data' => $questions->map(fn (AssessmentQuestion $q) => $this->question($q, true))]);
    }

    public function storeQuestion(Request $request): JsonResponse
    {
        $this->author($request);
        $v = $this->validateQuestion($request);
        $question = AssessmentQuestion::query()->create([
            'kind' => $v['kind'],
            'prompt' => $v['prompt'],
            'options' => array_values($v['options']),
            'correct_index' => $v['correctIndex'],
            'skill' => $v['skill'] ?? null,
            'marks' => $v['marks'] ?? 1,
            'subject_id' => $v['subjectId'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $this->question($question, true)], 201);
    }

    public function destroyQuestion(Request $request, AssessmentQuestion $question): JsonResponse
    {
        $this->author($request);
        $question->delete();

        return response()->json(['message' => 'Question deleted.']);
    }

    public function index(Request $request): JsonResponse
    {
        $student = $request->user()->roleEnum() === UserRole::Student;
        $query = Assessment::query()->with('jobPosting:id,title')->latest('id');
        if ($student) {
            $query->where('status', 'published');
        }

        $attempts = $student
            ? AssessmentAttempt::query()->where('student_id', $request->user()->student?->id)->get()->keyBy('assessment_id')
            : collect();

        return response()->json([
            'data' => $query->get()->map(fn (Assessment $assessment) => $this->assessment($assessment, $attempts->get($assessment->id))),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->author($request);
        $v = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'kind' => ['required', Rule::in(Assessment::KINDS)],
            'subjectId' => ['nullable', 'integer'],
            'jobPostingId' => ['nullable', 'integer'],
            'questionIds' => ['required', 'array', 'min:1', 'max:50'],
            'questionIds.*' => ['integer'],
            'durationMinutes' => ['nullable', 'integer', 'min:5', 'max:180'],
            'passPercent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'publish' => ['nullable', 'boolean'],
        ]);
        $this->questionsExist($v['questionIds'], $v['kind']);
        if (! empty($v['jobPostingId'])) {
            JobPosting::query()->findOrFail($v['jobPostingId']);
        }

        $assessment = Assessment::query()->create([
            'title' => $v['title'],
            'kind' => $v['kind'],
            'subject_id' => $v['subjectId'] ?? null,
            'job_posting_id' => $v['jobPostingId'] ?? null,
            'question_ids' => array_values(array_map('intval', $v['questionIds'])),
            'duration_minutes' => $v['durationMinutes'] ?? 30,
            'pass_percent' => $v['passPercent'] ?? 40,
            'status' => ! empty($v['publish']) ? 'published' : 'draft',
            'published_at' => ! empty($v['publish']) ? now() : null,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $this->assessment($assessment->load('jobPosting:id,title'), null)], 201);
    }

    public function publish(Request $request, Assessment $assessment): JsonResponse
    {
        $this->author($request);
        abort_if($assessment->question_ids === [], 422, 'Add at least one question before publishing.');
        $assessment->update(['status' => 'published', 'published_at' => $assessment->published_at ?? now()]);

        return response()->json(['data' => $this->assessment($assessment, null)]);
    }

    /** The paper. Correct answers stay hidden until the student has submitted. */
    public function show(Request $request, Assessment $assessment): JsonResponse
    {
        $student = $this->takingStudent($request);
        if ($student !== null) {
            abort_unless($assessment->isPublished(), 404);
        } else {
            $this->author($request);
        }

        $attempt = $student
            ? AssessmentAttempt::query()->where('assessment_id', $assessment->id)->where('student_id', $student->id)->first()
            : null;
        $reveal = $attempt !== null || $student === null;
        $questions = AssessmentQuestion::query()->whereIn('id', $assessment->question_ids ?? [])->get()->keyBy('id');

        return response()->json(['data' => [
            ...$this->assessment($assessment, $attempt),
            'questions' => collect($assessment->question_ids ?? [])
                ->map(fn ($id) => $questions->get($id))
                ->filter()
                ->map(fn (AssessmentQuestion $q) => $this->question($q, $reveal))
                ->values(),
        ]]);
    }

    public function submit(Request $request, Assessment $assessment, SkillResolver $skills): JsonResponse
    {
        $student = $request->user()->student ?? throw BusinessRuleException::forbidden('A linked student profile is required.');
        abort_unless($assessment->isPublished(), 404);
        abort_if(
            AssessmentAttempt::query()->where('assessment_id', $assessment->id)->where('student_id', $student->id)->exists(),
            409,
            'You have already submitted this assessment.',
        );

        $answers = $request->validate([
            'answers' => ['required', 'array'],
        ])['answers'];

        $questions = AssessmentQuestion::query()->whereIn('id', $assessment->question_ids ?? [])->get();
        $score = 0.0;
        $max = 0.0;
        $stored = [];
        foreach ($questions as $question) {
            $max += $question->marks;
            $chosen = $answers[(string) $question->id] ?? $answers[$question->id] ?? null;
            $chosen = is_numeric($chosen) ? (int) $chosen : null;
            $correct = $chosen === $question->correct_index;
            if ($correct) {
                $score += $question->marks;
            }
            $stored[(string) $question->id] = $chosen;
            if ($correct && is_string($question->skill) && $question->skill !== '') {
                $skill = $skills->resolve($question->skill, (int) $assessment->institution_id);
                if ($skill !== null) {
                    $row = StudentSkill::query()->firstOrCreate(
                        ['student_id' => $student->id, 'skill_id' => $skill->id],
                        ['source' => StudentSkill::SOURCE_ASSESSMENT, 'level' => 3, 'last_evidence_at' => now()],
                    );
                    $row->update(['verified_level' => max(3, (int) $row->verified_level), 'last_evidence_at' => now()]);
                }
            }
        }

        $percent = $max > 0 ? round($score / $max * 100, 2) : 0;
        $attempt = AssessmentAttempt::query()->create([
            'assessment_id' => $assessment->id,
            'student_id' => $student->id,
            'answers' => $stored,
            'score' => $score,
            'max_score' => $max,
            'submitted_at' => now(),
        ]);

        if ($assessment->job_posting_id) {
            JobApplication::query()
                ->where('student_id', $student->id)
                ->where('job_posting_id', $assessment->job_posting_id)
                ->update(['assessment_score' => $percent]);
        }

        return response()->json(['data' => [
            'score' => $score,
            'maxScore' => $max,
            'percent' => $percent,
            'passed' => $percent >= $assessment->pass_percent,
            'submittedAt' => $attempt->submitted_at->toIso8601String(),
        ]], 201);
    }

    /** Ranked scores for one job, used when the placement office shortlists. */
    public function shortlist(Request $request, JobPosting $job): JsonResponse
    {
        abort_unless($request->user()->can(CampusPermission::PLACEMENT_VIEW_RESULTS), 403, 'You cannot view shortlist scores.');

        $attempts = AssessmentAttempt::query()
            ->with(['student:id,name,registration_number,department_code', 'assessment:id,title,job_posting_id,pass_percent'])
            ->whereHas('assessment', fn ($q) => $q->where('job_posting_id', $job->id))
            ->get()
            ->sortByDesc(fn (AssessmentAttempt $attempt) => $attempt->max_score > 0 ? $attempt->score / $attempt->max_score : 0)
            ->values();

        $applications = JobApplication::query()->where('job_posting_id', $job->id)->get()->keyBy('student_id');

        return response()->json(['data' => $attempts->map(function (AssessmentAttempt $attempt) use ($applications) {
            $percent = $attempt->max_score > 0 ? round($attempt->score / $attempt->max_score * 100, 1) : 0;
            $application = $applications->get($attempt->student_id);

            return [
                'studentId' => $attempt->student_id,
                'name' => $attempt->student?->name,
                'registrationNumber' => $attempt->student?->registration_number,
                'departmentCode' => $attempt->student?->department_code,
                'assessment' => $attempt->assessment?->title,
                'percent' => $percent,
                'passed' => $percent >= (int) $attempt->assessment?->pass_percent,
                'applicationStatus' => $application?->status?->value,
                'applicationId' => $application?->id,
            ];
        })]);
    }

    private function author(Request $request): void
    {
        abort_unless($request->user()->can(CampusPermission::MARKS_CREATE), 403, 'You cannot manage assessments.');
    }

    private function takingStudent(Request $request): ?\App\Models\Student
    {
        return $request->user()->roleEnum() === UserRole::Student ? $request->user()->student : null;
    }

    /** @param  list<int>  $ids */
    private function questionsExist(array $ids, string $kind): void
    {
        $count = AssessmentQuestion::query()->whereIn('id', $ids)->where('kind', $kind)->count();
        abort_unless($count === count(array_unique($ids)), 422, 'Every question must exist and match the assessment type.');
    }

    /** @return array<string, mixed> */
    private function validateQuestion(Request $request): array
    {
        $v = $request->validate([
            'kind' => ['required', Rule::in(AssessmentQuestion::KINDS)],
            'prompt' => ['required', 'string', 'max:2000'],
            'options' => ['required', 'array', 'size:4'],
            'options.*' => ['required', 'string', 'max:300'],
            'correctIndex' => ['required', 'integer', 'between:0,3'],
            'skill' => ['nullable', 'string', 'max:120'],
            'marks' => ['nullable', 'integer', 'min:1', 'max:10'],
            'subjectId' => ['nullable', 'integer'],
        ]);
        $v['marks'] = $v['marks'] ?? 1;

        return $v;
    }

    /** @return array<string, mixed> */
    private function question(AssessmentQuestion $question, bool $reveal): array
    {
        return [
            'id' => $question->id,
            'kind' => $question->kind,
            'prompt' => $question->prompt,
            'options' => $question->options,
            'skill' => $question->skill,
            'marks' => $question->marks,
            'correctIndex' => $reveal ? $question->correct_index : null,
        ];
    }

    /** @return array<string, mixed> */
    private function assessment(Assessment $assessment, ?AssessmentAttempt $attempt): array
    {
        $percent = $attempt && $attempt->max_score > 0 ? round($attempt->score / $attempt->max_score * 100, 1) : null;

        return [
            'id' => $assessment->id,
            'title' => $assessment->title,
            'kind' => $assessment->kind,
            'status' => $assessment->status,
            'durationMinutes' => $assessment->duration_minutes,
            'passPercent' => $assessment->pass_percent,
            'questionCount' => count($assessment->question_ids ?? []),
            'job' => $assessment->jobPosting ? ['id' => $assessment->jobPosting->id, 'title' => $assessment->jobPosting->title] : ($assessment->job_posting_id ? ['id' => $assessment->job_posting_id, 'title' => null] : null),
            'attempt' => $attempt ? [
                'percent' => $percent,
                'passed' => $percent !== null && $percent >= $assessment->pass_percent,
                'submittedAt' => $attempt->submitted_at?->toIso8601String(),
            ] : null,
        ];
    }
}
