<?php

use App\Models\classes;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Tenant;
use App\Models\Timetable;
use App\Models\User;
use App\Tenant\TenantContext;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

function timetableAuthClass(string $name): classes
{
    return classes::create([
        'class_name' => $name,
        'section' => 'A',
        'room_no' => '101',
    ]);
}

function timetableAuthTeacher(string $email, ?classes $classTeacherOf = null, ?classes $subjectTeacherOf = null): array
{
    $user = User::factory()->create(['role' => 'teacher']);
    $teacher = Teacher::create([
        'user_id' => $user->id,
        'first_name' => 'Meera',
        'middle_name' => '',
        'surname' => 'Iyer',
        'email' => $email,
        'contact' => '9123456789',
        'designation' => 'Mathematics',
        'monthly_salary' => 25000,
    ]);

    if ($classTeacherOf !== null) {
        $classTeacherOf->update(['class_teacher' => $teacher->id]);
    }

    if ($subjectTeacherOf !== null) {
        Subject::create([
            'classId' => $subjectTeacherOf->id,
            'subjectName' => 'Mathematics',
            'teacherId' => $teacher->id,
        ]);
    }

    return [$user, $teacher];
}

function timetableAuthStudent(int $classId, string $email): array
{
    $user = User::factory()->create(['role' => 'student']);
    $student = Student::create([
        'user_id' => $user->id,
        'classId' => $classId,
        'firstName' => 'Arjun',
        'middleName' => '',
        'surname' => 'Mehta',
        'email' => $email,
        'password' => Hash::make('secret123'),
        'contact' => '9000000001',
        'parentContact' => '9000000002',
        'address' => 'Test address',
    ]);

    return [$user, $student];
}

function timetableAuthPlatformAdmin(): User
{
    $previous = TenantContext::id();
    TenantContext::set(null);

    $user = User::factory()->create(['role' => 'platform_admin', 'tenant_id' => null]);

    TenantContext::set($previous);

    return $user;
}

function timetableAuthSlot(int $classId, string $day, string $period, ?int $subjectId = null, ?int $teacherId = null): Timetable
{
    return Timetable::create([
        'class_id' => $classId,
        'day' => $day,
        'period' => $period,
        'subject_id' => $subjectId,
        'teacher_id' => $teacherId,
    ]);
}

function timetableAuthSubject(int $classId, string $name = 'Science'): Subject
{
    return Subject::create([
        'classId' => $classId,
        'subjectName' => $name,
    ]);
}

function timetableAuthForeignTenant(): Tenant
{
    return Tenant::query()->firstOrCreate(
        ['slug' => 'tt-other-school'],
        ['name' => 'Timetable Other School'],
    );
}

function timetableAuthForeignClass(): classes
{
    $previous = TenantContext::id();
    TenantContext::set((int) timetableAuthForeignTenant()->id);

    $class = timetableAuthClass('Foreign Class');

    TenantContext::set($previous);

    return $class;
}

function timetableAuthForeignTeacher(): Teacher
{
    $previous = TenantContext::id();
    TenantContext::set((int) timetableAuthForeignTenant()->id);

    $user = User::factory()->create(['role' => 'teacher']);
    $teacher = Teacher::create([
        'user_id' => $user->id,
        'email' => $user->email,
        'first_name' => 'Foreign',
        'middle_name' => '',
        'surname' => 'Teacher',
        'contact' => '9000000009',
        'designation' => 'Foreign',
        'monthly_salary' => 10000,
    ]);

    TenantContext::set($previous);

    return $teacher;
}

function timetableAuthForeignSlot(): Timetable
{
    $previous = TenantContext::id();
    TenantContext::set((int) timetableAuthForeignTenant()->id);

    $slot = timetableAuthSlot(timetableAuthForeignClass()->id, 'Monday', '1st');

    TenantContext::set($previous);

    return $slot;
}

// ── Tenant Admin ─────────────────────────────────────────────

test('tenant admin can read a class timetable', function () {
    $class = timetableAuthClass('Grade 10');
    timetableAuthSlot($class->id, 'Monday', '1st');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->getJson("/api/timetable/class/{$class->id}")
        ->assertOk()
        ->assertJsonCount(1, 'timetable')
        ->assertJsonPath('timetable.0.day', 'Monday');
});

test('tenant admin can read any teacher timetable', function () {
    $class = timetableAuthClass('Grade 10');
    [, $teacher] = timetableAuthTeacher('tt-teacher-a@classease.test', null, $class);
    timetableAuthSlot($class->id, 'Monday', '1st', null, $teacher->id);

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->getJson("/api/timetable/teacher/{$teacher->id}")
        ->assertOk()
        ->assertJsonCount(1, 'timetable')
        ->assertJsonPath('timetable.0.teacher_id', $teacher->id);
});

test('tenant admin can batch save a timetable replacing omitted entries', function () {
    $class = timetableAuthClass('Grade 10');
    timetableAuthSlot($class->id, 'Monday', '1st');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'slots' => [
            ['day' => 'Tuesday', 'period' => '1st'],
        ],
    ])->assertOk()
        ->assertJsonCount(1, 'timetable')
        ->assertJsonPath('timetable.0.day', 'Tuesday');

    expect(Timetable::where('class_id', $class->id)->where('day', 'Monday')->exists())->toBeFalse()
        ->and(Timetable::where('class_id', $class->id)->where('day', 'Tuesday')->exists())->toBeTrue();
});

test('tenant admin can update a timetable entry', function () {
    $class = timetableAuthClass('Grade 10');
    $entry = timetableAuthSlot($class->id, 'Monday', '1st');
    timetableAuthSlot($class->id, 'Monday', '2nd');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$entry->id}", [
        'day' => 'Tuesday',
    ])->assertOk()
        ->assertJsonPath('entry.day', 'Tuesday');

    expect(Timetable::find($entry->id)->day)->toBe('Tuesday')
        ->and(Timetable::where('class_id', $class->id)->count())->toBe(2);
});

test('tenant admin can delete a timetable entry', function () {
    $class = timetableAuthClass('Grade 10');
    $entry = timetableAuthSlot($class->id, 'Monday', '1st');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->deleteJson("/api/timetable/{$entry->id}")->assertOk();

    expect(Timetable::find($entry->id))->toBeNull();
});

// ── Data integrity: teacher availability ─────────────────────

test('changing the assigned teacher on an entry does not conflict with itself', function () {
    $class = timetableAuthClass('Grade 10');
    [, $teacherA] = timetableAuthTeacher('tt-teacher-a@classease.test');
    [, $teacherB] = timetableAuthTeacher('tt-teacher-b@classease.test');
    $entry = timetableAuthSlot($class->id, 'Monday', '1st', null, $teacherA->id);

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$entry->id}", ['teacher_id' => $teacherB->id])
        ->assertOk()
        ->assertJsonPath('entry.teacher_id', $teacherB->id);

    expect(Timetable::find($entry->id)->teacher_id)->toBe($teacherB->id);
});

test('update rejects a teacher already scheduled in another class at the same time', function () {
    $classA = timetableAuthClass('Grade 10');
    $classB = timetableAuthClass('Grade 11');
    [, $teacher] = timetableAuthTeacher('tt-teacher-a@classease.test');
    $other = timetableAuthSlot($classB->id, 'Monday', '1st', null, $teacher->id);
    $entry = timetableAuthSlot($classA->id, 'Monday', '1st');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$entry->id}", ['teacher_id' => $teacher->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('teacher_id');

    expect(Timetable::find($entry->id)->teacher_id)->toBeNull()
        ->and(Timetable::find($other->id)->teacher_id)->toBe($teacher->id);
});

test('update allows a different teacher in another class at the same time', function () {
    $classA = timetableAuthClass('Grade 10');
    $classB = timetableAuthClass('Grade 11');
    [, $teacherA] = timetableAuthTeacher('tt-teacher-a@classease.test');
    [, $teacherB] = timetableAuthTeacher('tt-teacher-b@classease.test');
    timetableAuthSlot($classB->id, 'Monday', '1st', null, $teacherB->id);
    $entry = timetableAuthSlot($classA->id, 'Monday', '2nd', null, $teacherA->id);

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$entry->id}", ['period' => '1st'])
        ->assertOk()
        ->assertJsonPath('entry.period', '1st');

    expect(Timetable::find($entry->id)->period)->toBe('1st')
        ->and(Timetable::find($entry->id)->teacher_id)->toBe($teacherA->id);
});

test('updating an entry without changing teacher, day, or period does not self-conflict', function () {
    $class = timetableAuthClass('Grade 10');
    [, $teacher] = timetableAuthTeacher('tt-teacher-a@classease.test');
    $entry = timetableAuthSlot($class->id, 'Monday', '1st', null, $teacher->id);

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$entry->id}", ['start_time' => '09:00'])
        ->assertOk();

    expect(Timetable::find($entry->id)->start_time)->toBe('09:00')
        ->and(Timetable::find($entry->id)->teacher_id)->toBe($teacher->id);
});

test('partial update validates the effective teacher, day, and period', function () {
    $classA = timetableAuthClass('Grade 10');
    $classB = timetableAuthClass('Grade 11');
    [, $teacher] = timetableAuthTeacher('tt-teacher-a@classease.test');
    $other = timetableAuthSlot($classB->id, 'Monday', '1st', null, $teacher->id);
    $entry = timetableAuthSlot($classA->id, 'Monday', '1st', null, $teacher->id);

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$entry->id}", ['start_time' => '09:00'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('teacher_id');

    expect(Timetable::find($entry->id)->start_time)->toBeNull()
        ->and(Timetable::find($other->id)->teacher_id)->toBe($teacher->id);
});

test('tenant admin can partially update only the day when the slot is free', function () {
    $class = timetableAuthClass('Grade 10');
    $entry = timetableAuthSlot($class->id, 'Monday', '1st');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$entry->id}", ['day' => 'Friday'])
        ->assertOk()
        ->assertJsonPath('entry.day', 'Friday');

    expect(Timetable::find($entry->id)->day)->toBe('Friday')
        ->and(Timetable::find($entry->id)->period)->toBe('1st');
});

test('tenant admin can partially update only the period when the slot is free', function () {
    $class = timetableAuthClass('Grade 10');
    $entry = timetableAuthSlot($class->id, 'Monday', '1st');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$entry->id}", ['period' => '3rd'])
        ->assertOk()
        ->assertJsonPath('entry.period', '3rd');

    expect(Timetable::find($entry->id)->period)->toBe('3rd')
        ->and(Timetable::find($entry->id)->day)->toBe('Monday');
});

// ── Data integrity: subject class ownership ──────────────────

test('batch save rejects a subject that belongs to another class', function () {
    $class = timetableAuthClass('Grade 10');
    $otherClass = timetableAuthClass('Grade 11');
    $foreignSubject = timetableAuthSubject($otherClass->id, 'Geography');
    $existing = timetableAuthSlot($class->id, 'Monday', '1st');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'slots' => [
            ['day' => 'Tuesday', 'period' => '1st', 'subject_id' => $foreignSubject->id],
        ],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('slots.0.subject_id');

    expect(Timetable::where('class_id', $class->id)->count())->toBe(1)
        ->and(Timetable::find($existing->id))->not->toBeNull()
        ->and(Timetable::where('class_id', $class->id)->where('day', 'Tuesday')->exists())->toBeFalse();
});

test('update rejects a subject that belongs to another class', function () {
    $class = timetableAuthClass('Grade 10');
    $otherClass = timetableAuthClass('Grade 11');
    $foreignSubject = timetableAuthSubject($otherClass->id, 'Geography');
    $entry = timetableAuthSlot($class->id, 'Monday', '1st');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$entry->id}", ['subject_id' => $foreignSubject->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('subject_id');

    expect(Timetable::find($entry->id)->subject_id)->toBeNull();
});

test('batch save accepts a subject that belongs to the class', function () {
    $class = timetableAuthClass('Grade 10');
    $subject = timetableAuthSubject($class->id, 'Science');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'slots' => [
            ['day' => 'Monday', 'period' => '1st', 'subject_id' => $subject->id],
        ],
    ])->assertOk()
        ->assertJsonPath('timetable.0.subject_id', $subject->id);
});

test('update accepts a subject that belongs to the class', function () {
    $class = timetableAuthClass('Grade 10');
    $subject = timetableAuthSubject($class->id, 'Science');
    $entry = timetableAuthSlot($class->id, 'Monday', '1st');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$entry->id}", ['subject_id' => $subject->id])
        ->assertOk()
        ->assertJsonPath('entry.subject_id', $subject->id);

    expect(Timetable::find($entry->id)->subject_id)->toBe($subject->id);
});

test('batch save still accepts nullable subjects', function () {
    $class = timetableAuthClass('Grade 10');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'slots' => [
            ['day' => 'Monday', 'period' => '1st'],
        ],
    ])->assertOk();

    expect(Timetable::where('class_id', $class->id)->first()->subject_id)->toBeNull();
});

test('update still accepts a null subject', function () {
    $class = timetableAuthClass('Grade 10');
    $subject = timetableAuthSubject($class->id, 'Science');
    $entry = timetableAuthSlot($class->id, 'Monday', '1st', $subject->id);

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$entry->id}", ['subject_id' => null])
        ->assertOk();

    expect(Timetable::find($entry->id)->subject_id)->toBeNull();
});

// ── Data integrity: duplicate batch slots ─────────────────────

test('batch save rejects duplicate effective day/period pairs', function () {
    $class = timetableAuthClass('Grade 10');
    $existing = timetableAuthSlot($class->id, 'Monday', '1st');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'slots' => [
            ['day' => 'Tuesday', 'period' => '1st'],
            ['day' => 'Tuesday', 'period' => '1st'],
        ],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('slots');

    expect(Timetable::where('class_id', $class->id)->count())->toBe(1)
        ->and(Timetable::find($existing->id))->not->toBeNull();
});

test('duplicates only on filtered-out days do not cause rejection', function () {
    $class = timetableAuthClass('Grade 10');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'day' => 'Monday',
        'slots' => [
            ['day' => 'Monday', 'period' => '1st'],
            ['day' => 'Tuesday', 'period' => '1st'],
            ['day' => 'Tuesday', 'period' => '1st'],
        ],
    ])->assertOk();

    expect(Timetable::where('class_id', $class->id)->count())->toBe(1)
        ->and(Timetable::where('class_id', $class->id)->where('day', 'Monday')->exists())->toBeTrue()
        ->and(Timetable::where('class_id', $class->id)->where('day', 'Tuesday')->exists())->toBeFalse();
});

// ── Data integrity: replacing an occupied slot ───────────────

test('update into an occupied slot replaces the destination entry', function () {
    $class = timetableAuthClass('Grade 10');
    [, $teacherA] = timetableAuthTeacher('tt-teacher-a@classease.test');
    [, $teacherB] = timetableAuthTeacher('tt-teacher-b@classease.test');
    $subject = timetableAuthSubject($class->id, 'Mathematics');
    $source = timetableAuthSlot($class->id, 'Monday', '1st', $subject->id, $teacherA->id);
    $occupant = timetableAuthSlot($class->id, 'Monday', '2nd', null, $teacherB->id);

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$source->id}", ['day' => 'Monday', 'period' => '2nd'])
        ->assertOk()
        ->assertJsonPath('entry.id', $source->id)
        ->assertJsonPath('entry.period', '2nd');

    $updated = Timetable::find($source->id);

    expect($updated)->not->toBeNull()
        ->and($updated->day)->toBe('Monday')
        ->and($updated->period)->toBe('2nd')
        ->and($updated->subject_id)->toBe($subject->id)
        ->and($updated->teacher_id)->toBe($teacherA->id)
        ->and(Timetable::find($occupant->id))->toBeNull()
        ->and(Timetable::where('class_id', $class->id)->where('day', 'Monday')->where('period', '2nd')->count())->toBe(1)
        ->and(Timetable::where('class_id', $class->id)->where('period', '1st')->exists())->toBeFalse();
});

test('replacement ignores the displaced occupant teacher when checking availability', function () {
    $classA = timetableAuthClass('Grade 10');
    $classB = timetableAuthClass('Grade 11');
    [, $teacherA] = timetableAuthTeacher('tt-teacher-a@classease.test');
    [, $teacherB] = timetableAuthTeacher('tt-teacher-b@classease.test');
    // The displaced occupant's teacher is busy elsewhere at the destination
    // time; that must not block the incoming teacher A from replacing it.
    timetableAuthSlot($classB->id, 'Monday', '2nd', null, $teacherB->id);
    $source = timetableAuthSlot($classA->id, 'Monday', '1st', null, $teacherA->id);
    $occupant = timetableAuthSlot($classA->id, 'Monday', '2nd', null, $teacherB->id);

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$source->id}", ['period' => '2nd'])
        ->assertOk();

    expect(Timetable::find($source->id)->period)->toBe('2nd')
        ->and(Timetable::find($source->id)->teacher_id)->toBe($teacherA->id)
        ->and(Timetable::find($occupant->id))->toBeNull();
});

test('replacement is rejected when the incoming teacher is booked elsewhere', function () {
    $classA = timetableAuthClass('Grade 10');
    $classB = timetableAuthClass('Grade 11');
    [, $teacherT] = timetableAuthTeacher('tt-teacher-t@classease.test');
    [, $teacherX] = timetableAuthTeacher('tt-teacher-x@classease.test');
    timetableAuthSlot($classB->id, 'Monday', '1st', null, $teacherT->id);
    $source = timetableAuthSlot($classA->id, 'Monday', '2nd', null, $teacherT->id);
    $occupant = timetableAuthSlot($classA->id, 'Monday', '1st', null, $teacherX->id);

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$source->id}", ['period' => '1st'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('teacher_id');

    expect(Timetable::find($source->id)->period)->toBe('2nd')
        ->and(Timetable::find($occupant->id))->not->toBeNull()
        ->and(Timetable::find($occupant->id)->period)->toBe('1st');
});

test('updating the same occupied slot deletes no other entry', function () {
    $class = timetableAuthClass('Grade 10');
    $entry = timetableAuthSlot($class->id, 'Monday', '1st');
    $other = timetableAuthSlot($class->id, 'Monday', '2nd');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$entry->id}", ['start_time' => '09:00'])
        ->assertOk();

    expect(Timetable::find($entry->id)->start_time)->toBe('09:00')
        ->and(Timetable::find($other->id))->not->toBeNull()
        ->and(Timetable::where('class_id', $class->id)->count())->toBe(2);
});

test('partial update replaces an occupied destination using effective day and period', function () {
    $class = timetableAuthClass('Grade 10');
    $source = timetableAuthSlot($class->id, 'Monday', '1st');
    $occupant = timetableAuthSlot($class->id, 'Monday', '2nd');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    // day and teacher omitted: effective day/period come from the record.
    $this->putJson("/api/timetable/{$source->id}", ['period' => '2nd'])
        ->assertOk();

    expect(Timetable::find($source->id)->day)->toBe('Monday')
        ->and(Timetable::find($source->id)->period)->toBe('2nd')
        ->and(Timetable::find($occupant->id))->toBeNull()
        ->and(Timetable::where('class_id', $class->id)->where('period', '1st')->exists())->toBeFalse();
});

test('replacement never touches timetable entries in another tenant', function () {
    $class = timetableAuthClass('Grade 10');
    $source = timetableAuthSlot($class->id, 'Monday', '1st');
    $occupant = timetableAuthSlot($class->id, 'Monday', '2nd');
    $foreign = timetableAuthForeignSlot();

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/timetable/{$source->id}", ['period' => '2nd'])
        ->assertOk();

    $foreignFresh = $foreign->fresh();

    expect(Timetable::find($occupant->id))->toBeNull()
        ->and(Timetable::find($source->id)->period)->toBe('2nd')
        ->and($foreignFresh)->not->toBeNull()
        ->and($foreignFresh->day)->toBe('Monday')
        ->and($foreignFresh->period)->toBe('1st');
});

// ── Data integrity: batch teacher availability ───────────────

test('batch save allows the same period across classes with different teachers', function () {
    $classA = timetableAuthClass('Grade 10');
    $classB = timetableAuthClass('Grade 11');
    [, $teacherA] = timetableAuthTeacher('tt-teacher-a@classease.test');
    [, $teacherB] = timetableAuthTeacher('tt-teacher-b@classease.test');
    timetableAuthSlot($classB->id, 'Monday', '1st', null, $teacherB->id);

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $classA->id,
        'slots' => [
            ['day' => 'Monday', 'period' => '1st', 'teacher_id' => $teacherA->id],
        ],
    ])->assertOk()
        ->assertJsonPath('timetable.0.teacher_id', $teacherA->id);

    expect(Timetable::where('class_id', $classA->id)->count())->toBe(1)
        ->and(Timetable::where('class_id', $classB->id)->count())->toBe(1);
});

test('batch save rejects a teacher already scheduled in another class at the same time', function () {
    $classA = timetableAuthClass('Grade 10');
    $classB = timetableAuthClass('Grade 11');
    [, $teacher] = timetableAuthTeacher('tt-teacher-a@classease.test');
    $other = timetableAuthSlot($classB->id, 'Monday', '1st', null, $teacher->id);
    $existing = timetableAuthSlot($classA->id, 'Monday', '1st');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $classA->id,
        'slots' => [
            ['day' => 'Monday', 'period' => '1st', 'teacher_id' => $teacher->id],
        ],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('slots');

    expect(Timetable::where('class_id', $classA->id)->count())->toBe(1)
        ->and(Timetable::find($existing->id)->teacher_id)->toBeNull()
        ->and(Timetable::find($other->id)->teacher_id)->toBe($teacher->id);
});

test('batch teacher availability applies only to effective slots after the day filter', function () {
    $classA = timetableAuthClass('Grade 10');
    $classB = timetableAuthClass('Grade 11');
    [, $teacher] = timetableAuthTeacher('tt-teacher-a@classease.test');
    timetableAuthSlot($classB->id, 'Tuesday', '1st', null, $teacher->id);

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $classA->id,
        'day' => 'Monday',
        'slots' => [
            ['day' => 'Monday', 'period' => '1st', 'teacher_id' => $teacher->id],
            ['day' => 'Tuesday', 'period' => '1st', 'teacher_id' => $teacher->id],
        ],
    ])->assertOk();

    expect(Timetable::where('class_id', $classA->id)->count())->toBe(1)
        ->and(Timetable::where('class_id', $classA->id)->where('day', 'Monday')->exists())->toBeTrue()
        ->and(Timetable::where('class_id', $classA->id)->where('day', 'Tuesday')->exists())->toBeFalse();
});

test('batch save does not treat entries in the replaced class as teacher conflicts', function () {
    $class = timetableAuthClass('Grade 10');
    [, $teacher] = timetableAuthTeacher('tt-teacher-a@classease.test');
    timetableAuthSlot($class->id, 'Monday', '1st', null, $teacher->id);

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'slots' => [
            ['day' => 'Monday', 'period' => '1st', 'teacher_id' => $teacher->id],
        ],
    ])->assertOk()
        ->assertJsonPath('timetable.0.teacher_id', $teacher->id);

    expect(Timetable::where('class_id', $class->id)->count())->toBe(1);
});

test('batch save rejects the same teacher booked twice in one batch', function () {
    $class = timetableAuthClass('Grade 10');
    [, $teacher] = timetableAuthTeacher('tt-teacher-a@classease.test');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'slots' => [
            ['day' => 'Monday', 'period' => '1st', 'teacher_id' => $teacher->id],
            ['day' => 'Monday', 'period' => '1st', 'teacher_id' => $teacher->id],
        ],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('slots');

    expect(Timetable::where('class_id', $class->id)->count())->toBe(0);
});

// ── Teacher reads ────────────────────────────────────────────
test('teacher can read their own teacher timetable', function () {
    $class = timetableAuthClass('Grade 10');
    [$teacherUser, $teacher] = timetableAuthTeacher('tt-teacher-a@classease.test', null, $class);
    timetableAuthSlot($class->id, 'Monday', '1st', null, $teacher->id);

    Sanctum::actingAs($teacherUser);

    $this->getJson("/api/timetable/teacher/{$teacher->id}")
        ->assertOk()
        ->assertJsonCount(1, 'timetable')
        ->assertJsonPath('timetable.0.teacher_id', $teacher->id);
});

test('teacher cannot read another teacher timetable', function () {
    $class = timetableAuthClass('Grade 10');
    [$teacherUser] = timetableAuthTeacher('tt-teacher-a@classease.test', null, $class);
    [, $otherTeacher] = timetableAuthTeacher('tt-teacher-b@classease.test', null, $class);
    timetableAuthSlot($class->id, 'Monday', '1st', null, $otherTeacher->id);

    Sanctum::actingAs($teacherUser);

    $this->getJson("/api/timetable/teacher/{$otherTeacher->id}")->assertForbidden();
});

test('teacher can read a class timetable assigned through class_teacher', function () {
    $class = timetableAuthClass('Grade 10');
    [$teacherUser] = timetableAuthTeacher('tt-teacher-a@classease.test', $class);
    timetableAuthSlot($class->id, 'Monday', '1st');

    Sanctum::actingAs($teacherUser);

    $this->getJson("/api/timetable/class/{$class->id}")
        ->assertOk()
        ->assertJsonCount(1, 'timetable');
});

test('teacher can read a class timetable assigned through a subject', function () {
    $class = timetableAuthClass('Grade 10');
    [$teacherUser] = timetableAuthTeacher('tt-teacher-a@classease.test', null, $class);
    timetableAuthSlot($class->id, 'Monday', '1st');

    Sanctum::actingAs($teacherUser);

    $this->getJson("/api/timetable/class/{$class->id}")
        ->assertOk()
        ->assertJsonCount(1, 'timetable');
});

test('teacher cannot read an unauthorized class timetable', function () {
    $assigned = timetableAuthClass('Grade 10');
    $unauthorized = timetableAuthClass('Grade 11');
    [$teacherUser] = timetableAuthTeacher('tt-teacher-a@classease.test', null, $assigned);
    timetableAuthSlot($unauthorized->id, 'Monday', '1st');

    Sanctum::actingAs($teacherUser);

    $this->getJson("/api/timetable/class/{$unauthorized->id}")->assertForbidden();
});

// ── Teacher writes ───────────────────────────────────────────

test('teacher cannot save a timetable and existing entries survive', function () {
    $class = timetableAuthClass('Grade 10');
    [$teacherUser, $teacher] = timetableAuthTeacher('tt-teacher-a@classease.test', null, $class);
    $kept = timetableAuthSlot($class->id, 'Monday', '1st');
    timetableAuthSlot($class->id, 'Monday', '2nd');

    Sanctum::actingAs($teacherUser);

    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'slots' => [
            ['day' => 'Tuesday', 'period' => '1st'],
        ],
    ])->assertForbidden()
        ->assertJsonPath('message', 'Teachers have read-only timetable access.');

    $remaining = Timetable::where('class_id', $class->id)->orderBy('period')->get();

    expect($remaining)->toHaveCount(2)
        ->and($remaining->contains(fn (Timetable $entry): bool => $entry->is($kept)))->toBeTrue()
        ->and(Timetable::where('class_id', $class->id)->where('day', 'Tuesday')->exists())->toBeFalse();
});

test('teacher cannot update a timetable entry', function () {
    $class = timetableAuthClass('Grade 10');
    [$teacherUser] = timetableAuthTeacher('tt-teacher-a@classease.test', null, $class);
    $entry = timetableAuthSlot($class->id, 'Monday', '1st');

    Sanctum::actingAs($teacherUser);

    $this->putJson("/api/timetable/{$entry->id}", [
        'day' => 'Tuesday',
    ])->assertForbidden()
        ->assertJsonPath('message', 'Teachers have read-only timetable access.');

    expect(Timetable::find($entry->id)->day)->toBe('Monday');
});

test('teacher cannot delete a timetable entry', function () {
    $class = timetableAuthClass('Grade 10');
    [$teacherUser] = timetableAuthTeacher('tt-teacher-a@classease.test', null, $class);
    $entry = timetableAuthSlot($class->id, 'Monday', '1st');

    Sanctum::actingAs($teacherUser);

    $this->deleteJson("/api/timetable/{$entry->id}")->assertForbidden()
        ->assertJsonPath('message', 'Teachers have read-only timetable access.');

    expect(Timetable::find($entry->id))->not->toBeNull();
});

// ── Student reads ────────────────────────────────────────────

test('student can read their own class timetable', function () {
    $class = timetableAuthClass('Grade 10');
    [$studentUser] = timetableAuthStudent($class->id, 'tt-student-a@classease.test');
    timetableAuthSlot($class->id, 'Monday', '1st');

    Sanctum::actingAs($studentUser);

    $this->getJson("/api/timetable/class/{$class->id}")
        ->assertOk()
        ->assertJsonCount(1, 'timetable');
});

test('student cannot read another class timetable', function () {
    $classA = timetableAuthClass('Grade 10');
    $classB = timetableAuthClass('Grade 11');
    [$studentUser] = timetableAuthStudent($classA->id, 'tt-student-a@classease.test');
    timetableAuthSlot($classB->id, 'Monday', '1st');

    Sanctum::actingAs($studentUser);

    $this->getJson("/api/timetable/class/{$classB->id}")->assertForbidden();
});

test('student cannot read any teacher timetable', function () {
    $class = timetableAuthClass('Grade 10');
    [$studentUser] = timetableAuthStudent($class->id, 'tt-student-a@classease.test');
    [, $teacher] = timetableAuthTeacher('tt-teacher-a@classease.test', null, $class);
    timetableAuthSlot($class->id, 'Monday', '1st', null, $teacher->id);

    Sanctum::actingAs($studentUser);

    $this->getJson("/api/timetable/teacher/{$teacher->id}")->assertForbidden();
});

// ── Student writes ───────────────────────────────────────────

test('student cannot create, update, or delete timetable entries', function () {
    $class = timetableAuthClass('Grade 10');
    [$studentUser] = timetableAuthStudent($class->id, 'tt-student-a@classease.test');
    $entry = timetableAuthSlot($class->id, 'Monday', '1st');

    Sanctum::actingAs($studentUser);

    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'slots' => [
            ['day' => 'Tuesday', 'period' => '1st'],
        ],
    ])->assertForbidden();

    $this->putJson("/api/timetable/{$entry->id}", [
        'day' => 'Tuesday',
    ])->assertForbidden();

    $this->deleteJson("/api/timetable/{$entry->id}")->assertForbidden();

    expect(Timetable::find($entry->id))->not->toBeNull()
        ->and(Timetable::where('class_id', $class->id)->where('day', 'Tuesday')->exists())->toBeFalse();
});

// ── Platform Admin ───────────────────────────────────────────

test('platform admin cannot read institute timetable endpoints', function () {
    $class = timetableAuthClass('Grade 10');
    [, $teacher] = timetableAuthTeacher('tt-teacher-a@classease.test', null, $class);
    timetableAuthSlot($class->id, 'Monday', '1st');
    $platform = timetableAuthPlatformAdmin();

    Sanctum::actingAs($platform);

    $this->getJson("/api/timetable/class/{$class->id}")->assertForbidden();
    $this->getJson("/api/timetable/teacher/{$teacher->id}")->assertForbidden();
});

test('platform admin cannot write institute timetable endpoints', function () {
    $class = timetableAuthClass('Grade 10');
    $entry = timetableAuthSlot($class->id, 'Monday', '1st');
    $platform = timetableAuthPlatformAdmin();

    Sanctum::actingAs($platform);

    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'slots' => [
            ['day' => 'Tuesday', 'period' => '1st'],
        ],
    ])->assertForbidden();

    $this->putJson("/api/timetable/{$entry->id}", ['day' => 'Tuesday'])->assertForbidden();
    $this->deleteJson("/api/timetable/{$entry->id}")->assertForbidden();

    expect(Timetable::find($entry->id))->not->toBeNull()
        ->and(Timetable::where('class_id', $class->id)->where('day', 'Tuesday')->exists())->toBeFalse();
});

// ── Tenant isolation ─────────────────────────────────────────

test('foreign tenant class timetables are inaccessible to every role', function () {
    $foreignClass = timetableAuthForeignClass();

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);
    $this->getJson("/api/timetable/class/{$foreignClass->id}")->assertNotFound();

    [$teacherUser] = timetableAuthTeacher('tt-teacher-a@classease.test');
    Sanctum::actingAs($teacherUser);
    $this->getJson("/api/timetable/class/{$foreignClass->id}")->assertForbidden();

    $foreignClassStudentUser = User::factory()->create(['role' => 'student']);
    Sanctum::actingAs($foreignClassStudentUser);
    $this->getJson("/api/timetable/class/{$foreignClass->id}")->assertForbidden();
});

test('foreign tenant teacher timetables are inaccessible', function () {
    $foreignTeacher = timetableAuthForeignTeacher();

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);
    $this->getJson("/api/timetable/teacher/{$foreignTeacher->id}")->assertNotFound();

    [$teacherUser] = timetableAuthTeacher('tt-teacher-a@classease.test');
    Sanctum::actingAs($teacherUser);
    $this->getJson("/api/timetable/teacher/{$foreignTeacher->id}")->assertForbidden();
});

test('foreign tenant timetable references are rejected on writes', function () {
    $foreignSlot = timetableAuthForeignSlot();

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $foreignSlot->class_id,
        'slots' => [
            ['day' => 'Tuesday', 'period' => '1st'],
        ],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['class_id']);

    $this->putJson("/api/timetable/{$foreignSlot->id}", ['day' => 'Tuesday'])->assertNotFound();
    $this->deleteJson("/api/timetable/{$foreignSlot->id}")->assertNotFound();

    expect($foreignSlot->fresh()->day)->toBe('Monday')
        ->and(Timetable::where('class_id', $foreignSlot->class_id)->count())->toBe(1);
});

// ── Suspension inheritance ───────────────────────────────────

test('timetable access is denied when the teacher institution is deactivated', function () {
    $tenant = Tenant::query()->create(['name' => 'Doomed School', 'slug' => 'doomed-school-tt']);
    $previous = TenantContext::id();
    TenantContext::set((int) $tenant->id);

    $user = User::factory()->create(['role' => 'teacher']);
    $teacher = Teacher::create([
        'user_id' => $user->id,
        'email' => $user->email,
        'first_name' => 'Doomed',
        'middle_name' => '',
        'surname' => 'Teacher',
        'contact' => '9000000008',
        'designation' => 'Doomed',
        'monthly_salary' => 10000,
    ]);
    $class = timetableAuthClass('Doomed Grade 10');

    TenantContext::set($previous);

    $tenant->delete();

    Sanctum::actingAs($user);

    $this->getJson("/api/timetable/class/{$class->id}")
        ->assertForbidden()
        ->assertJsonPath('message', 'Your institution has been deactivated.');
});
