<?php

namespace App\Http\Controllers;

use App\Models\classes;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Timetable;
use App\Rules\TenantExists;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TimetableController extends Controller
{
    public const DAYS = [
        'Monday',
        'Tuesday',
        'Wednesday',
        'Thursday',
        'Friday',
    ];

    public function saveTimetable(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'teacher') {
            return response()->json([
                'message' => 'Teachers have read-only timetable access.',
            ], 403);
        }

        $validated = $request->validate([
            'class_id' => ['required', TenantExists::make('classes')],
            'day' => ['nullable', 'string', 'in:'.implode(',', self::DAYS)],
            'slots' => ['required', 'array'],
            'slots.*.day' => ['required', 'string', 'in:'.implode(',', self::DAYS)],
            'slots.*.period' => ['required', 'string', 'max:50'],
            'slots.*.subject_id' => ['nullable', TenantExists::make('subjects')],
            'slots.*.teacher_id' => ['nullable', TenantExists::make('teachers')],
            'slots.*.start_time' => ['nullable', 'date_format:H:i'],
            'slots.*.end_time' => ['nullable', 'date_format:H:i'],
        ]);

        $classId = $validated['class_id'];
        $day = $validated['day'] ?? null;

        $slots = $day !== null
            ? array_values(array_filter(
                $validated['slots'],
                static fn (array $slot): bool => $slot['day'] === $day,
            ))
            : $validated['slots'];

        $submittedKey = array_map(
            static fn (array $slot): string => $slot['day'].'|'.$slot['period'],
            $slots,
        );

        if (count($submittedKey) !== count(array_unique($submittedKey))) {
            throw ValidationException::withMessages([
                'slots' => 'Duplicate day/period pairs are not allowed in a single batch.',
            ]);
        }

        // Class-ownership is only enforced for the slots that will actually
        // be written (i.e. after the optional day filter above).
        Validator::make(
            ['slots' => $slots],
            ['slots.*.subject_id' => ['nullable', TenantExists::make('subjects')->where('classId', (int) $classId)]],
        )->validate();

        // Teacher assignment is derived exactly like the write loop below:
        // an explicit slot teacher wins, otherwise the subject's teacher.
        $subjectTeacherMap = Subject::whereIn('id', array_values(array_filter(array_map(
            static fn (array $slot): ?int => isset($slot['subject_id']) ? (int) $slot['subject_id'] : null,
            $slots,
        ))))->pluck('teacherId', 'id');

        $effectiveTeachers = array_map(static function (array $slot) use ($subjectTeacherMap): ?int {
            $teacherId = $slot['teacher_id'] ?? null;

            if ($teacherId === null && isset($slot['subject_id'])) {
                $teacherId = $subjectTeacherMap->get((int) $slot['subject_id']);
            }

            return $teacherId === null ? null : (int) $teacherId;
        }, $slots);

        $this->assertTeachersAvailable($slots, $effectiveTeachers, (int) $classId);

        $existingQuery = Timetable::where('class_id', $classId);
        if ($day !== null) {
            $existingQuery->where('day', $day);
        }

        $existingEntries = $existingQuery
            ->get()
            ->keyBy(fn (Timetable $entry): string => $entry->day.'|'.$entry->period);

        $keysToRemove = array_diff($existingEntries->keys()->all(), $submittedKey);

        if ($keysToRemove !== []) {
            $pairs = array_map(
                static function (string $key): array {
                    [$existingDay, $period] = explode('|', $key, 2);

                    return ['day' => $existingDay, 'period' => $period];
                },
                $keysToRemove,
            );

            Timetable::where('class_id', $classId)
                ->where(function (Builder $query) use ($pairs): void {
                    foreach ($pairs as $pair) {
                        $query->orWhere(function (Builder $inner) use ($pair): void {
                            $inner->where('day', $pair['day'])->where('period', $pair['period']);
                        });
                    }
                })
                ->delete();
        }

        foreach ($slots as $slot) {
            $subjectId = $slot['subject_id'] ?? null;
            $teacherId = $slot['teacher_id'] ?? null;

            if ($teacherId === null && $subjectId !== null) {
                $teacherId = $subjectTeacherMap->get((int) $subjectId);
            }

            $key = $slot['day'].'|'.$slot['period'];
            $entry = $existingEntries->get($key);

            $attributes = [
                'class_id' => $classId,
                'subject_id' => $subjectId,
                'teacher_id' => $teacherId,
                'start_time' => $slot['start_time'] ?? null,
                'end_time' => $slot['end_time'] ?? null,
            ];

            if ($entry instanceof Timetable) {
                $entry->fill($attributes)->save();
            } else {
                Timetable::create(array_merge($attributes, [
                    'day' => $slot['day'],
                    'period' => $slot['period'],
                ]));
            }
        }

        return response()->json([
            'message' => 'Timetable saved successfully',
            'timetable' => $this->timetableForClass($classId),
        ], 200);
    }

    public function getTimetableByClass(Request $request, int $classId): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'teacher') {
            $teacher = $user->teacher;

            if (! $teacher || ! $teacher->authorizedClassIds()->contains((int) $classId)) {
                return response()->json([
                    'message' => 'You are not authorized to view this class timetable.',
                ], 403);
            }
        } elseif ($user->role === 'student') {
            $ownClassId = $user->student?->classId;

            if ($ownClassId === null || (int) $classId !== (int) $ownClassId) {
                return response()->json([
                    'message' => 'You are not authorized to view this class timetable.',
                ], 403);
            }
        }

        if (! classes::find($classId)) {
            return response()->json(['message' => 'Class not found'], 404);
        }

        return response()->json([
            'message' => 'Timetable retrieved successfully',
            'timetable' => $this->timetableForClass($classId),
        ], 200);
    }

    public function getTimetableByTeacher(Request $request, int $teacherId): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'student') {
            return response()->json([
                'message' => 'You are not authorized to view teacher timetables.',
            ], 403);
        }

        if ($user->role === 'teacher') {
            $ownTeacherId = $user->teacher?->id;

            if ($ownTeacherId === null || (int) $teacherId !== (int) $ownTeacherId) {
                return response()->json([
                    'message' => 'You are not authorized to view this teacher timetable.',
                ], 403);
            }
        }

        if (! Teacher::find($teacherId)) {
            return response()->json(['message' => 'Teacher not found'], 404);
        }

        $timetable = Timetable::with(['class', 'subject', 'teacher'])
            ->where('teacher_id', $teacherId)
            ->orderBy('day')
            ->orderByRaw('CAST(period AS UNSIGNED)')
            ->get();

        return response()->json([
            'message' => 'Timetable retrieved successfully',
            'timetable' => $timetable,
        ], 200);
    }

    public function updateTimetable(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'teacher') {
            return response()->json([
                'message' => 'Teachers have read-only timetable access.',
            ], 403);
        }

        $entry = Timetable::find($id);

        if (! $entry) {
            return response()->json(['message' => 'Timetable entry not found'], 404);
        }

        $validated = $request->validate([
            'day' => ['sometimes', 'string', 'in:'.implode(',', self::DAYS)],
            'period' => ['sometimes', 'string', 'max:50'],
            'subject_id' => ['nullable', TenantExists::make('subjects')->where('classId', $entry->class_id)],
            'teacher_id' => ['nullable', TenantExists::make('teachers')],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
        ]);

        $finalDay = array_key_exists('day', $validated) ? $validated['day'] : $entry->day;
        $finalPeriod = array_key_exists('period', $validated) ? $validated['period'] : $entry->period;
        $finalTeacherId = array_key_exists('teacher_id', $validated)
            ? $validated['teacher_id']
            : $entry->teacher_id;

        $finalClassId = $entry->class_id;

        DB::transaction(function () use ($entry, $validated, $finalClassId, $finalDay, $finalPeriod, $finalTeacherId): void {
            if ($finalTeacherId !== null) {
                $taken = Timetable::where('teacher_id', (int) $finalTeacherId)
                    ->where('day', $finalDay)
                    ->where('period', $finalPeriod)
                    ->where('class_id', '!=', $finalClassId)
                    ->whereKeyNot($entry->id)
                    ->lockForUpdate()
                    ->first();

                if ($taken !== null) {
                    throw ValidationException::withMessages([
                        'teacher_id' => 'That teacher is already scheduled at this day and period in another class.',
                    ]);
                }
            }

            // Moving onto an occupied slot in the same class replaces the
            // destination occupant (it is never swapped to the old slot).
            $occupant = Timetable::where('class_id', $finalClassId)
                ->where('day', $finalDay)
                ->where('period', $finalPeriod)
                ->whereKeyNot($entry->id)
                ->lockForUpdate()
                ->first();

            if ($occupant !== null) {
                $occupant->delete();
            }

            $entry->update($validated);
        });

        return response()->json([
            'message' => 'Timetable entry updated successfully',
            'entry' => $entry->load(['class', 'subject', 'teacher']),
        ], 200);
    }

    public function deleteTimetable(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'teacher') {
            return response()->json([
                'message' => 'Teachers have read-only timetable access.',
            ], 403);
        }

        $entry = Timetable::find($id);

        if (! $entry) {
            return response()->json(['message' => 'Timetable entry not found'], 404);
        }

        $entry->delete();

        return response()->json([
            'message' => 'Timetable entry deleted successfully',
        ], 200);
    }

    /**
     * Guard against the same teacher being scheduled in two different
     * classes at the same day and period, both within the submitted batch
     * and against existing entries in other classes. Entries in the class
     * being replaced are intentionally ignored.
     *
     * @param  array<int, array<string, mixed>>  $slots
     * @param  array<int, int|null>  $teacherIds
     */
    private function assertTeachersAvailable(array $slots, array $teacherIds, int $classId): void
    {
        $seen = [];

        foreach ($slots as $index => $slot) {
            $teacherId = $teacherIds[$index] ?? null;

            if ($teacherId === null) {
                continue;
            }

            $key = $teacherId.'|'.$slot['day'].'|'.$slot['period'];

            if (isset($seen[$key])) {
                throw ValidationException::withMessages([
                    'slots' => 'The same teacher cannot be scheduled twice at the same day and period.',
                ]);
            }

            $seen[$key] = true;
        }

        foreach ($slots as $index => $slot) {
            $teacherId = $teacherIds[$index] ?? null;

            if ($teacherId === null) {
                continue;
            }

            $taken = Timetable::where('teacher_id', $teacherId)
                ->where('day', $slot['day'])
                ->where('period', $slot['period'])
                ->where('class_id', '!=', $classId)
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'slots' => 'That teacher is already scheduled at this day and period in another class.',
                ]);
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function timetableForClass(int $classId): array
    {
        return Timetable::with(['class', 'subject', 'teacher'])
            ->where('class_id', $classId)
            ->orderBy('period', 'asc')
            ->get()
            ->toArray();
    }
}
