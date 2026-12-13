<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Middleware\ResolveActingContext;
use App\Models\Homework;
use App\Models\Score;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

trait ResolvesAcademicTeacher
{
    protected function actingAcademicTeacher(Request $request): ?Teacher
    {
        if ($request->attributes->get(ResolveActingContext::ACTING_AS_ATTRIBUTE) !== 'teacher') {
            return null;
        }

        $teacherId = (int) $request->attributes->get(ResolveActingContext::TEACHER_ID_ATTRIBUTE, 0);

        if ($teacherId <= 0) {
            return null;
        }

        return Teacher::whereKey($teacherId)
            ->where('user_id', $request->user()?->id)
            ->first();
    }

    protected function isTeacherContext(Request $request): bool
    {
        return $request->user()?->role === 'teacher'
            || $request->attributes->get(ResolveActingContext::ACTING_AS_ATTRIBUTE) === 'teacher';
    }

    protected function academicTeacher(Request $request): ?Teacher
    {
        if ($request->attributes->get(ResolveActingContext::ACTING_AS_ATTRIBUTE) === 'teacher') {
            return $this->actingAcademicTeacher($request);
        }

        return Teacher::where('user_id', $request->user()?->id)->first();
    }

    protected function ownStudent(Request $request): ?Student
    {
        $user = $request->user();

        if ($user === null || $user->role !== 'student') {
            return null;
        }

        return Student::where('user_id', $user->id)->first();
    }

    protected function teacherCanAccessClass(Request $request, int $classId): bool
    {
        if (! $this->isTeacherContext($request)) {
            return true;
        }

        $teacher = $this->academicTeacher($request);

        return $teacher !== null && $teacher->authorizedClassIds()->contains($classId);
    }

    protected function userCanAccessClass(Request $request, int $classId): bool
    {
        if ($request->user()?->role === 'student') {
            $student = $this->ownStudent($request);

            return $student !== null && (int) $student->classId === $classId;
        }

        return $this->teacherCanAccessClass($request, $classId);
    }

    protected function teacherCanAccessSubject(Request $request, int $subjectId): bool
    {
        if (! $this->isTeacherContext($request)) {
            return true;
        }

        $teacher = $this->academicTeacher($request);
        $subject = Subject::find($subjectId);

        return $teacher !== null
            && $subject !== null
            && (int) $subject->teacherId === (int) $teacher->id
            && $teacher->authorizedClassIds()->contains((int) $subject->classId);
    }

    protected function teacherCanAccessStudent(Request $request, Student $student): bool
    {
        if ($request->user()?->role === 'student') {
            $own = $this->ownStudent($request);

            return $own !== null && (int) $own->id === (int) $student->id;
        }

        if (! $this->isTeacherContext($request)) {
            return true;
        }

        $teacher = $this->academicTeacher($request);

        return $teacher !== null && $teacher->authorizedClassIds()->contains((int) $student->classId);
    }

    protected function teacherSubjectIds(Request $request, ?int $classId = null): Collection
    {
        if (! $this->isTeacherContext($request)) {
            return collect();
        }

        $teacher = $this->academicTeacher($request);

        if ($teacher === null) {
            return collect();
        }

        return Subject::where('teacherId', $teacher->id)
            ->when($classId !== null, fn ($query) => $query->where('classId', $classId))
            ->pluck('id');
    }

    protected function teacherCanManageHomeworkState(Request $request, int $subjectId, int $classId): bool
    {
        if (! $this->isTeacherContext($request)) {
            return true;
        }

        $teacher = $this->academicTeacher($request);
        $subject = Subject::find($subjectId);

        return $teacher !== null
            && $subject !== null
            && (int) $subject->teacherId === (int) $teacher->id
            && (int) $subject->classId === $classId
            && $teacher->authorizedClassIds()->contains($classId);
    }

    protected function teacherCanAccessHomework(Request $request, Homework $homework): bool
    {
        return $this->teacherCanManageHomeworkState(
            $request,
            (int) $homework->subject_id,
            (int) $homework->class_id
        );
    }

    protected function userCanAccessHomework(Request $request, Homework $homework): bool
    {
        if ($request->user()?->role === 'student') {
            $student = $this->ownStudent($request);
            $subject = Subject::find($homework->subject_id);

            return $student !== null
                && $subject !== null
                && (int) $student->classId === (int) $homework->class_id
                && (int) $subject->classId === (int) $homework->class_id;
        }

        return $this->teacherCanAccessHomework($request, $homework);
    }

    protected function teacherCanManageScoreState(Request $request, int $subjectId, int $classId, int $studentId): bool
    {
        if (! $this->isTeacherContext($request)) {
            return true;
        }

        $teacher = $this->academicTeacher($request);
        $subject = Subject::find($subjectId);
        $student = Student::find($studentId);

        return $teacher !== null
            && $subject !== null
            && $student !== null
            && (int) $subject->teacherId === (int) $teacher->id
            && (int) $subject->classId === $classId
            && (int) $student->classId === $classId
            && $teacher->authorizedClassIds()->contains($classId);
    }

    protected function teacherCanAccessScore(Request $request, Score $score): bool
    {
        return $this->teacherCanManageScoreState(
            $request,
            (int) $score->subject_id,
            (int) $score->class_id,
            (int) $score->student_id
        );
    }

    protected function userCanAccessScore(Request $request, Score $score): bool
    {
        if ($request->user()?->role === 'student') {
            $student = $this->ownStudent($request);

            return $student !== null
                && (int) $student->id === (int) $score->student_id
                && (int) $student->classId === (int) $score->class_id;
        }

        return $this->teacherCanAccessScore($request, $score);
    }
}
