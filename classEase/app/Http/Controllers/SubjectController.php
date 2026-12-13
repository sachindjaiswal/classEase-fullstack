<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesAcademicTeacher;
use App\Models\Subject;
use App\Rules\TenantExists;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubjectController extends Controller
{
    use ResolvesAcademicTeacher;

    // Get all subjects
    public function getAllSubjects(Request $request): JsonResponse
    {
        $query = Subject::with([
            'class',
            'teacher',
        ]);

        if ($this->isTeacherContext($request)) {
            $query->where('teacherId', $this->academicTeacher($request)?->id ?? 0);
        }

        $subjects = $query->get();

        return response()->json([
            'message' => 'Subjects retrieved successfully',
            'subjects' => $subjects,
        ]);
    }

    // Get all subjects for a class
    public function getSubjectsByClass(Request $request, int $classId): JsonResponse
    {
        $query = Subject::with([
            'class',
            'teacher',
        ])->where('classId', $classId);

        if ($this->isTeacherContext($request)) {
            if (! $this->teacherCanAccessClass($request, $classId)) {
                return response()->json([
                    'message' => 'You are not authorized to view this class subjects',
                ], 403);
            }

            $query->where('teacherId', $this->academicTeacher($request)?->id ?? 0);
        }

        $subjects = $query->get();

        return response()->json([
            'message' => 'Subjects retrieved successfully',
            'subjects' => $subjects,
        ], 200);
    }

    // Get one subject
    public function getSubject(Request $request, int $id): JsonResponse
    {
        $subject = Subject::with([
            'class',
            'teacher',
        ])->find($id);

        if (! $subject) {
            return response()->json([
                'message' => 'Subject not found',
            ], 404);
        }

        if (! $this->teacherCanAccessSubject($request, $id)) {
            return response()->json([
                'message' => 'You are not authorized to view this subject',
            ], 403);
        }

        return response()->json([
            'message' => 'Subject retrieved successfully',
            'subject' => $subject,
        ]);
    }

    // Create subject
    public function createSubject(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'classId' => ['required', TenantExists::make('classes')],
            'subjectName' => ['required', 'string', 'max:255'],
            'teacherId' => ['required', TenantExists::make('teachers')],
        ]);

        $subject = Subject::create($validated);

        $subject->load([
            'class',
            'teacher',
        ]);

        return response()->json([
            'message' => 'Subject created successfully',
            'subject' => $subject,
        ], 201);
    }

    // Update subject
    public function updateSubject(Request $request, int $id): JsonResponse
    {
        $subject = Subject::find($id);

        if (! $subject) {
            return response()->json([
                'message' => 'Subject not found',
            ], 404);
        }

        $validated = $request->validate([
            'classId' => ['sometimes', TenantExists::make('classes')],
            'subjectName' => ['sometimes', 'string', 'max:255'],
            'teacherId' => ['sometimes', TenantExists::make('teachers')],
        ]);

        $subject->update($validated);

        $subject->load([
            'class',
            'teacher',
        ]);

        return response()->json([
            'message' => 'Subject updated successfully',
            'subject' => $subject,
        ]);
    }

    // Delete subject
    public function deleteSubject(int $id): JsonResponse
    {
        $subject = Subject::find($id);

        if (! $subject) {
            return response()->json([
                'message' => 'Subject not found',
            ], 404);
        }

        $subject->delete();

        return response()->json([
            'message' => 'Subject deleted successfully',
        ]);
    }
}
