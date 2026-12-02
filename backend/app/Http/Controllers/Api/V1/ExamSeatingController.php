<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamHall;
use App\Models\ExamSeat;
use App\Models\Student;
use App\Models\User;
use App\Support\Campus\CampusPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Allocates the students of an exam across halls and records a seat label for each.
 */
class ExamSeatingController extends Controller
{
    public function show(Request $request, Exam $exam): JsonResponse
    {
        abort_unless($request->user()->can(CampusPermission::MARKS_VIEW), 403);

        return response()->json(['data' => $this->plan($exam)]);
    }

    /** The signed-in student's own seat, if one has been allocated. */
    public function mine(Request $request, Exam $exam): JsonResponse
    {
        $student = $request->user()->student;
        abort_unless($student, 404);
        $seat = ExamSeat::query()->with('hall')->where('exam_id', $exam->id)->where('student_id', $student->id)->first();

        return response()->json(['data' => $seat ? [
            'hall' => $seat->hall?->name,
            'location' => $seat->hall?->location,
            'seat' => $seat->seat_label,
        ] : null]);
    }

    public function allocate(Request $request, Exam $exam): JsonResponse
    {
        $this->authorizeManage($request->user());
        $halls = $request->validate([
            'halls' => ['required', 'array', 'min:1', 'max:30'],
            'halls.*.id' => ['nullable', 'integer'],
            'halls.*.name' => ['required_without:halls.*.id', 'string', 'max:120'],
            'halls.*.capacity' => ['required_without:halls.*.id', 'integer', 'min:1', 'max:500'],
            'halls.*.location' => ['nullable', 'string', 'max:160'],
        ])['halls'];

        $rooms = collect($halls)->map(function (array $hall) {
            if (! empty($hall['id'])) {
                return ExamHall::query()->findOrFail($hall['id']);
            }

            return ExamHall::query()->create([
                'name' => $hall['name'],
                'capacity' => $hall['capacity'],
                'location' => $hall['location'] ?? null,
            ]);
        });

        $students = $this->candidates($exam);
        $capacity = (int) $rooms->sum('capacity');
        abort_if($students->count() > $capacity, 422, "These halls seat {$capacity}, but {$students->count()} students are registered for this exam.");

        DB::transaction(function () use ($exam, $rooms, $students): void {
            ExamSeat::query()->where('exam_id', $exam->id)->delete();
            $queue = $students->values();
            $index = 0;
            foreach ($rooms as $room) {
                for ($seat = 1; $seat <= $room->capacity && $index < $queue->count(); $seat++, $index++) {
                    ExamSeat::query()->create([
                        'exam_id' => $exam->id,
                        'exam_hall_id' => $room->id,
                        'student_id' => $queue[$index]->id,
                        'seat_label' => $room->name.'-'.$seat,
                    ]);
                }
            }
        });

        return response()->json(['data' => $this->plan($exam)]);
    }

    public function halls(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(CampusPermission::MARKS_VIEW), 403);

        return response()->json([
            'data' => ExamHall::query()->orderBy('name')->get(['id', 'name', 'capacity', 'location']),
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, Student> */
    private function candidates(Exam $exam)
    {
        $exam->loadMissing('subject:id,course_id');
        $allocated = DB::table('class_student')
            ->join('classes', 'classes.id', '=', 'class_student.class_id')
            ->where('classes.institution_id', $exam->institution_id)
            ->where('classes.semester_id', $exam->semester_id)
            ->when($exam->subject?->course_id, fn ($query, $courseId) => $query->where('classes.course_id', $courseId))
            ->pluck('class_student.student_id');

        return Student::query()
            ->whereIn('id', $allocated->unique()->all())
            ->orderBy('registration_number')
            ->get(['id', 'name', 'registration_number', 'department_code']);
    }

    /** @return array<string, mixed> */
    private function plan(Exam $exam): array
    {
        $seats = ExamSeat::query()->with(['hall:id,name,location,capacity', 'student:id,name,registration_number'])->where('exam_id', $exam->id)->orderBy('seat_label')->get();

        return [
            'examId' => $exam->id,
            'seated' => $seats->count(),
            'halls' => $seats->groupBy('exam_hall_id')->map(fn ($rows) => [
                'id' => $rows->first()->exam_hall_id,
                'name' => $rows->first()->hall?->name,
                'location' => $rows->first()->hall?->location,
                'seats' => $rows->map(fn (ExamSeat $seat) => [
                    'seat' => $seat->seat_label,
                    'studentId' => $seat->student_id,
                    'name' => $seat->student?->name,
                    'registrationNumber' => $seat->student?->registration_number,
                ])->values(),
            ])->values(),
        ];
    }

    private function authorizeManage(User $user): void
    {
        abort_unless($user->can(CampusPermission::EXAMS_CREATE) || $user->can(CampusPermission::MARKS_PUBLISH), 403, 'You cannot allocate exam halls.');
    }
}
