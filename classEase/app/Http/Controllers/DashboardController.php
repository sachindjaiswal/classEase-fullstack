<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesAcademicTeacher;
use App\Models\Announcement;
use App\Models\classes;
use App\Models\Homework;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use ResolvesAcademicTeacher;

    public function getStats(Request $request): JsonResponse
    {
        if ($this->isTeacherContext($request)) {
            return response()->json(['message' => 'Dashboard statistics are not available in Teacher mode'], 403);
        }

        return response()->json([
            'teachers' => Teacher::count(),
            'students' => Student::count(),
            'classes' => classes::count(),
            'subjects' => Subject::count(),
        ], 200);
    }

    public function getFeed(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = $user?->role;

        $announcementsQuery = Announcement::with(['class', 'poster:id,name']);
        $homeworksQuery = Homework::with(['class', 'subject', 'teacher:id,first_name,middle_name,surname']);

        if ($this->isTeacherContext($request)) {
            // Teachers see every announcement in their tenant; homework
            // visibility follows the same subject ownership as the
            // homework endpoints.
            $homeworksQuery->whereIn('subject_id', $this->teacherSubjectIds($request)->all());
        } elseif ($role === 'admin') {
            // Admin sees everything.
        } else {
            $student = $user?->student;
            $classId = $student?->classId;

            $announcementsQuery->where(function ($query) use ($classId) {
                $query->whereNull('class_id');
                if (is_numeric($classId)) {
                    $query->orWhere('class_id', $classId);
                }
            });

            $homeworksQuery->where(function ($query) use ($classId) {
                if (is_numeric($classId)) {
                    $query->where('class_id', $classId);
                }
            });
        }

        $announcements = $announcementsQuery->orderBy('created_at', 'desc')->get();
        $homeworks = $homeworksQuery->orderBy('due_date', 'asc')->get();

        return response()->json([
            'message' => 'Dashboard feed retrieved successfully',
            'announcements' => $announcements,
            'homeworks' => $homeworks,
        ], 200);
    }
}
