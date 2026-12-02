<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\InterviewEvaluationResource;
use App\Models\AiInterview;
use App\Models\ClassModel;
use App\Models\Department;
use App\Models\MentorNote;
use App\Models\ReadinessScore;
use App\Models\Resume;
use App\Models\SkillGapReport;
use App\Models\Student;
use App\Repositories\StudentRepository;
use App\Support\Campus\CampusPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Staff views that sit on top of interviews and resumes: a department skill-gap
 * rollup, one class's preparation, mentor notes, and a review of an interview report.
 */
class CareerInsightController extends Controller
{
    public function __construct(private readonly StudentRepository $students)
    {
    }

    public function skillGaps(Request $request): JsonResponse
    {
        $department = $this->department($request);
        $studentIds = Student::query()->where('department_code', $department->code)->pluck('id');
        $reports = SkillGapReport::query()->whereIn('student_id', $studentIds)->get();
        $counts = [];
        foreach ($reports as $report) {
            foreach ($report->skill_breakdown ?? [] as $row) {
                if (! is_array($row) || ! in_array($row['status'] ?? '', ['gap', 'missing'], true)) {
                    continue;
                }
                $skill = (string) ($row['skill'] ?? '');
                if ($skill === '') {
                    continue;
                }
                $counts[$skill] = ($counts[$skill] ?? 0) + 1;
            }
        }
        arsort($counts);

        $gaps = [];
        foreach (array_slice($counts, 0, 20, true) as $skill => $students) {
            $gaps[] = ['skill' => $skill, 'students' => $students];
        }

        return response()->json(['data' => [
            'department' => ['code' => $department->code, 'name' => $department->name],
            'reports' => $reports->count(),
            'students' => $studentIds->count(),
            'gaps' => $gaps,
        ]]);
    }

    public function classPreparation(Request $request, ClassModel $class): JsonResponse
    {
        abort_unless($request->user()->can(CampusPermission::STUDENTS_VIEW), 403);
        $visible = $this->students->visibleTo($request->user())->pluck('id');
        $students = $class->students()->whereIn('students.id', $visible)->orderBy('registration_number')->get();
        $ids = $students->pluck('id');

        $interviews = AiInterview::query()->with('evaluation:id,interview_id,overall_score,review_status')
            ->whereIn('student_id', $ids)->orderByDesc('id')->get()->unique('student_id')->keyBy('student_id');
        $resumes = Resume::query()->whereIn('student_id', $ids)->where('is_default', true)->get()->keyBy('student_id');
        $readiness = ReadinessScore::query()->whereIn('student_id', $ids)->orderByDesc('id')->get()->unique('student_id')->keyBy('student_id');

        return response()->json(['data' => [
            'class' => ['id' => $class->id, 'name' => $class->name, 'code' => $class->code],
            'students' => $students->map(fn (Student $student) => [
                'id' => $student->id,
                'name' => $student->name,
                'registrationNumber' => $student->registration_number,
                'interviewScore' => $interviews->get($student->id)?->evaluation?->overall_score,
                'interviewReview' => $interviews->get($student->id)?->evaluation?->review_status,
                'resumeStatus' => $resumes->get($student->id)?->status?->value ?? $resumes->get($student->id)?->status,
                'readiness' => $readiness->get($student->id)?->overall,
            ])->values(),
        ]]);
    }

    public function interviews(Request $request, Student $student): JsonResponse
    {
        $this->visibleStudent($request, $student);
        $rows = AiInterview::query()->with('evaluation')->where('student_id', $student->id)->latest('id')->limit(20)->get();

        return response()->json(['data' => $rows->map(fn (AiInterview $interview) => [
            'id' => $interview->id,
            'targetRole' => $interview->target_role,
            'mode' => $interview->mode?->value ?? $interview->mode,
            'status' => $interview->status?->value ?? $interview->status,
            'evaluation' => $interview->evaluation ? new InterviewEvaluationResource($interview->evaluation) : null,
        ])]);
    }

    public function reviewInterview(Request $request, AiInterview $interview): JsonResponse
    {
        $student = Student::query()->findOrFail($interview->student_id);
        $this->visibleStudent($request, $student);
        $evaluation = $interview->evaluation ?? abort(422, 'This interview has no report to review yet.');
        $v = $request->validate([
            'status' => ['required', 'in:accepted,flagged'],
            'notes' => ['required', 'string', 'max:2000'],
        ]);
        $evaluation->update([
            'review_status' => $v['status'],
            'review_notes' => $v['notes'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return response()->json(['data' => new InterviewEvaluationResource($evaluation->fresh())]);
    }

    public function notes(Request $request, Student $student): JsonResponse
    {
        $this->visibleStudent($request, $student);

        return response()->json(['data' => $this->presentNotes($student)]);
    }

    public function storeNote(Request $request, Student $student): JsonResponse
    {
        $this->visibleStudent($request, $student);
        $v = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'followUpOn' => ['nullable', 'date'],
        ]);
        MentorNote::query()->create([
            'student_id' => $student->id,
            'author_id' => $request->user()->id,
            'body' => $v['body'],
            'follow_up_on' => $v['followUpOn'] ?? null,
        ]);

        return response()->json(['data' => $this->presentNotes($student)], 201);
    }

    private function visibleStudent(Request $request, Student $student): void
    {
        abort_unless($request->user()->can(CampusPermission::STUDENTS_VIEW), 403);
        abort_unless($this->students->visibleTo($request->user())->whereKey($student->id)->exists(), 404);
    }

    /** @return \Illuminate\Support\Collection<int, array<string, mixed>> */
    private function presentNotes(Student $student)
    {
        return MentorNote::query()->with('author:id,name')->where('student_id', $student->id)->latest('id')->get()
            ->map(fn (MentorNote $note) => [
                'id' => $note->id,
                'body' => $note->body,
                'followUpOn' => $note->follow_up_on?->toDateString(),
                'author' => $note->author?->name,
                'createdAt' => $note->created_at?->toIso8601String(),
            ]);
    }

    private function department(Request $request): Department
    {
        $user = $request->user();

        if ($user->isAdmin() || $user->role === UserRole::PlacementOfficer->value) {
            $code = $request->query('departmentCode');

            return Department::query()->when($code, fn ($q) => $q->where('code', $code))->orderBy('name')->firstOr(fn () => abort(404, 'No department found.'));
        }

        abort_unless($user->roleEnum() === UserRole::Staff && filled($user->department_code), 403, 'Your account is not linked to a department.');

        return Department::query()->where('code', $user->department_code)->firstOr(fn () => abort(404, 'Your department was not found.'));
    }
}
