<?php

use App\Models\Announcement;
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

function academicClass(string $name, ?int $classTeacher = null): classes
{
    return classes::create([
        'class_name' => $name,
        'section' => 'A',
        'room_no' => '101',
        'class_teacher' => $classTeacher,
    ]);
}

function academicTeacherUser(string $email): array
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

    return [$user, $teacher];
}

function academicLinkedAdmin(string $email): array
{
    $admin = User::factory()->create(['role' => 'admin']);
    $teacher = Teacher::create([
        'user_id' => $admin->id,
        'first_name' => 'Amina',
        'middle_name' => '',
        'surname' => 'Khan',
        'email' => $email,
        'contact' => '9876543210',
        'designation' => 'Principal',
        'monthly_salary' => 50000,
    ]);

    return [$admin, $teacher];
}

function academicStudent(int $classId, string $email): array
{
    $user = User::factory()->create(['role' => 'student']);
    $student = Student::create([
        'user_id' => $user->id,
        'classId' => $classId,
        'firstName' => 'Arjun',
        'middle_name' => '',
        'surname' => 'Mehta',
        'email' => $email,
        'password' => Hash::make('secret123'),
        'contact' => '9000000001',
        'parentContact' => '9000000002',
        'address' => 'Test address',
    ]);

    return [$user, $student];
}

function academicSubject(int $classId, int $teacherId, string $name = 'Mathematics'): Subject
{
    return Subject::create([
        'classId' => $classId,
        'subjectName' => $name,
        'teacherId' => $teacherId,
    ]);
}

function academicHeader(): array
{
    return ['X-ClassEase-Acting-As' => 'teacher'];
}

function academicActAsAdminInTeacherMode(User $admin): void
{
    Sanctum::actingAs($admin);
    test()->withHeaders(academicHeader());
}

// ── Timetable ────────────────────────────────────────────────

test('admin in teacher mode cannot write timetable entries', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-1@classease.test');
    $class = academicClass('Grade 10', $teacher->id);
    academicSubject($class->id, $teacher->id);
    $entry = Timetable::create([
        'class_id' => $class->id,
        'day' => 'Monday',
        'period' => '1',
    ]);

    academicActAsAdminInTeacherMode($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'slots' => [['day' => 'Monday', 'period' => '2']],
    ])->assertForbidden()
        ->assertJsonPath('message', 'Teachers have read-only timetable access.');

    $this->putJson('/api/timetable/'.$entry->id, ['period' => '3'])
        ->assertForbidden()
        ->assertJsonPath('message', 'Teachers have read-only timetable access.');

    $this->deleteJson('/api/timetable/'.$entry->id)
        ->assertForbidden()
        ->assertJsonPath('message', 'Teachers have read-only timetable access.');
});

test('admin in teacher mode reads only assigned class timetables', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-2@classease.test');
    $assigned = academicClass('Grade 10', $teacher->id);
    $unassigned = academicClass('Grade 11');

    academicActAsAdminInTeacherMode($admin);

    $this->getJson('/api/timetable/class/'.$assigned->id)->assertOk();
    $this->getJson('/api/timetable/class/'.$unassigned->id)->assertForbidden();
});

test('admin in teacher mode cannot read another teachers timetable', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-3@classease.test');
    [, $otherTeacher] = academicTeacherUser('academic-other-teacher@classease.test');

    academicActAsAdminInTeacherMode($admin);

    $this->getJson('/api/timetable/teacher/'.$teacher->id)->assertOk();
    $this->getJson('/api/timetable/teacher/'.$otherTeacher->id)->assertForbidden();
});

test('timetable writes stay blocked for an unassigned admin in teacher mode', function () {
    [$admin] = academicLinkedAdmin('academic-admin-4@classease.test');
    $class = academicClass('Grade 10');

    academicActAsAdminInTeacherMode($admin);

    $this->postJson('/api/timetable', [
        'class_id' => $class->id,
        'slots' => [['day' => 'Monday', 'period' => '1']],
    ])->assertForbidden();
});

// ── Announcements ───────────────────────────────────────────

test('admin in teacher mode cannot create general announcements', function () {
    [$admin] = academicLinkedAdmin('academic-admin-5@classease.test');

    academicActAsAdminInTeacherMode($admin);

    $this->postJson('/api/announcements', ['title' => 'General'])
        ->assertForbidden()
        ->assertJsonPath('message', 'Teachers cannot create general announcements.');
});

test('admin in teacher mode cannot post to an unassigned class', function () {
    [$admin] = academicLinkedAdmin('academic-admin-6@classease.test');
    $class = academicClass('Grade 10');

    academicActAsAdminInTeacherMode($admin);

    $this->postJson('/api/announcements', ['class_id' => $class->id, 'title' => 'Notice'])
        ->assertForbidden()
        ->assertJsonPath('message', 'You are not assigned to this class.');
});

test('admin in teacher mode can post to an assigned class', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-7@classease.test');
    $class = academicClass('Grade 10', $teacher->id);

    academicActAsAdminInTeacherMode($admin);

    $this->postJson('/api/announcements', ['class_id' => $class->id, 'title' => 'Notice'])
        ->assertCreated()
        ->assertJsonPath('announcement.class_id', $class->id);
});

test('admin in teacher mode cannot update or delete another teachers announcement', function () {
    [$admin] = academicLinkedAdmin('academic-admin-8@classease.test');
    [$otherUser] = academicTeacherUser('academic-other-teacher-2@classease.test');
    $class = academicClass('Grade 10');
    $announcement = Announcement::create([
        'class_id' => $class->id,
        'title' => 'Other teacher notice',
        'posted_by' => $otherUser->id,
    ]);

    academicActAsAdminInTeacherMode($admin);

    $this->putJson('/api/announcements/'.$announcement->id, ['title' => 'Changed'])
        ->assertForbidden();
    $this->deleteJson('/api/announcements/'.$announcement->id)->assertForbidden();
});

test('admin in teacher mode can update their own announcement', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-9@classease.test');
    $class = academicClass('Grade 10', $teacher->id);
    $announcement = Announcement::create([
        'class_id' => $class->id,
        'title' => 'Own notice',
        'posted_by' => $admin->id,
    ]);

    academicActAsAdminInTeacherMode($admin);

    $this->putJson('/api/announcements/'.$announcement->id, ['title' => 'Updated'])
        ->assertOk()
        ->assertJsonPath('announcement.title', 'Updated');
});

test('admin in teacher mode reads only assigned class students announcement feeds', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-10@classease.test');
    $assigned = academicClass('Grade 10', $teacher->id);
    $unassigned = academicClass('Grade 11');
    [, $assignedStudent] = academicStudent($assigned->id, 'academic-s1@classease.test');
    [, $unassignedStudent] = academicStudent($unassigned->id, 'academic-s2@classease.test');

    academicActAsAdminInTeacherMode($admin);

    $this->getJson('/api/announcements/student/'.$assignedStudent->id)->assertOk();
    $this->getJson('/api/announcements/student/'.$unassignedStudent->id)->assertForbidden();
});

// ── Students ────────────────────────────────────────────────

test('admin in teacher mode lists only assigned class rosters', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-11@classease.test');
    $assigned = academicClass('Grade 10', $teacher->id);
    $unassigned = academicClass('Grade 11');
    academicStudent($assigned->id, 'academic-s3@classease.test');
    academicStudent($unassigned->id, 'academic-s4@classease.test');

    academicActAsAdminInTeacherMode($admin);

    $this->getJson('/api/student/class/'.$assigned->id)->assertOk();
    $this->getJson('/api/student/class/'.$unassigned->id)->assertForbidden();
});

test('admin in teacher mode can only read students in assigned classes', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-12@classease.test');
    $assigned = academicClass('Grade 10', $teacher->id);
    $unassigned = academicClass('Grade 11');
    [, $assignedStudent] = academicStudent($assigned->id, 'academic-s5@classease.test');
    [, $unassignedStudent] = academicStudent($unassigned->id, 'academic-s6@classease.test');

    academicActAsAdminInTeacherMode($admin);

    $this->getJson('/api/student/'.$assignedStudent->id)->assertOk();
    $this->getJson('/api/student/'.$unassignedStudent->id)->assertForbidden();
    $this->getJson('/api/student/'.$assignedStudent->id.'/subjects')->assertOk();
    $this->getJson('/api/student/'.$unassignedStudent->id.'/subjects')->assertForbidden();
});

test('ordinary teacher gets the same student restrictions', function () {
    [$user, $teacher] = academicTeacherUser('academic-teacher-student@classease.test');
    $assigned = academicClass('Grade 10', $teacher->id);
    $unassigned = academicClass('Grade 11');
    [, $assignedStudent] = academicStudent($assigned->id, 'academic-s7@classease.test');
    [, $unassignedStudent] = academicStudent($unassigned->id, 'academic-s8@classease.test');

    Sanctum::actingAs($user);

    $this->getJson('/api/student/class/'.$assigned->id)->assertOk();
    $this->getJson('/api/student/class/'.$unassigned->id)->assertForbidden();
    $this->getJson('/api/student/'.$assignedStudent->id)->assertOk();
    $this->getJson('/api/student/'.$unassignedStudent->id)->assertForbidden();
});

test('teacher mode student detail cannot cross tenants', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-13@classease.test');
    $assigned = academicClass('Grade 10', $teacher->id);
    academicStudent($assigned->id, 'academic-s9@classease.test');

    $previous = TenantContext::id();
    $foreignTenant = Tenant::query()->create(['name' => 'Academic Foreign', 'slug' => 'academic-foreign']);
    TenantContext::set((int) $foreignTenant->id);
    $foreignClass = academicClass('Foreign Class');
    [, $foreignStudent] = academicStudent($foreignClass->id, 'academic-foreign@classease.test');
    TenantContext::set($previous);

    academicActAsAdminInTeacherMode($admin);

    $this->getJson('/api/student/'.$foreignStudent->id)->assertNotFound();
});

// ── Classes, subjects, teachers ─────────────────────────────

test('admin in teacher mode lists only assigned classes', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-14@classease.test');
    $classTeacherOf = academicClass('Grade 10', $teacher->id);
    $subjectClass = academicClass('Grade 11');
    academicSubject($subjectClass->id, $teacher->id);
    $unassigned = academicClass('Grade 12');

    academicActAsAdminInTeacherMode($admin);

    $ids = collect($this->getJson('/api/classes')->assertOk()->json('classes'))->pluck('id');

    expect($ids)->toContain($classTeacherOf->id, $subjectClass->id)
        ->not->toContain($unassigned->id);
});

test('admin in teacher mode cannot read an unassigned class by id', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-15@classease.test');
    $assigned = academicClass('Grade 10', $teacher->id);
    $unassigned = academicClass('Grade 11');

    academicActAsAdminInTeacherMode($admin);

    $this->getJson('/api/classes/'.$assigned->id)->assertOk();
    $this->getJson('/api/classes/'.$unassigned->id)->assertForbidden();
});

test('admin in teacher mode subject lists contain only own subjects', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-16@classease.test');
    [, $otherTeacher] = academicTeacherUser('academic-other-teacher-3@classease.test');
    $class = academicClass('Grade 10', $teacher->id);
    $own = academicSubject($class->id, $teacher->id, 'Own Subject');
    academicSubject($class->id, $otherTeacher->id, 'Other Subject');

    academicActAsAdminInTeacherMode($admin);

    $ids = collect($this->getJson('/api/subjects/class/'.$class->id)->assertOk()->json('subjects'))->pluck('id');
    expect($ids)->toContain($own->id)->toHaveCount(1);

    $allIds = collect($this->getJson('/api/subjects')->assertOk()->json('subjects'))->pluck('id');
    expect($allIds)->toContain($own->id)->toHaveCount(1);
});

test('admin in teacher mode cannot read an unassigned class subject list', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-17@classease.test');
    [, $otherTeacher] = academicTeacherUser('academic-other-teacher-7@classease.test');
    $unassigned = academicClass('Grade 11');
    academicSubject($unassigned->id, $otherTeacher->id);

    academicActAsAdminInTeacherMode($admin);

    $this->getJson('/api/subjects/class/'.$unassigned->id)->assertForbidden();
});

test('admin in teacher mode can only read own subject detail', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-18@classease.test');
    [, $otherTeacher] = academicTeacherUser('academic-other-teacher-4@classease.test');
    $class = academicClass('Grade 10', $teacher->id);
    $own = academicSubject($class->id, $teacher->id);
    $other = academicSubject($class->id, $otherTeacher->id);

    academicActAsAdminInTeacherMode($admin);

    $this->getJson('/api/subjects/'.$own->id)->assertOk();
    $this->getJson('/api/subjects/'.$other->id)->assertForbidden();
});

test('admin in teacher mode can only read their own teacher profile and subjects', function () {
    [$admin, $teacher] = academicLinkedAdmin('academic-admin-19@classease.test');
    [, $otherTeacher] = academicTeacherUser('academic-other-teacher-5@classease.test');

    academicActAsAdminInTeacherMode($admin);

    $this->getJson('/api/teachers/'.$teacher->id)->assertOk();
    $this->getJson('/api/teachers/'.$otherTeacher->id)->assertForbidden();
    $this->getJson('/api/teacher/'.$teacher->id.'/subjects')->assertOk();
    $this->getJson('/api/teacher/'.$otherTeacher->id.'/subjects')->assertForbidden();
});

test('ordinary teacher gets the same class subject and teacher detail restrictions', function () {
    [$user, $teacher] = academicTeacherUser('academic-teacher-access@classease.test');
    [, $otherTeacher] = academicTeacherUser('academic-other-teacher-6@classease.test');
    $assigned = academicClass('Grade 10', $teacher->id);
    $unassigned = academicClass('Grade 11');
    $own = academicSubject($assigned->id, $teacher->id);
    $other = academicSubject($unassigned->id, $otherTeacher->id);

    Sanctum::actingAs($user);

    $this->getJson('/api/classes/'.$unassigned->id)->assertForbidden();
    $this->getJson('/api/subjects/class/'.$unassigned->id)->assertForbidden();
    $this->getJson('/api/subjects/'.$other->id)->assertForbidden();
    $this->getJson('/api/subjects/'.$own->id)->assertOk();
    $this->getJson('/api/teachers/'.$otherTeacher->id)->assertForbidden();
    $this->getJson('/api/teacher/'.$otherTeacher->id.'/subjects')->assertForbidden();
});

test('admin without teacher mode keeps unrestricted academic access', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $class = academicClass('Grade 10');
    [, $student] = academicStudent($class->id, 'academic-s10@classease.test');
    [, $teacher] = academicTeacherUser('academic-any-teacher@classease.test');

    Sanctum::actingAs($admin);

    $this->getJson('/api/classes')->assertOk();
    $this->getJson('/api/classes/'.$class->id)->assertOk();
    $this->getJson('/api/student/'.$student->id)->assertOk();
    $this->getJson('/api/teachers/'.$teacher->id)->assertOk();
});
