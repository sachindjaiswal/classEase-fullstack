<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Middleware\ResolveActingContext;
use App\Models\Teacher;
use Illuminate\Http\Request;

/**
 * Resolves the effective Teacher for attendance authorization.
 *
 * Ordinary teachers keep their existing profile lookup. An admin with a
 * validated acting context uses the linked profile carried in the request
 * attributes, never a client-supplied teacher id.
 */
trait ResolvesAttendanceTeacher
{
    protected function actingTeacher(Request $request): ?Teacher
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

    protected function teacherForAttendance(Request $request): ?Teacher
    {
        if ($request->attributes->get(ResolveActingContext::ACTING_AS_ATTRIBUTE) === 'teacher') {
            return $this->actingTeacher($request);
        }

        if ($request->user()?->role === 'teacher') {
            return Teacher::where('user_id', $request->user()->id)->first();
        }

        return null;
    }

    protected function teacherIdentity(Request $request): ?Teacher
    {
        if ($request->attributes->get(ResolveActingContext::ACTING_AS_ATTRIBUTE) === 'teacher') {
            return $this->actingTeacher($request);
        }

        return Teacher::where('user_id', $request->user()?->id)->first();
    }
}
