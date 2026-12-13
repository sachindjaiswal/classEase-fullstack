<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesAcademicTeacher;
use App\Models\Score;
use App\Models\Student;
use App\Rules\TenantExists;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScoreController extends Controller
{
    use ResolvesAcademicTeacher;

    public function addScore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', TenantExists::make('students')],
            'subject_id' => ['required', TenantExists::make('subjects')],
            'class_id' => ['required', TenantExists::make('classes')],
            'exam_type' => 'required|string|max:255',
            'semester' => 'required|string|max:255',
            'marks_obtained' => 'required|integer|min:0|lte:total_marks',
            'total_marks' => 'required|integer|min:1',
        ]);

        if (! $this->teacherCanManageScoreState(
            $request,
            (int) $validated['subject_id'],
            (int) $validated['class_id'],
            (int) $validated['student_id']
        )) {
            return response()->json(['message' => 'You can only record scores for your own subjects'], 403);
        }

        $exists = Score::where('student_id', $validated['student_id'])
            ->where('subject_id', $validated['subject_id'])
            ->where('exam_type', $validated['exam_type'])
            ->where('semester', $validated['semester'])
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'A score for this student, subject, exam and semester already exists.',
            ], 409);
        }

        $score = Score::create($validated);

        return response()->json([
            'message' => 'Score recorded successfully',
            'score' => $score->load([
                'student:id,firstName,middleName,surname',
                'subject:id,classId,subjectName,teacherId',
                'class:id,class_name,section,room_no',
            ]),
        ], 201);
    }

    public function getScore(Request $request, int $id): JsonResponse
    {
        $score = Score::with([
            'student:id,firstName,middleName,surname',
            'subject:id,classId,subjectName,teacherId',
            'class:id,class_name,section,room_no',
        ])->find($id);

        if (! $score) {
            return response()->json(['message' => 'Score not found'], 404);
        }

        if (! $this->userCanAccessScore($request, $score)) {
            return response()->json(['message' => 'Not authorized to view this score'], 403);
        }

        return response()->json([
            'message' => 'Score retrieved successfully',
            'score' => $score,
        ], 200);
    }

    public function getScoresByClass(Request $request, int $classId): JsonResponse
    {
        if (! $this->userCanAccessClass($request, $classId)) {
            return response()->json(['message' => 'Not authorized to view this class scores'], 403);
        }

        $query = Score::where('class_id', $classId)
            ->with([
                'student:id,firstName,middleName,surname',
                'subject:id,classId,subjectName,teacherId',
            ])
            ->orderBy('exam_type')
            ->orderBy('subject_id');

        if ($this->isTeacherContext($request)) {
            $query->whereIn('subject_id', $this->teacherSubjectIds($request, $classId))
                ->whereHas('student', fn ($student) => $student->where('classId', $classId));
        } elseif ($request->user()?->role === 'student') {
            $student = $this->ownStudent($request);

            $query->where('student_id', $student?->id ?? 0)
                ->whereHas('subject', fn ($subject) => $subject->where('classId', $classId));
        }

        return response()->json([
            'message' => 'Scores retrieved successfully',
            'scores' => $query->get(),
        ], 200);
    }

    public function getStudentScores(Request $request, int $studentId): JsonResponse
    {
        $student = Student::find($studentId);

        if (! $student) {
            return response()->json(['message' => 'Student not found'], 404);
        }

        if (! $this->teacherCanAccessStudent($request, $student)) {
            return response()->json(['message' => "Not authorized to view this student's scores"], 403);
        }

        $query = Score::where('student_id', $studentId)
            ->with([
                'subject:id,classId,subjectName,teacherId',
                'class:id,class_name,section,room_no',
            ])
            ->orderBy('exam_type')
            ->orderBy('subject_id');

        if ($this->isTeacherContext($request)) {
            $query->where('class_id', $student->classId)
                ->whereIn('subject_id', $this->teacherSubjectIds($request, (int) $student->classId));
        } elseif ($request->user()?->role === 'student') {
            $query->where('class_id', $student->classId)
                ->whereHas('subject', fn ($subject) => $subject->where('classId', $student->classId));
        }

        return response()->json([
            'message' => 'Scores retrieved successfully',
            'scores' => $query->get(),
        ], 200);
    }

    public function updateScore(Request $request, int $id): JsonResponse
    {
        $score = Score::find($id);

        if (! $score) {
            return response()->json(['message' => 'Score not found'], 404);
        }

        $validated = $request->validate([
            'student_id' => ['sometimes', TenantExists::make('students')],
            'subject_id' => ['sometimes', TenantExists::make('subjects')],
            'class_id' => ['sometimes', TenantExists::make('classes')],
            'exam_type' => 'sometimes|string|max:255',
            'semester' => 'sometimes|string|max:255',
            'marks_obtained' => 'sometimes|integer|min:0|lte:total_marks',
            'total_marks' => 'sometimes|integer|min:1',
        ]);

        $targetSubjectId = (int) ($validated['subject_id'] ?? $score->subject_id);
        $targetClassId = (int) ($validated['class_id'] ?? $score->class_id);
        $targetStudentId = (int) ($validated['student_id'] ?? $score->student_id);

        if ($this->isTeacherContext($request)) {
            if (! $this->teacherCanAccessScore($request, $score)
                || ! $this->teacherCanManageScoreState($request, $targetSubjectId, $targetClassId, $targetStudentId)) {
                return response()->json(['message' => 'You can only update scores for your own subjects'], 403);
            }
        }

        $duplicate = Score::where('student_id', $validated['student_id'] ?? $score->student_id)
            ->where('subject_id', $validated['subject_id'] ?? $score->subject_id)
            ->where('exam_type', $validated['exam_type'] ?? $score->exam_type)
            ->where('semester', $validated['semester'] ?? $score->semester)
            ->where('id', '!=', $score->id)
            ->exists();

        if ($duplicate) {
            return response()->json([
                'message' => 'A score for this student, subject, exam and semester already exists.',
            ], 409);
        }

        $score->update($validated);

        return response()->json([
            'message' => 'Score updated successfully',
            'score' => $score->load([
                'student:id,firstName,middleName,surname',
                'subject:id,classId,subjectName,teacherId',
                'class:id,class_name,section,room_no',
            ]),
        ], 200);
    }

    public function deleteScore(Request $request, int $id): JsonResponse
    {
        $score = Score::find($id);

        if (! $score) {
            return response()->json(['message' => 'Score not found'], 404);
        }

        if ($this->isTeacherContext($request) && ! $this->teacherCanAccessScore($request, $score)) {
            return response()->json(['message' => 'You can only delete scores for your own subjects'], 403);
        }

        $score->delete();

        return response()->json([
            'message' => 'Score deleted successfully',
        ], 200);
    }
}
