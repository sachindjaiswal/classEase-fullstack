<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Student;
use App\Rules\TenantExists;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnnouncementController extends Controller
{
    public function createAnnouncement(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'class_id' => ['nullable', TenantExists::make('classes')],
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        if ($user->role === 'teacher') {
            $teacher = $user->teacher;

            if (! $teacher) {
                return response()->json([
                    'message' => 'You are not authorized to create announcements.',
                ], 403);
            }

            if ($validated['class_id'] === null) {
                return response()->json([
                    'message' => 'Teachers cannot create general announcements.',
                ], 403);
            }

            if (! $teacher->authorizedClassIds()->contains((int) $validated['class_id'])) {
                return response()->json([
                    'message' => 'You are not assigned to this class.',
                ], 403);
            }
        }

        $announcement = Announcement::create([
            ...$validated,
            'posted_by' => $user->id,
        ]);

        return response()->json([
            'message' => 'Announcement created successfully',
            'announcement' => $announcement->load(['class', 'poster:id,name']),
        ], 201);
    }

    public function getAnnouncements(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Announcement::with(['class', 'poster:id,name']);

        if ($user->role === 'student') {
            $classId = $user->student?->classId;

            if ($classId === null) {
                $query->whereNull('class_id');
            } else {
                $query->visibleToStudentClass((int) $classId);
            }
        }

        $announcements = $query->orderBy('created_at', 'desc')->get();

        return response()->json([
            'message' => 'Announcements retrieved successfully',
            'announcements' => $announcements,
        ], 200);
    }

    public function getAnnouncementsByClass(Request $request, int $classId): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'student') {
            $ownClassId = $user->student?->classId;

            if ($ownClassId === null || (int) $classId !== (int) $ownClassId) {
                return response()->json([
                    'message' => 'You are not authorized to view this class feed.',
                ], 403);
            }
        }

        $announcements = Announcement::where(function ($query) use ($classId) {
            $query->where('class_id', $classId)
                ->orWhereNull('class_id');
        })
            ->with(['class', 'poster:id,name'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'message' => 'Announcements retrieved successfully',
            'announcements' => $announcements,
        ], 200);
    }

    public function getAnnouncement(Request $request, int $id): JsonResponse
    {
        $announcement = Announcement::with(['class', 'poster:id,name'])->find($id);

        if (! $announcement) {
            return response()->json(['message' => 'Announcement not found'], 404);
        }

        $user = $request->user();

        if ($user->role === 'student') {
            $classId = (int) ($user->student?->classId ?? 0);

            if (! $announcement->isVisibleToStudentClass($classId)) {
                return response()->json([
                    'message' => 'You are not authorized to view this announcement.',
                ], 403);
            }
        }

        return response()->json([
            'message' => 'Announcement retrieved successfully',
            'announcement' => $announcement,
        ], 200);
    }

    public function updateAnnouncement(Request $request, int $id): JsonResponse
    {
        $announcement = Announcement::find($id);

        if (! $announcement) {
            return response()->json(['message' => 'Announcement not found'], 404);
        }

        $validated = $request->validate([
            'class_id' => ['nullable', TenantExists::make('classes')],
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
        ]);

        $user = $request->user();

        if ($user->role === 'teacher') {
            $teacher = $user->teacher;

            if (! $teacher || (int) $announcement->posted_by !== (int) $user->id) {
                return response()->json([
                    'message' => 'You can only update announcements you created.',
                ], 403);
            }

            $newClassId = array_key_exists('class_id', $validated)
                ? $validated['class_id']
                : $announcement->class_id;

            if ($newClassId === null || ! $teacher->authorizedClassIds()->contains((int) $newClassId)) {
                return response()->json([
                    'message' => 'You can only keep this announcement in a class you are assigned to.',
                ], 403);
            }
        }

        $announcement->update($validated);

        return response()->json([
            'message' => 'Announcement updated successfully',
            'announcement' => $announcement->load(['class', 'poster:id,name']),
        ], 200);
    }

    public function deleteAnnouncement(Request $request, int $id): JsonResponse
    {
        $announcement = Announcement::find($id);

        if (! $announcement) {
            return response()->json(['message' => 'Announcement not found'], 404);
        }

        $user = $request->user();

        if ($user->role === 'teacher' && (int) $announcement->posted_by !== (int) $user->id) {
            return response()->json([
                'message' => 'You can only delete announcements you created.',
            ], 403);
        }

        $announcement->delete();

        return response()->json([
            'message' => 'Announcement deleted successfully',
        ], 200);
    }

    public function getAnnouncementsByStudent(Request $request, int $studentId): JsonResponse
    {
        $student = Student::find($studentId);

        if (! $student) {
            return response()->json(['message' => 'Student not found'], 404);
        }

        if (! $this->canViewStudent($request, $student)) {
            return response()->json([
                'message' => "You are not authorized to view this student's announcements.",
            ], 403);
        }

        $announcements = Announcement::where(function ($query) use ($student) {
            $query->where('class_id', $student->classId)
                ->orWhereNull('class_id');
        })
            ->with(['class', 'poster:id,name'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'message' => 'Announcements retrieved successfully',
            'announcements' => $announcements,
        ], 200);
    }

    /**
     * Existing self-record authorization pattern (mirrors
     * StudentController::canViewStudent): students may only access their
     * own Student record; staff roles keep their existing access.
     */
    private function canViewStudent(Request $request, Student $student): bool
    {
        if ($request->user()?->role !== 'student') {
            return true;
        }

        $own = Student::where('user_id', $request->user()->id)->first();

        return $own !== null && $own->id === $student->id;
    }
}
