<?php

use App\Models\classes;
use App\Models\Concern;
use App\Models\Score;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Tenant;
use App\Models\User;
use App\Tenant\TenantContext;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

function c2b4Class(string $name, ?int $classTeacher = null): classes
{
    return classes::create([
        'class_name' => $name,
        'section' => 'A',
        'room_no' => '101',
        'class_teacher' => $classTeacher,
    ]);
}

function c2b4TeacherUser(string $email): array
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

function c2b4LinkedAdmin(string $email): array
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

function c2b4Student(int $classId, string $email): array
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

function c2b4Subject(int $classId, ?int $teacherId, string $name): Subject
{
    return Subject::create([
        'classId' => $classId,
        'subjectName' => $name,
        'teacherId' => $teacherId,
    ]);
}

function c2b4Score(int $studentId, int $subjectId, int $classId, int $marks): Score
{
    return Score::create([
        'student_id' => $studentId,
        'subject_id' => $subjectId,
        'class_id' => $classId,
        'exam_type' => 'Final Exam',
        'semester' => 'current',
        'marks_obtained' => $marks,
        'total_marks' => 100,
    ]);
}

function c2b4Header(): array
{
    return ['X-ClassEase-Acting-As' => 'teacher'];
}

function c2b4ActAsAdminInTeacherMode(User $admin): void
{
    Sanctum::actingAs($admin);
    test()->withHeaders(c2b4Header());
}

// ── Dashboard ────────────────────────────────────────────────

test('admin without teacher mode keeps tenant-wide dashboard stats', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    [, $teacher] = c2b4TeacherUser('c2b4-stats-teacher@classease.test');
    $class = c2b4Class('Grade 10');
    c2b4Subject($class->id, $teacher->id, 'Mathematics');
    c2b4Student($class->id, 'c2b4-stats-student@classease.test');

    Sanctum::actingAs($admin);

    $this->getJson('/api/dashboard/stats')
        ->assertOk()
        ->assertJsonPath('teachers', 1)
        ->assertJsonPath('students', 1)
        ->assertJsonPath('classes', 1)
        ->assertJsonPath('subjects', 1);
});

test('admin in teacher mode cannot read tenant-wide dashboard stats', function () {
    [$admin] = c2b4LinkedAdmin('c2b4-stats-admin@classease.test');

    c2b4ActAsAdminInTeacherMode($admin);

    $this->getJson('/api/dashboard/stats')->assertForbidden();
});

test('ordinary teacher cannot read tenant-wide dashboard stats', function () {
    [$user] = c2b4TeacherUser('c2b4-stats-ordinary@classease.test');

    Sanctum::actingAs($user);

    $this->getJson('/api/dashboard/stats')->assertForbidden();
});

test('student cannot read tenant-wide dashboard stats', function () {
    $class = c2b4Class('Grade 10');
    [$user] = c2b4Student($class->id, 'c2b4-stats-student-user@classease.test');

    Sanctum::actingAs($user);

    $this->getJson('/api/dashboard/stats')->assertForbidden();
});

test('admin in teacher mode dashboard feed only shows homework for taught subjects', function () {
    [$admin, $teacher] = c2b4LinkedAdmin('c2b4-feed-admin@classease.test');
    [, $otherTeacher] = c2b4TeacherUser('c2b4-feed-other@classease.test');
    $class = c2b4Class('Grade 10');
    $ownSubject = c2b4Subject($class->id, $teacher->id, 'Mathematics');
    $otherSubject = c2b4Subject($class->id, $otherTeacher->id, 'Physics');

    $ownHomework = App\Models\Homework::create([
        'class_id' => $class->id,
        'subject_id' => $ownSubject->id,
        'assigned_by' => $teacher->id,
        'title' => 'Own subject homework',
        'assigned_date' => '2026-09-01',
        'due_date' => '2026-09-10',
    ]);
    $otherHomework = App\Models\Homework::create([
        'class_id' => $class->id,
        'subject_id' => $otherSubject->id,
        'assigned_by' => $otherTeacher->id,
        'title' => 'Other subject homework',
        'assigned_date' => '2026-09-01',
        'due_date' => '2026-09-10',
    ]);

    c2b4ActAsAdminInTeacherMode($admin);

    $ids = collect($this->getJson('/api/dashboard/feed')->assertOk()->json('homeworks'))->pluck('id');

    expect($ids)->toContain($ownHomework->id)->not->toContain($otherHomework->id);
});

test('ordinary teacher dashboard feed only shows homework for taught subjects', function () {
    [$user, $teacher] = c2b4TeacherUser('c2b4-feed-ordinary@classease.test');
    [, $otherTeacher] = c2b4TeacherUser('c2b4-feed-ordinary-other@classease.test');
    $class = c2b4Class('Grade 10', $teacher->id);
    $ownSubject = c2b4Subject($class->id, $teacher->id, 'Mathematics');
    $otherSubject = c2b4Subject($class->id, $otherTeacher->id, 'Physics');

    $ownHomework = App\Models\Homework::create([
        'class_id' => $class->id,
        'subject_id' => $ownSubject->id,
        'assigned_by' => $teacher->id,
        'title' => 'Own subject homework',
        'assigned_date' => '2026-09-01',
        'due_date' => '2026-09-10',
    ]);
    $otherHomework = App\Models\Homework::create([
        'class_id' => $class->id,
        'subject_id' => $otherSubject->id,
        'assigned_by' => $otherTeacher->id,
        'title' => 'Other subject homework',
        'assigned_date' => '2026-09-01',
        'due_date' => '2026-09-10',
    ]);

    Sanctum::actingAs($user);

    $ids = collect($this->getJson('/api/dashboard/feed')->assertOk()->json('homeworks'))->pluck('id');

    expect($ids)->toContain($ownHomework->id)->not->toContain($otherHomework->id);
});

// ── Leaderboard ──────────────────────────────────────────────

test('admin without teacher mode sees all subjects in a class leaderboard', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $class = c2b4Class('Grade 10');
    $math = c2b4Subject($class->id, null, 'Mathematics');
    $physics = c2b4Subject($class->id, null, 'Physics');
    [, $studentA] = c2b4Student($class->id, 'c2b4-lb-a@classease.test');
    [, $studentB] = c2b4Student($class->id, 'c2b4-lb-b@classease.test');
    c2b4Score($studentA->id, $math->id, $class->id, 80);
    c2b4Score($studentB->id, $physics->id, $class->id, 90);

    Sanctum::actingAs($admin);

    $this->getJson('/api/leaderboard/class/'.$class->id)
        ->assertOk()
        ->assertJsonCount(2, 'leaderboard');
});

test('admin in teacher mode leaderboard only uses owned subject scores', function () {
    [$admin, $teacher] = c2b4LinkedAdmin('c2b4-lb-admin@classease.test');
    [, $otherTeacher] = c2b4TeacherUser('c2b4-lb-other@classease.test');
    $class = c2b4Class('Grade 10');
    $ownSubject = c2b4Subject($class->id, $teacher->id, 'Mathematics');
    $otherSubject = c2b4Subject($class->id, $otherTeacher->id, 'Physics');
    [, $ownStudent] = c2b4Student($class->id, 'c2b4-lb-own@classease.test');
    [, $otherStudent] = c2b4Student($class->id, 'c2b4-lb-other-student@classease.test');
    c2b4Score($ownStudent->id, $ownSubject->id, $class->id, 70);
    c2b4Score($otherStudent->id, $otherSubject->id, $class->id, 95);

    c2b4ActAsAdminInTeacherMode($admin);

    $this->getJson('/api/leaderboard/class/'.$class->id)
        ->assertOk()
        ->assertJsonCount(1, 'leaderboard')
        ->assertJsonPath('leaderboard.0.student.id', $ownStudent->id)
        ->assertJsonPath('leaderboard.0.marks_obtained', 70);
});

test('admin in teacher mode cannot read an unassigned class leaderboard', function () {
    [$admin] = c2b4LinkedAdmin('c2b4-lb-admin-2@classease.test');
    $unassigned = c2b4Class('Grade 11');
    c2b4Subject($unassigned->id, null, 'Physics');

    c2b4ActAsAdminInTeacherMode($admin);

    $this->getJson('/api/leaderboard/class/'.$unassigned->id)->assertForbidden();
});

test('ordinary teacher cannot read an unassigned class leaderboard', function () {
    [$user, $teacher] = c2b4TeacherUser('c2b4-lb-ordinary@classease.test');
    $assigned = c2b4Class('Grade 10');
    c2b4Subject($assigned->id, $teacher->id, 'Mathematics');
    $unassigned = c2b4Class('Grade 11');

    Sanctum::actingAs($user);

    $this->getJson('/api/leaderboard/class/'.$assigned->id)->assertOk();
    $this->getJson('/api/leaderboard/class/'.$unassigned->id)->assertForbidden();
});

test('teacher mode cannot read a foreign tenant leaderboard', function () {
    [$admin, $teacher] = c2b4LinkedAdmin('c2b4-lb-foreign-admin@classease.test');
    $assigned = c2b4Class('Grade 10');
    c2b4Subject($assigned->id, $teacher->id, 'Mathematics');

    $previous = TenantContext::id();
    $foreignTenant = Tenant::query()->create(['name' => 'C2B4 Foreign', 'slug' => 'c2b4-foreign']);
    TenantContext::set((int) $foreignTenant->id);
    $foreignClass = c2b4Class('Foreign Grade');
    TenantContext::set($previous);

    c2b4ActAsAdminInTeacherMode($admin);

    $this->getJson('/api/leaderboard/class/'.$foreignClass->id)->assertNotFound();
});

// ── Comparison ───────────────────────────────────────────────

test('admin without teacher mode keeps full subject comparison access', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $class = c2b4Class('Grade 10');
    $subject = c2b4Subject($class->id, null, 'Mathematics');
    [, $student] = c2b4Student($class->id, 'c2b4-cmp-admin-student@classease.test');
    c2b4Score($student->id, $subject->id, $class->id, 80);

    Sanctum::actingAs($admin);

    $this->getJson('/api/comparison/subject/'.$class->id.'/'.$subject->id)->assertOk();
});

test('admin in teacher mode cannot compare an unowned subject', function () {
    [$admin, $teacher] = c2b4LinkedAdmin('c2b4-cmp-admin@classease.test');
    [, $otherTeacher] = c2b4TeacherUser('c2b4-cmp-other@classease.test');
    $class = c2b4Class('Grade 10');
    c2b4Subject($class->id, $teacher->id, 'Mathematics');
    $otherSubject = c2b4Subject($class->id, $otherTeacher->id, 'Physics');
    [, $student] = c2b4Student($class->id, 'c2b4-cmp-student@classease.test');
    c2b4Score($student->id, $otherSubject->id, $class->id, 80);

    c2b4ActAsAdminInTeacherMode($admin);

    $this->getJson('/api/comparison/subject/'.$class->id.'/'.$otherSubject->id)->assertForbidden();
});

test('admin in teacher mode cannot pair an owned subject with another class', function () {
    [$admin, $teacher] = c2b4LinkedAdmin('c2b4-cmp-admin-2@classease.test');
    $assigned = c2b4Class('Grade 10', $teacher->id);
    $otherClass = c2b4Class('Grade 11', $teacher->id);
    $subject = c2b4Subject($assigned->id, $teacher->id, 'Mathematics');

    c2b4ActAsAdminInTeacherMode($admin);

    $this->getJson('/api/comparison/subject/'.$otherClass->id.'/'.$subject->id)->assertForbidden();
});

test('admin in teacher mode student comparisons require assigned-class students', function () {
    [$admin, $teacher] = c2b4LinkedAdmin('c2b4-cmp-admin-3@classease.test');
    $assigned = c2b4Class('Grade 10', $teacher->id);
    $unassigned = c2b4Class('Grade 11');
    [, $ownStudent] = c2b4Student($assigned->id, 'c2b4-cmp-own@classease.test');
    [, $otherStudent] = c2b4Student($unassigned->id, 'c2b4-cmp-other-student@classease.test');

    c2b4ActAsAdminInTeacherMode($admin);

    $this->getJson('/api/comparison/gaps/'.$ownStudent->id)->assertOk();
    $this->getJson('/api/comparison/progress/'.$ownStudent->id)->assertOk();
    $this->getJson('/api/comparison/gaps/'.$otherStudent->id)->assertForbidden();
    $this->getJson('/api/comparison/progress/'.$otherStudent->id)->assertForbidden();
});

test('ordinary teacher comparisons require assigned-class students', function () {
    [$user, $teacher] = c2b4TeacherUser('c2b4-cmp-ordinary@classease.test');
    $assigned = c2b4Class('Grade 10', $teacher->id);
    $unassigned = c2b4Class('Grade 11');
    [, $ownStudent] = c2b4Student($assigned->id, 'c2b4-cmp-ordinary-own@classease.test');
    [, $otherStudent] = c2b4Student($unassigned->id, 'c2b4-cmp-ordinary-other@classease.test');

    Sanctum::actingAs($user);

    $this->getJson('/api/comparison/gaps/'.$ownStudent->id)->assertOk();
    $this->getJson('/api/comparison/gaps/'.$otherStudent->id)->assertForbidden();
});

test('admin in teacher mode head to head requires both students to be assigned', function () {
    [$admin, $teacher] = c2b4LinkedAdmin('c2b4-h2h-admin@classease.test');
    $assigned = c2b4Class('Grade 10', $teacher->id);
    $unassigned = c2b4Class('Grade 11');
    [, $first] = c2b4Student($assigned->id, 'c2b4-h2h-first@classease.test');
    [, $second] = c2b4Student($assigned->id, 'c2b4-h2h-second@classease.test');
    [, $outsider] = c2b4Student($unassigned->id, 'c2b4-h2h-outsider@classease.test');

    c2b4ActAsAdminInTeacherMode($admin);

    $this->getJson('/api/comparison/headtohead/'.$first->id.'/'.$second->id)->assertOk();
    $this->getJson('/api/comparison/headtohead/'.$first->id.'/'.$outsider->id)->assertForbidden();
});

test('admin without teacher mode keeps head to head access to any students', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $class = c2b4Class('Grade 10');
    [, $first] = c2b4Student($class->id, 'c2b4-h2h-admin-first@classease.test');
    [, $second] = c2b4Student($class->id, 'c2b4-h2h-admin-second@classease.test');

    Sanctum::actingAs($admin);

    $this->getJson('/api/comparison/headtohead/'.$first->id.'/'.$second->id)->assertOk();
});

// ── Concerns ─────────────────────────────────────────────────

test('admin in teacher mode only lists concerns of assigned-class students', function () {
    [$admin, $teacher] = c2b4LinkedAdmin('c2b4-concern-admin@classease.test');
    $assigned = c2b4Class('Grade 10', $teacher->id);
    $unassigned = c2b4Class('Grade 11');
    [, $ownStudent] = c2b4Student($assigned->id, 'c2b4-concern-own@classease.test');
    [, $otherStudent] = c2b4Student($unassigned->id, 'c2b4-concern-other@classease.test');
    $ownConcern = Concern::create(['student_id' => $ownStudent->id, 'subject' => 'Own concern']);
    $otherConcern = Concern::create(['student_id' => $otherStudent->id, 'subject' => 'Other concern']);

    c2b4ActAsAdminInTeacherMode($admin);

    $ids = collect($this->getJson('/api/concerns')->assertOk()->json('concerns'))->pluck('id');

    expect($ids)->toContain($ownConcern->id)->not->toContain($otherConcern->id);

    $this->getJson('/api/concerns/'.$ownConcern->id)->assertOk();
    $this->getJson('/api/concerns/'.$otherConcern->id)->assertForbidden();
    $this->getJson('/api/concerns/student/'.$ownStudent->id)->assertOk();
    $this->getJson('/api/concerns/student/'.$otherStudent->id)->assertForbidden();
});

test('ordinary teacher only lists concerns of assigned-class students', function () {
    [$user, $teacher] = c2b4TeacherUser('c2b4-concern-ordinary@classease.test');
    $assigned = c2b4Class('Grade 10', $teacher->id);
    $unassigned = c2b4Class('Grade 11');
    [, $ownStudent] = c2b4Student($assigned->id, 'c2b4-concern-ord-own@classease.test');
    [, $otherStudent] = c2b4Student($unassigned->id, 'c2b4-concern-ord-other@classease.test');
    $ownConcern = Concern::create(['student_id' => $ownStudent->id, 'subject' => 'Own concern']);
    $otherConcern = Concern::create(['student_id' => $otherStudent->id, 'subject' => 'Other concern']);

    Sanctum::actingAs($user);

    $ids = collect($this->getJson('/api/concerns')->assertOk()->json('concerns'))->pluck('id');

    expect($ids)->toContain($ownConcern->id)->not->toContain($otherConcern->id);
    $this->getJson('/api/concerns/'.$otherConcern->id)->assertForbidden();
});

test('admin without teacher mode still lists every tenant concern', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $class = c2b4Class('Grade 10');
    [, $student] = c2b4Student($class->id, 'c2b4-concern-admin-see@classease.test');
    $concern = Concern::create(['student_id' => $student->id, 'subject' => 'Visible concern']);

    Sanctum::actingAs($admin);

    $this->getJson('/api/concerns')
        ->assertOk()
        ->assertJsonPath('concerns.0.id', $concern->id);
    $this->getJson('/api/concerns/'.$concern->id)->assertOk();
});

test('student concern access remains limited to their own records', function () {
    $class = c2b4Class('Grade 10');
    [, $ownStudent] = c2b4Student($class->id, 'c2b4-concern-student-own@classease.test');
    [, $otherStudent] = c2b4Student($class->id, 'c2b4-concern-student-other@classease.test');
    $ownConcern = Concern::create(['student_id' => $ownStudent->id, 'subject' => 'Own concern']);
    $otherConcern = Concern::create(['student_id' => $otherStudent->id, 'subject' => 'Other concern']);

    Sanctum::actingAs(User::find($ownStudent->user_id));

    $this->getJson('/api/concerns/student/'.$ownStudent->id)->assertOk();
    $this->getJson('/api/concerns/student/'.$otherStudent->id)->assertForbidden();
    $this->getJson('/api/concerns/'.$ownConcern->id)->assertOk();
    $this->getJson('/api/concerns/'.$otherConcern->id)->assertForbidden();
});

test('teacher mode cannot read a foreign tenant concern', function () {
    [$admin, $teacher] = c2b4LinkedAdmin('c2b4-concern-foreign-admin@classease.test');
    $assigned = c2b4Class('Grade 10', $teacher->id);

    $previous = TenantContext::id();
    $foreignTenant = Tenant::query()->create(['name' => 'C2B4 Concern Foreign', 'slug' => 'c2b4-concern-foreign']);
    TenantContext::set((int) $foreignTenant->id);
    $foreignClass = c2b4Class('Foreign Grade');
    [, $foreignStudent] = c2b4Student($foreignClass->id, 'c2b4-concern-foreign@classease.test');
    $foreignConcern = Concern::create(['student_id' => $foreignStudent->id, 'subject' => 'Foreign concern']);
    TenantContext::set($previous);

    c2b4ActAsAdminInTeacherMode($admin);

    $this->getJson('/api/concerns/'.$foreignConcern->id)->assertNotFound();
    $this->getJson('/api/concerns/student/'.$foreignStudent->id)->assertNotFound();
});
