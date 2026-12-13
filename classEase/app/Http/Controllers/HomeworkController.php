<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesAcademicTeacher;
use App\Models\Homework;
use App\Models\Student;
use App\Rules\TenantExists;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeworkController extends Controller
{
    use ResolvesAcademicTeacher;

    public function createHomework(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'class_id' => ['required', TenantExists::make('classes')],
            'subject_id' => ['required', TenantExists::make('subjects')],
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'assigned_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:assigned_date',
        ]);

        if (! $this->teacherCanManageHomeworkState(
            $request,
            (int) $validated['subject_id'],
            (int) $validated['class_id']
        )) {
            return response()->json(['message' => 'You can only assign homework for your own subjects'], 403);
        }

        $teacher = $this->academicTeacher($request);

        $homework = Homework::create([
            ...$validated,
            'assigned_by' => $teacher?->id,
        ]);

        return response()->json([
            'message' => 'Homework created successfully',
            'homework' => $homework->load(['class', 'subject', 'teacher']),
        ], 201);
    }

    public function getHomeworkByClass(Request $request, int $classId): JsonResponse
    {
        if (! $this->userCanAccessClass($request, $classId)) {
            return response()->json(['message' => 'Not authorized to view this class homework'], 403);
        }

        $query = Homework::where('class_id', $classId)
            ->with(['subject', 'teacher'])
            ->orderBy('due_date', 'desc');

        if ($this->isTeacherContext($request)) {
            $query->whereIn('subject_id', $this->teacherSubjectIds($request, $classId));
        } elseif ($request->user()?->role === 'student') {
            $query->whereHas('subject', fn ($subject) => $subject->where('classId', $classId));
        }

        return response()->json([
            'message' => 'Homework retrieved successfully',
            'homeworks' => $query->get(),
        ], 200);
    }

    public function getHomework(Request $request, int $id): JsonResponse
    {
        $homework = Homework::with(['class', 'subject', 'teacher'])->find($id);

        if (! $homework) {
            return response()->json(['message' => 'Homework not found'], 404);
        }

        if (! $this->userCanAccessHomework($request, $homework)) {
            return response()->json(['message' => 'Not authorized to view this homework'], 403);
        }

        return response()->json([
            'message' => 'Homework retrieved successfully',
            'homework' => $homework,
        ], 200);
    }

    public function updateHomework(Request $request, int $id): JsonResponse
    {
        $homework = Homework::find($id);

        if (! $homework) {
            return response()->json(['message' => 'Homework not found'], 404);
        }

        $teacher = $this->academicTeacher($request);

        if ($this->isTeacherContext($request)) {
            if ((int) $homework->assigned_by !== (int) $teacher?->id
                || ! $this->teacherCanAccessHomework($request, $homework)) {
                return response()->json(['message' => 'You can only update homework you assigned'], 403);
            }
        }

        $validated = $request->validate([
            'class_id' => ['sometimes', TenantExists::make('classes')],
            'subject_id' => ['sometimes', TenantExists::make('subjects')],
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'assigned_date' => 'sometimes|date',
            'due_date' => 'sometimes|date',
        ]);

        if ($this->isTeacherContext($request) && ! $this->teacherCanManageHomeworkState(
            $request,
            (int) ($validated['subject_id'] ?? $homework->subject_id),
            (int) ($validated['class_id'] ?? $homework->class_id)
        )) {
            return response()->json(['message' => 'You can only update homework for your own subjects'], 403);
        }

        $homework->update($validated);

        return response()->json([
            'message' => 'Homework updated successfully',
            'homework' => $homework->load(['class', 'subject', 'teacher']),
        ], 200);
    }

    public function deleteHomework(Request $request, int $id): JsonResponse
    {
        $homework = Homework::find($id);

        if (! $homework) {
            return response()->json(['message' => 'Homework not found'], 404);
        }

        if ($this->isTeacherContext($request)) {
            $teacher = $this->academicTeacher($request);

            if ((int) $homework->assigned_by !== (int) $teacher?->id
                || ! $this->teacherCanAccessHomework($request, $homework)) {
                return response()->json(['message' => 'You can only delete homework you assigned'], 403);
            }
        }

        $homework->delete();

        return response()->json([
            'message' => 'Homework deleted successfully',
        ], 200);
    }

    public function getHomeworkByStudent(Request $request, int $studentId): JsonResponse
    {
        $student = Student::find($studentId);

        if (! $student) {
            return response()->json(['message' => 'Student not found'], 404);
        }

        if (! $this->teacherCanAccessStudent($request, $student)) {
            return response()->json(['message' => "Not authorized to view this student's homework"], 403);
        }

        $query = Homework::where('class_id', $student->classId)
            ->with(['subject', 'teacher'])
            ->orderBy('due_date', 'desc');

        if ($this->isTeacherContext($request)) {
            $query->whereIn('subject_id', $this->teacherSubjectIds($request, (int) $student->classId));
        } elseif ($request->user()?->role === 'student') {
            $query->whereHas('subject', fn ($subject) => $subject->where('classId', $student->classId));
        }

        return response()->json([
            'message' => 'Homework retrieved successfully',
            'homeworks' => $query->get(),
        ], 200);
    }
}
