<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesAttendanceTeacher;
use App\Models\Attendance;
use App\Models\Student;
use App\Rules\TenantExists;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    use ResolvesAttendanceTeacher;

    public function markAttendance(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', TenantExists::make('classes')],
            'date' => 'required|date',
            'attendances' => 'required|array|min:1',
            'attendances.*.student_id' => ['required', TenantExists::make('students')],
            'attendances.*.status' => 'required|in:present,absent,late',
            'attendances.*.remarks' => 'nullable|string|max:255',
        ]);

        if (! $this->teacherCanMarkClass($request, $validated['class_id'])) {
            return response()->json(['message' => 'Not authorized to mark attendance for this class'], 403);
        }

        $teacher = $this->teacherIdentity($request);

        $studentIds = array_map(
            static fn (array $item): int => (int) $item['student_id'],
            $validated['attendances'],
        );

        if ($this->isTeacherContext($request)
            && ! $this->studentsBelongToClass($studentIds, (int) $validated['class_id'])) {
            return response()->json(['message' => 'One or more students do not belong to this class'], 403);
        }

        $existing = Attendance::whereIn('student_id', $studentIds)
            ->where('date', $validated['date'])
            ->get()
            ->keyBy('student_id');

        foreach ($validated['attendances'] as $item) {
            $attributes = [
                'class_id' => $validated['class_id'],
                'status' => $item['status'],
                'marked_by' => $teacher?->id,
                'remarks' => $item['remarks'] ?? null,
            ];

            $attendance = $existing->get((int) $item['student_id']);

            if ($attendance instanceof Attendance) {
                $attendance->fill($attributes)->save();
            } else {
                Attendance::create(array_merge($attributes, [
                    'student_id' => $item['student_id'],
                    'date' => $validated['date'],
                ]));
            }
        }

        return response()->json([
            'message' => 'Attendance marked successfully',
        ], 200);
    }

    public function getAttendanceByClass(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', TenantExists::make('classes')],
            'date' => 'required|date',
        ]);

        if (! $this->teacherCanMarkClass($request, $validated['class_id'])) {
            return response()->json(['message' => 'Not authorized to view attendance for this class'], 403);
        }

        $students = Student::where('classId', $validated['class_id'])
            ->with(['attendance' => function ($query) use ($validated) {
                $query->where('date', $validated['date']);
            }])
            ->get();

        $attendance = $students->map(function ($student) {
            return [
                'student_id' => $student->id,
                'firstName' => $student->firstName,
                'surname' => $student->surname,
                'status' => $student->attendance->first()?->status,
                'remarks' => $student->attendance->first()?->remarks,
            ];
        });

        return response()->json([
            'date' => $validated['date'],
            'class_id' => $validated['class_id'],
            'attendance' => $attendance,
        ], 200);
    }

    public function getStudentAttendance(Request $request, int $id): JsonResponse
    {
        $student = Student::find($id);

        if (! $student) {
            return response()->json(['message' => 'Student not found'], 404);
        }

        if (! $this->canViewStudent($request, $student)) {
            return response()->json(['message' => 'Not authorized to view this student\'s attendance'], 403);
        }

        $query = Attendance::where('student_id', $id)
            ->with('class')
            ->orderBy('date', 'desc');

        if ($this->isTeacherContext($request)) {
            $teacher = $this->teacherForAttendance($request);
            $query->whereIn('class_id', $teacher?->authorizedClassIds() ?? collect());
        }

        $attendance = $query->get();

        $total = $attendance->count();
        $present = $attendance->where('status', 'present')->count();
        $absent = $attendance->where('status', 'absent')->count();
        $late = $attendance->where('status', 'late')->count();

        return response()->json([
            'student' => [
                'id' => $student->id,
                'firstName' => $student->firstName,
                'surname' => $student->surname,
            ],
            'summary' => [
                'total' => $total,
                'present' => $present,
                'absent' => $absent,
                'late' => $late,
            ],
            'attendance' => $attendance,
        ], 200);
    }

    public function updateAttendance(Request $request, int $id): JsonResponse
    {
        $record = Attendance::find($id);

        if (! $record) {
            return response()->json(['message' => 'Attendance record not found'], 404);
        }

        if (! $this->teacherCanUpdateRecord($request, $record)) {
            return response()->json(['message' => 'Not authorized to update this attendance record'], 403);
        }

        $validated = $request->validate([
            'status' => 'required|in:present,absent,late',
            'remarks' => 'nullable|string|max:255',
        ]);

        $record->update($validated);

        return response()->json([
            'message' => 'Attendance updated successfully',
            'attendance' => $record,
        ], 200);
    }

    private function studentsBelongToClass(array $studentIds, int $classId): bool
    {
        $uniqueIds = array_values(array_unique($studentIds));

        $matched = Student::whereIn('id', $uniqueIds)
            ->where('classId', $classId)
            ->count();

        return $matched === count($uniqueIds);
    }

    private function teacherCanMarkClass(Request $request, int $classId): bool
    {
        if (! $this->isTeacherContext($request)) {
            return true;
        }

        $teacher = $this->teacherForAttendance($request);

        return $teacher !== null && $teacher->authorizedClassIds()->contains($classId);
    }

    private function teacherCanUpdateRecord(Request $request, Attendance $record): bool
    {
        if (! $this->isTeacherContext($request)) {
            return true;
        }

        $teacher = $this->teacherForAttendance($request);

        return $teacher !== null
            && $teacher->authorizedClassIds()->contains((int) $record->class_id)
            && (int) $record->marked_by === (int) $teacher->id;
    }

    private function canViewStudent(Request $request, Student $student): bool
    {
        if ($request->user()?->role === 'student') {
            $own = Student::where('user_id', $request->user()->id)->first();

            return $own !== null && $own->id === $student->id;
        }

        if ($this->isTeacherContext($request)) {
            $teacher = $this->teacherForAttendance($request);

            return $teacher !== null && $teacher->authorizedClassIds()->contains((int) $student->classId);
        }

        return true;
    }
}
