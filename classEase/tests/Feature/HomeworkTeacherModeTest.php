<?php

use App\Models\classes;
use App\Models\Homework;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Tenant;
use App\Models\User;
use App\Tenant\TenantContext;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

function hwModeHeader(): array
{
    return ['X-ClassEase-Acting-As' => 'teacher'];
}

function hwModeStudent(classes $class, string $email, string $first): Student
{
    $user = User::factory()->create(['role' => 'student', 'email' => $email]);

    return Student::create([
        'user_id' => $user->id,
        'classId' => $class->id,
        'firstName' => $first,
        'middleName' => '',
        'surname' => 'Homework',
        'email' => $email,
        'password' => Hash::make('secret123'),
        'contact' => '8111111111',
        'parentContact' => '8111111112',
        'address' => 'Homework street',
    ]);
}

function hwModeHomework(classes $class, Subject $subject, ?Teacher $teacher, string $title): Homework
{
    return Homework::create([
        'class_id' => $class->id,
        'subject_id' => $subject->id,
        'assigned_by' => $teacher?->id,
        'title' => $title,
        'description' => 'Fixture homework',
        'assigned_date' => '2026-10-01',
        'due_date' => '2026-10-08',
    ]);
}

function hwModeFixture(): array
{
    $admin = User::factory()->create(['role' => 'admin']);
    $adminTeacher = Teacher::create([
        'user_id' => $admin->id,
        'email' => 'hw-mode-admin@example.test',
        'first_name' => 'Amina',
        'middle_name' => '',
        'surname' => 'Khan',
        'contact' => '8111111113',
        'designation' => 'Mathematics',
        'monthly_salary' => 50000,
    ]);

    $otherUser = User::factory()->create(['role' => 'teacher']);
    $otherTeacher = Teacher::create([
        'user_id' => $otherUser->id,
        'email' => 'hw-mode-other@example.test',
        'first_name' => 'Rohan',
        'middle_name' => '',
        'surname' => 'Desai',
        'contact' => '8111111114',
        'designation' => 'Art',
        'monthly_salary' => 40000,
    ]);

    $classAssigned = classes::create([
        'class_teacher' => $adminTeacher->id,
        'class_name' => 'Grade 10',
        'section' => 'A',
        'room_no' => '101',
    ]);
    $classUnassigned = classes::create([
        'class_teacher' => $otherTeacher->id,
        'class_name' => 'Grade 9',
        'section' => 'B',
        'room_no' => '102',
    ]);

    $subjectAssigned = Subject::create([
        'classId' => $classAssigned->id,
        'subjectName' => 'Mathematics',
        'teacherId' => $adminTeacher->id,
    ]);
    $subjectOtherInAssigned = Subject::create([
        'classId' => $classAssigned->id,
        'subjectName' => 'Art',
        'teacherId' => $otherTeacher->id,
    ]);
    $subjectUnassigned = Subject::create([
        'classId' => $classUnassigned->id,
        'subjectName' => 'Physics',
        'teacherId' => $otherTeacher->id,
    ]);

    $studentA = hwModeStudent($classAssigned, 'hw-mode-student-a@example.test', 'Arjun');
    $studentB = hwModeStudent($classUnassigned, 'hw-mode-student-b@example.test', 'Kabir');

    $homeworkAssigned = hwModeHomework($classAssigned, $subjectAssigned, $adminTeacher, 'Assigned algebra');
    $homeworkOtherSubject = hwModeHomework($classAssigned, $subjectOtherInAssigned, $otherTeacher, 'Other art');
    $homeworkUnassigned = hwModeHomework($classUnassigned, $subjectUnassigned, $otherTeacher, 'Unassigned physics');

    $defaultTenant = TenantContext::id();
    $foreignTenant = Tenant::create(['name' => 'Foreign Homework', 'slug' => 'hw-mode-foreign']);
    TenantContext::set($foreignTenant->id);
    $foreignClass = classes::create(['class_name' => 'Foreign', 'section' => 'Z', 'room_no' => '999']);
    $foreignSubject = Subject::create(['classId' => $foreignClass->id, 'subjectName' => 'Foreign', 'teacherId' => null]);
    $foreignStudent = hwModeStudent($foreignClass, 'hw-mode-foreign-student@example.test', 'Zoe');
    $foreignHomework = hwModeHomework($foreignClass, $foreignSubject, null, 'Foreign homework');
    TenantContext::set($defaultTenant);

    return [
        'admin' => $admin,
        'adminTeacher' => $adminTeacher,
        'otherUser' => $otherUser,
        'otherTeacher' => $otherTeacher,
        'classAssigned' => $classAssigned,
        'classUnassigned' => $classUnassigned,
        'subjectAssigned' => $subjectAssigned,
        'subjectOtherInAssigned' => $subjectOtherInAssigned,
        'subjectUnassigned' => $subjectUnassigned,
        'studentA' => $studentA,
        'studentB' => $studentB,
        'homeworkAssigned' => $homeworkAssigned,
        'homeworkOtherSubject' => $homeworkOtherSubject,
        'homeworkUnassigned' => $homeworkUnassigned,
        'foreignClass' => $foreignClass,
        'foreignSubject' => $foreignSubject,
        'foreignStudent' => $foreignStudent,
        'foreignHomework' => $foreignHomework,
    ];
}

test('admin without acting context keeps full homework permissions', function () {
    [
        'admin' => $admin,
        'classUnassigned' => $classUnassigned,
        'subjectUnassigned' => $subjectUnassigned,
        'studentB' => $studentB,
        'homeworkUnassigned' => $homeworkUnassigned,
    ] = hwModeFixture();

    Sanctum::actingAs($admin);

    $created = $this->postJson('/api/homework', [
        'class_id' => $classUnassigned->id,
        'subject_id' => $subjectUnassigned->id,
        'title' => 'Admin homework',
        'assigned_date' => '2026-10-02',
        'due_date' => '2026-10-09',
    ])->assertCreated()->json('homework.id');

    $this->getJson('/api/homework/class/'.$classUnassigned->id)->assertOk();
    $this->getJson('/api/homework/'.$homeworkUnassigned->id)->assertOk();
    $this->getJson('/api/homework/student/'.$studentB->id)->assertOk();
    $this->putJson('/api/homework/'.$homeworkUnassigned->id, ['title' => 'Admin edited'])->assertOk();
    $this->deleteJson('/api/homework/'.$created)->assertOk();
});

test('admin in teacher mode can create homework for an assigned class and subject', function () {
    [
        'admin' => $admin,
        'adminTeacher' => $adminTeacher,
        'classAssigned' => $classAssigned,
        'subjectAssigned' => $subjectAssigned,
    ] = hwModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(hwModeHeader())
        ->postJson('/api/homework', [
            'class_id' => $classAssigned->id,
            'subject_id' => $subjectAssigned->id,
            'title' => 'Teacher mode homework',
            'assigned_date' => '2026-10-02',
            'due_date' => '2026-10-09',
        ])->assertCreated()
        ->assertJsonPath('homework.assigned_by', $adminTeacher->id);
});

test('admin in teacher mode cannot create homework for an unassigned class', function () {
    [
        'admin' => $admin,
        'classUnassigned' => $classUnassigned,
        'subjectUnassigned' => $subjectUnassigned,
    ] = hwModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(hwModeHeader())
        ->postJson('/api/homework', [
            'class_id' => $classUnassigned->id,
            'subject_id' => $subjectUnassigned->id,
            'title' => 'Forbidden',
            'assigned_date' => '2026-10-02',
            'due_date' => '2026-10-09',
        ])->assertForbidden();
});

test('admin in teacher mode cannot create homework for an unassigned subject in an assigned class', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'subjectOtherInAssigned' => $subjectOtherInAssigned,
    ] = hwModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(hwModeHeader())
        ->postJson('/api/homework', [
            'class_id' => $classAssigned->id,
            'subject_id' => $subjectOtherInAssigned->id,
            'title' => 'Forbidden',
            'assigned_date' => '2026-10-02',
            'due_date' => '2026-10-09',
        ])->assertForbidden();
});

test('admin in teacher mode cannot create homework when subject and class do not match', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'subjectUnassigned' => $subjectUnassigned,
    ] = hwModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(hwModeHeader())
        ->postJson('/api/homework', [
            'class_id' => $classAssigned->id,
            'subject_id' => $subjectUnassigned->id,
            'title' => 'Forbidden',
            'assigned_date' => '2026-10-02',
            'due_date' => '2026-10-09',
        ])->assertForbidden();
});

test('admin in teacher mode sees only assigned subjects in homework lists', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'studentA' => $studentA,
        'homeworkAssigned' => $homeworkAssigned,
        'homeworkOtherSubject' => $homeworkOtherSubject,
    ] = hwModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(hwModeHeader())->getJson('/api/homework/'.$homeworkAssigned->id)->assertOk();
    $this->withHeaders(hwModeHeader())->getJson('/api/homework/'.$homeworkOtherSubject->id)->assertForbidden();

    $this->withHeaders(hwModeHeader())
        ->getJson('/api/homework/class/'.$classAssigned->id)
        ->assertOk()
        ->assertJsonCount(1, 'homeworks')
        ->assertJsonPath('homeworks.0.id', $homeworkAssigned->id);

    $this->withHeaders(hwModeHeader())
        ->getJson('/api/homework/student/'.$studentA->id)
        ->assertOk()
        ->assertJsonCount(1, 'homeworks')
        ->assertJsonPath('homeworks.0.id', $homeworkAssigned->id);
});

test('admin in teacher mode cannot view homework from an unassigned class', function () {
    [
        'admin' => $admin,
        'classUnassigned' => $classUnassigned,
        'homeworkUnassigned' => $homeworkUnassigned,
    ] = hwModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(hwModeHeader())->getJson('/api/homework/'.$homeworkUnassigned->id)->assertForbidden();
    $this->withHeaders(hwModeHeader())->getJson('/api/homework/class/'.$classUnassigned->id)->assertForbidden();
});

test('admin in teacher mode cannot edit or delete another teacher homework', function () {
    [
        'admin' => $admin,
        'homeworkOtherSubject' => $homeworkOtherSubject,
        'homeworkUnassigned' => $homeworkUnassigned,
    ] = hwModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(hwModeHeader())
        ->putJson('/api/homework/'.$homeworkOtherSubject->id, ['title' => 'Nope'])
        ->assertForbidden();
    $this->withHeaders(hwModeHeader())
        ->deleteJson('/api/homework/'.$homeworkOtherSubject->id)
        ->assertForbidden();
    $this->withHeaders(hwModeHeader())
        ->putJson('/api/homework/'.$homeworkUnassigned->id, ['title' => 'Nope'])
        ->assertForbidden();
});

test('admin in teacher mode can edit and delete their authorized homework', function () {
    [
        'admin' => $admin,
        'homeworkAssigned' => $homeworkAssigned,
    ] = hwModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(hwModeHeader())
        ->putJson('/api/homework/'.$homeworkAssigned->id, ['title' => 'Edited'])
        ->assertOk()
        ->assertJsonPath('homework.title', 'Edited');
    $this->withHeaders(hwModeHeader())
        ->deleteJson('/api/homework/'.$homeworkAssigned->id)
        ->assertOk();
});

test('admin in teacher mode cannot move homework to an unassigned class or subject', function () {
    [
        'admin' => $admin,
        'classUnassigned' => $classUnassigned,
        'subjectOtherInAssigned' => $subjectOtherInAssigned,
        'homeworkAssigned' => $homeworkAssigned,
    ] = hwModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(hwModeHeader())
        ->putJson('/api/homework/'.$homeworkAssigned->id, ['class_id' => $classUnassigned->id])
        ->assertForbidden();
    $this->withHeaders(hwModeHeader())
        ->putJson('/api/homework/'.$homeworkAssigned->id, ['subject_id' => $subjectOtherInAssigned->id])
        ->assertForbidden();
});

test('admin in teacher mode cannot read homework for a student in an unassigned class', function () {
    [
        'admin' => $admin,
        'studentB' => $studentB,
    ] = hwModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(hwModeHeader())->getJson('/api/homework/student/'.$studentB->id)->assertForbidden();
});

test('ordinary teacher follows the same homework assignment restrictions', function () {
    [
        'otherUser' => $otherUser,
        'classAssigned' => $classAssigned,
        'classUnassigned' => $classUnassigned,
        'subjectAssigned' => $subjectAssigned,
        'subjectOtherInAssigned' => $subjectOtherInAssigned,
        'subjectUnassigned' => $subjectUnassigned,
        'homeworkAssigned' => $homeworkAssigned,
        'homeworkOtherSubject' => $homeworkOtherSubject,
        'homeworkUnassigned' => $homeworkUnassigned,
    ] = hwModeFixture();

    Sanctum::actingAs($otherUser);

    $this->postJson('/api/homework', [
        'class_id' => $classUnassigned->id,
        'subject_id' => $subjectUnassigned->id,
        'title' => 'Other teacher homework',
        'assigned_date' => '2026-10-02',
        'due_date' => '2026-10-09',
    ])->assertCreated();

    $this->postJson('/api/homework', [
        'class_id' => $classAssigned->id,
        'subject_id' => $subjectAssigned->id,
        'title' => 'Forbidden',
        'assigned_date' => '2026-10-02',
        'due_date' => '2026-10-09',
    ])->assertForbidden();

    $this->getJson('/api/homework/'.$homeworkAssigned->id)->assertForbidden();
    $this->getJson('/api/homework/'.$homeworkOtherSubject->id)->assertOk();
    $this->getJson('/api/homework/'.$homeworkUnassigned->id)->assertOk();

    $this->getJson('/api/homework/class/'.$classAssigned->id)
        ->assertOk()
        ->assertJsonCount(1, 'homeworks')
        ->assertJsonPath('homeworks.0.id', $homeworkOtherSubject->id);

    $ids = collect(
        $this->getJson('/api/homework/class/'.$classUnassigned->id)
            ->assertOk()
            ->json('homeworks')
    )->pluck('id');

    expect($ids)->toContain($homeworkUnassigned->id);

    $this->getJson('/api/homework/'.$homeworkOtherSubject->id)->assertOk();
    $this->putJson('/api/homework/'.$homeworkOtherSubject->id, ['title' => 'Mine'])->assertOk();
    $this->putJson('/api/homework/'.$homeworkAssigned->id, ['title' => 'Not mine'])->assertForbidden();
});

test('students only access homework for their own class', function () {
    [
        'studentA' => $studentA,
        'studentB' => $studentB,
        'classAssigned' => $classAssigned,
        'classUnassigned' => $classUnassigned,
        'homeworkAssigned' => $homeworkAssigned,
        'homeworkUnassigned' => $homeworkUnassigned,
    ] = hwModeFixture();

    Sanctum::actingAs($studentA->user);

    $this->getJson('/api/homework/'.$homeworkAssigned->id)->assertOk();
    $this->getJson('/api/homework/'.$homeworkUnassigned->id)->assertForbidden();
    $this->getJson('/api/homework/class/'.$classAssigned->id)->assertOk();
    $this->getJson('/api/homework/class/'.$classUnassigned->id)->assertForbidden();
    $this->getJson('/api/homework/student/'.$studentB->id)->assertForbidden();
});

test('cross-tenant homework references are rejected', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'subjectAssigned' => $subjectAssigned,
        'foreignClass' => $foreignClass,
        'foreignSubject' => $foreignSubject,
        'foreignHomework' => $foreignHomework,
    ] = hwModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(hwModeHeader())
        ->postJson('/api/homework', [
            'class_id' => $foreignClass->id,
            'subject_id' => $subjectAssigned->id,
            'title' => 'Forbidden',
            'assigned_date' => '2026-10-02',
            'due_date' => '2026-10-09',
        ])->assertStatus(422);

    $this->withHeaders(hwModeHeader())
        ->postJson('/api/homework', [
            'class_id' => $classAssigned->id,
            'subject_id' => $foreignSubject->id,
            'title' => 'Forbidden',
            'assigned_date' => '2026-10-02',
            'due_date' => '2026-10-09',
        ])->assertStatus(422);

    $this->withHeaders(hwModeHeader())->getJson('/api/homework/'.$foreignHomework->id)->assertNotFound();
});

test('teacher mode does not change the admin role or create accounts', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'subjectAssigned' => $subjectAssigned,
    ] = hwModeFixture();

    $tenantId = $admin->tenant_id;
    $userCount = User::where('tenant_id', $tenantId)->count();
    $teacherCount = Teacher::where('tenant_id', $tenantId)->count();
    $name = $admin->name;
    $email = $admin->email;

    Sanctum::actingAs($admin);

    $this->withHeaders(hwModeHeader())
        ->postJson('/api/homework', [
            'class_id' => $classAssigned->id,
            'subject_id' => $subjectAssigned->id,
            'title' => 'Identity check',
            'assigned_date' => '2026-10-02',
            'due_date' => '2026-10-09',
        ])->assertCreated();

    $admin->refresh();

    expect($admin->role)->toBe('admin')
        ->and($admin->name)->toBe($name)
        ->and($admin->email)->toBe($email)
        ->and($admin->tenant_id)->toBe($tenantId)
        ->and(User::where('tenant_id', $tenantId)->count())->toBe($userCount)
        ->and(Teacher::where('tenant_id', $tenantId)->count())->toBe($teacherCount);
});
