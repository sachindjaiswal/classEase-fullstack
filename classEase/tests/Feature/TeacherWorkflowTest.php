<?php

use App\Models\Announcement;
use App\Models\classes;
use App\Models\Score;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Tenant;
use App\Models\Timetable;
use App\Models\User;
use App\Tenant\TenantContext;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

function classroomTeacher(): array
{
    $user = User::factory()->create(['role' => 'teacher']);
    $teacher = Teacher::create([
        'user_id' => $user->id,
        'first_name' => 'Meera',
        'middle_name' => '',
        'surname' => 'Iyer',
        'email' => 'workflow-teacher@classease.com',
        'contact' => '9123456789',
        'designation' => 'Mathematics',
        'monthly_salary' => 25000,
    ]);

    $class = classes::create([
        'class_name' => 'Grade 10',
        'section' => 'A',
        'room_no' => '101',
    ]);

    $subject = Subject::create([
        'classId' => $class->id,
        'subjectName' => 'Mathematics',
        'teacherId' => $teacher->id,
    ]);

    $studentUser = User::factory()->create(['role' => 'student']);
    $student = Student::create([
        'user_id' => $studentUser->id,
        'classId' => $class->id,
        'firstName' => 'Arjun',
        'middleName' => '',
        'surname' => 'Mehta',
        'email' => 'workflow-student@classease.com',
        'password' => Hash::make('secret123'),
        'contact' => '9000000001',
        'parentContact' => '9000000002',
        'address' => 'Test address',
    ]);

    return [$user, $teacher, $class, $subject, $student];
}

test('a teacher can resolve their own profile via /teacher/me', function () {
    [$user, $teacher] = classroomTeacher();

    Sanctum::actingAs($user);

    $this->getJson('/api/teacher/me')
        ->assertOk()
        ->assertJsonPath('id', $teacher->id)
        ->assertJsonPath('email', $teacher->email);
});

test('/teacher/me exposes the assigned-class union from both relationships', function () {
    // Subject-only class: assigned through subjects.teacherId, with no
    // classes.class_teacher assignment to this teacher.
    [$user, $teacher, $subjectOnlyClass] = classroomTeacher();

    // Class-teacher-only class: assigned through classes.class_teacher,
    // with no subject taught by this teacher.
    $classTeacherOnlyClass = classes::create([
        'class_name' => 'Grade 11',
        'section' => 'B',
        'room_no' => '102',
    ]);
    $classTeacherOnlyClass->update(['class_teacher' => $teacher->id]);

    // Class assigned through both relationships: must appear once.
    $bothClass = classes::create([
        'class_teacher' => $teacher->id,
        'class_name' => 'Grade 12',
        'section' => 'C',
        'room_no' => '103',
    ]);
    Subject::create([
        'classId' => $bothClass->id,
        'subjectName' => 'Physics',
        'teacherId' => $teacher->id,
    ]);

    // Foreign-tenant class genuinely associated with this teacher through
    // both assignment paths: tenant scoping must exclude it.
    $foreignTenant = Tenant::query()->firstOrCreate(
        ['slug' => 'workflow-other-school'],
        ['name' => 'Workflow Other School'],
    );
    $previous = TenantContext::id();
    TenantContext::set((int) $foreignTenant->id);
    $foreignClass = classes::create([
        'class_teacher' => $teacher->id,
        'class_name' => 'Foreign Class',
        'section' => 'Z',
        'room_no' => '999',
    ]);
    Subject::create([
        'classId' => $foreignClass->id,
        'subjectName' => 'Foreign Physics',
        'teacherId' => $teacher->id,
    ]);
    TenantContext::set($previous);

    Sanctum::actingAs($user);

    $returned = collect($this->getJson('/api/teacher/me')->assertOk()->json('classes'));
    $ids = $returned->pluck('id');

    expect($ids)->toContain($subjectOnlyClass->id)
        ->toContain($classTeacherOnlyClass->id)
        ->toContain($bothClass->id)
        ->not->toContain($foreignClass->id)
        ->toHaveCount(3)
        ->and($ids->unique()->count())->toBe(3)
        ->and($returned->pluck('class_name'))->toContain('Grade 10', 'Grade 11', 'Grade 12')
        ->and($returned->every(
            fn ($class): bool => isset($class['id'], $class['class_name'], $class['section'], $class['room_no']),
        ))->toBeTrue();
});

test('a teacher can post an announcement to a class they teach', function () {
    [$user, , $class] = classroomTeacher();

    Sanctum::actingAs($user);

    $this->postJson('/api/announcements', [
        'class_id' => $class->id,
        'title' => 'Unit test on Friday',
        'description' => 'Covers chapters 1-3.',
    ])->assertCreated()
        ->assertJsonPath('announcement.class_id', $class->id)
        ->assertJsonPath('announcement.title', 'Unit test on Friday');

    expect(Announcement::where('title', 'Unit test on Friday')->exists())->toBeTrue();
});

test('a teacher can record a score for a subject they teach', function () {
    [$user, , $class, $subject, $student] = classroomTeacher();

    Sanctum::actingAs($user);

    $this->postJson('/api/scores', [
        'student_id' => $student->id,
        'subject_id' => $subject->id,
        'class_id' => $class->id,
        'exam_type' => 'Unit Test',
        'semester' => 'current',
        'marks_obtained' => 42,
        'total_marks' => 50,
    ])->assertCreated()
        ->assertJsonPath('score.marks_obtained', 42);

    expect(Score::where('student_id', $student->id)->exists())->toBeTrue();
});

test('a teacher cannot save a timetable', function () {
    [$user, $teacher, $class, $subject] = classroomTeacher();

    Timetable::create([
        'class_id' => $class->id,
        'day' => 'Monday',
        'period' => '1st',
        'subject_id' => $subject->id,
        'teacher_id' => $teacher->id,
    ]);

    Sanctum::actingAs($user);

    // Batch save omitting the existing entry: denial must happen before
    // the omitted-entry delete, so the existing slot must survive.
    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'slots' => [
            [
                'day' => 'Tuesday',
                'period' => '1st',
                'subject_id' => $subject->id,
            ],
        ],
    ])->assertForbidden()
        ->assertJsonPath('message', 'Teachers have read-only timetable access.');

    $remaining = Timetable::where('class_id', $class->id)->get();

    expect($remaining)->toHaveCount(1)
        ->and($remaining->first()->day)->toBe('Monday')
        ->and($remaining->first()->period)->toBe('1st')
        ->and(Timetable::where('class_id', $class->id)->where('day', 'Tuesday')->exists())->toBeFalse();
});

test('a tenant admin can save a timetable and read it back', function () {
    [, $teacher, $class, $subject] = classroomTeacher();

    $admin = User::factory()->create(['role' => 'admin']);

    Sanctum::actingAs($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'slots' => [
            [
                'day' => 'Monday',
                'period' => '1st',
                'subject_id' => $subject->id,
            ],
        ],
    ])->assertOk()
        ->assertJsonCount(1, 'timetable')
        ->assertJsonPath('timetable.0.subject_id', $subject->id)
        ->assertJsonPath('timetable.0.teacher_id', $teacher->id);

    $this->getJson("/api/timetable/class/{$class->id}")
        ->assertOk()
        ->assertJsonCount(1, 'timetable')
        ->assertJsonPath('timetable.0.subject_id', $subject->id)
        ->assertJsonPath('timetable.0.teacher_id', $teacher->id);
});
