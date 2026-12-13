<?php

use App\Models\classes;
use App\Models\Score;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Tenant;
use App\Models\User;
use App\Tenant\TenantContext;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

function scoreModeHeader(): array
{
    return ['X-ClassEase-Acting-As' => 'teacher'];
}

function scoreModeStudent(classes $class, string $email, string $first): Student
{
    $user = User::factory()->create(['role' => 'student', 'email' => $email]);

    return Student::create([
        'user_id' => $user->id,
        'classId' => $class->id,
        'firstName' => $first,
        'middleName' => '',
        'surname' => 'Score',
        'email' => $email,
        'password' => Hash::make('secret123'),
        'contact' => '8222222221',
        'parentContact' => '8222222222',
        'address' => 'Score street',
    ]);
}

function scoreModeScore(Student $student, Subject $subject, classes $class, int $marks = 80): Score
{
    return Score::create([
        'student_id' => $student->id,
        'subject_id' => $subject->id,
        'class_id' => $class->id,
        'exam_type' => 'midterm',
        'semester' => 'current',
        'marks_obtained' => $marks,
        'total_marks' => 100,
    ]);
}

function scoreModeFixture(): array
{
    $admin = User::factory()->create(['role' => 'admin']);
    $adminTeacher = Teacher::create([
        'user_id' => $admin->id,
        'email' => 'score-mode-admin@example.test',
        'first_name' => 'Amina',
        'middle_name' => '',
        'surname' => 'Khan',
        'contact' => '8222222223',
        'designation' => 'Mathematics',
        'monthly_salary' => 50000,
    ]);

    $otherUser = User::factory()->create(['role' => 'teacher']);
    $otherTeacher = Teacher::create([
        'user_id' => $otherUser->id,
        'email' => 'score-mode-other@example.test',
        'first_name' => 'Rohan',
        'middle_name' => '',
        'surname' => 'Desai',
        'contact' => '8222222224',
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

    $studentA = scoreModeStudent($classAssigned, 'score-mode-student-a@example.test', 'Arjun');
    $studentA2 = scoreModeStudent($classAssigned, 'score-mode-student-a2@example.test', 'Nikita');
    $studentB = scoreModeStudent($classUnassigned, 'score-mode-student-b@example.test', 'Kabir');

    $scoreAssigned = scoreModeScore($studentA, $subjectAssigned, $classAssigned, 81);
    $scorePeer = scoreModeScore($studentA2, $subjectAssigned, $classAssigned, 92);
    $scoreOther = scoreModeScore($studentA, $subjectOtherInAssigned, $classAssigned, 73);
    $scoreUnassigned = scoreModeScore($studentB, $subjectUnassigned, $classUnassigned, 64);

    $defaultTenant = TenantContext::id();
    $foreignTenant = Tenant::create(['name' => 'Foreign Scores', 'slug' => 'score-mode-foreign']);
    TenantContext::set($foreignTenant->id);
    $foreignClass = classes::create(['class_name' => 'Foreign', 'section' => 'Z', 'room_no' => '999']);
    $foreignSubject = Subject::create(['classId' => $foreignClass->id, 'subjectName' => 'Foreign', 'teacherId' => null]);
    $foreignStudent = scoreModeStudent($foreignClass, 'score-mode-foreign-student@example.test', 'Zoe');
    $foreignScore = scoreModeScore($foreignStudent, $foreignSubject, $foreignClass, 55);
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
        'studentA2' => $studentA2,
        'studentB' => $studentB,
        'scoreAssigned' => $scoreAssigned,
        'scorePeer' => $scorePeer,
        'scoreOther' => $scoreOther,
        'scoreUnassigned' => $scoreUnassigned,
        'foreignClass' => $foreignClass,
        'foreignSubject' => $foreignSubject,
        'foreignStudent' => $foreignStudent,
        'foreignScore' => $foreignScore,
    ];
}

test('admin without acting context keeps full score permissions', function () {
    [
        'admin' => $admin,
        'classUnassigned' => $classUnassigned,
        'subjectUnassigned' => $subjectUnassigned,
        'studentB' => $studentB,
        'scoreUnassigned' => $scoreUnassigned,
        'scorePeer' => $scorePeer,
    ] = scoreModeFixture();

    Sanctum::actingAs($admin);

    $created = $this->postJson('/api/scores', [
        'student_id' => $studentB->id,
        'subject_id' => $subjectUnassigned->id,
        'class_id' => $classUnassigned->id,
        'exam_type' => 'final',
        'semester' => 'current',
        'marks_obtained' => 70,
        'total_marks' => 100,
    ])->assertCreated()->json('score.id');

    $this->getJson('/api/scores/'.$scoreUnassigned->id)->assertOk();
    $this->getJson('/api/scores/class/'.$classUnassigned->id)->assertOk();
    $this->getJson('/api/scores/student/'.$studentB->id)->assertOk();
    $this->getJson('/api/scores/'.$scorePeer->id)->assertOk();
    $this->putJson('/api/scores/'.$scoreUnassigned->id, ['marks_obtained' => 75, 'total_marks' => 100])->assertOk();
    $this->deleteJson('/api/scores/'.$created)->assertOk();
});

test('admin in teacher mode can add a score for an assigned class and subject', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'subjectAssigned' => $subjectAssigned,
        'studentA2' => $studentA2,
    ] = scoreModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(scoreModeHeader())
        ->postJson('/api/scores', [
            'student_id' => $studentA2->id,
            'subject_id' => $subjectAssigned->id,
            'class_id' => $classAssigned->id,
            'exam_type' => 'final',
            'semester' => 'current',
            'marks_obtained' => 88,
            'total_marks' => 100,
        ])->assertCreated();
});

test('admin in teacher mode cannot add a score for an unassigned class', function () {
    [
        'admin' => $admin,
        'classUnassigned' => $classUnassigned,
        'subjectUnassigned' => $subjectUnassigned,
        'studentB' => $studentB,
    ] = scoreModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(scoreModeHeader())
        ->postJson('/api/scores', [
            'student_id' => $studentB->id,
            'subject_id' => $subjectUnassigned->id,
            'class_id' => $classUnassigned->id,
            'exam_type' => 'final',
            'semester' => 'current',
            'marks_obtained' => 70,
            'total_marks' => 100,
        ])->assertForbidden();
});

test('admin in teacher mode cannot add a score for an unassigned subject', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'subjectOtherInAssigned' => $subjectOtherInAssigned,
        'studentA' => $studentA,
    ] = scoreModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(scoreModeHeader())
        ->postJson('/api/scores', [
            'student_id' => $studentA->id,
            'subject_id' => $subjectOtherInAssigned->id,
            'class_id' => $classAssigned->id,
            'exam_type' => 'final',
            'semester' => 'current',
            'marks_obtained' => 70,
            'total_marks' => 100,
        ])->assertForbidden();
});

test('admin in teacher mode cannot add a score for a student outside the class', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'subjectAssigned' => $subjectAssigned,
        'studentB' => $studentB,
    ] = scoreModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(scoreModeHeader())
        ->postJson('/api/scores', [
            'student_id' => $studentB->id,
            'subject_id' => $subjectAssigned->id,
            'class_id' => $classAssigned->id,
            'exam_type' => 'final',
            'semester' => 'current',
            'marks_obtained' => 70,
            'total_marks' => 100,
        ])->assertForbidden();
});

test('admin in teacher mode cannot mix a subject from another class', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'subjectUnassigned' => $subjectUnassigned,
        'studentA' => $studentA,
    ] = scoreModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(scoreModeHeader())
        ->postJson('/api/scores', [
            'student_id' => $studentA->id,
            'subject_id' => $subjectUnassigned->id,
            'class_id' => $classAssigned->id,
            'exam_type' => 'final',
            'semester' => 'current',
            'marks_obtained' => 70,
            'total_marks' => 100,
        ])->assertForbidden();
});

test('admin in teacher mode sees only assigned subjects in score reads', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'classUnassigned' => $classUnassigned,
        'subjectAssigned' => $subjectAssigned,
        'studentA' => $studentA,
        'studentB' => $studentB,
        'scoreAssigned' => $scoreAssigned,
        'scorePeer' => $scorePeer,
        'scoreOther' => $scoreOther,
        'scoreUnassigned' => $scoreUnassigned,
    ] = scoreModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(scoreModeHeader())->getJson('/api/scores/'.$scoreAssigned->id)->assertOk();
    $this->withHeaders(scoreModeHeader())->getJson('/api/scores/'.$scorePeer->id)->assertOk();
    $this->withHeaders(scoreModeHeader())->getJson('/api/scores/'.$scoreOther->id)->assertForbidden();
    $this->withHeaders(scoreModeHeader())->getJson('/api/scores/'.$scoreUnassigned->id)->assertForbidden();

    $this->withHeaders(scoreModeHeader())
        ->getJson('/api/scores/class/'.$classAssigned->id)
        ->assertOk()
        ->assertJsonCount(2, 'scores')
        ->assertJsonPath('scores.0.subject_id', $subjectAssigned->id)
        ->assertJsonPath('scores.1.subject_id', $subjectAssigned->id);

    $this->withHeaders(scoreModeHeader())
        ->getJson('/api/scores/class/'.$classUnassigned->id)
        ->assertForbidden();

    $this->withHeaders(scoreModeHeader())
        ->getJson('/api/scores/student/'.$studentA->id)
        ->assertOk()
        ->assertJsonCount(1, 'scores')
        ->assertJsonPath('scores.0.id', $scoreAssigned->id);

    $this->withHeaders(scoreModeHeader())
        ->getJson('/api/scores/student/'.$studentB->id)
        ->assertForbidden();
});

test('admin in teacher mode can update and delete an authorized score only', function () {
    [
        'admin' => $admin,
        'scoreAssigned' => $scoreAssigned,
        'scoreOther' => $scoreOther,
        'scoreUnassigned' => $scoreUnassigned,
    ] = scoreModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(scoreModeHeader())
        ->putJson('/api/scores/'.$scoreOther->id, ['marks_obtained' => 90, 'total_marks' => 100])
        ->assertForbidden();
    $this->withHeaders(scoreModeHeader())
        ->deleteJson('/api/scores/'.$scoreUnassigned->id)
        ->assertForbidden();

    $this->withHeaders(scoreModeHeader())
        ->putJson('/api/scores/'.$scoreAssigned->id, ['marks_obtained' => 90, 'total_marks' => 100])
        ->assertOk()
        ->assertJsonPath('score.marks_obtained', 90);
    $this->withHeaders(scoreModeHeader())
        ->deleteJson('/api/scores/'.$scoreAssigned->id)
        ->assertOk();
});

test('admin in teacher mode cannot move a score to an unauthorized subject or class', function () {
    [
        'admin' => $admin,
        'classUnassigned' => $classUnassigned,
        'subjectOtherInAssigned' => $subjectOtherInAssigned,
        'scoreAssigned' => $scoreAssigned,
    ] = scoreModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(scoreModeHeader())
        ->putJson('/api/scores/'.$scoreAssigned->id, [
            'subject_id' => $subjectOtherInAssigned->id,
            'exam_type' => 'final',
        ])
        ->assertForbidden();
    $this->withHeaders(scoreModeHeader())
        ->putJson('/api/scores/'.$scoreAssigned->id, [
            'class_id' => $classUnassigned->id,
            'exam_type' => 'final',
        ])
        ->assertForbidden();
});

test('ordinary teacher follows the same score assignment restrictions', function () {
    [
        'otherUser' => $otherUser,
        'classAssigned' => $classAssigned,
        'classUnassigned' => $classUnassigned,
        'subjectAssigned' => $subjectAssigned,
        'subjectOtherInAssigned' => $subjectOtherInAssigned,
        'subjectUnassigned' => $subjectUnassigned,
        'studentA' => $studentA,
        'studentB' => $studentB,
        'scoreAssigned' => $scoreAssigned,
        'scoreOther' => $scoreOther,
        'scoreUnassigned' => $scoreUnassigned,
    ] = scoreModeFixture();

    Sanctum::actingAs($otherUser);

    $this->postJson('/api/scores', [
        'student_id' => $studentB->id,
        'subject_id' => $subjectUnassigned->id,
        'class_id' => $classUnassigned->id,
        'exam_type' => 'final',
        'semester' => 'current',
        'marks_obtained' => 66,
        'total_marks' => 100,
    ])->assertCreated();

    $this->postJson('/api/scores', [
        'student_id' => $studentA->id,
        'subject_id' => $subjectAssigned->id,
        'class_id' => $classAssigned->id,
        'exam_type' => 'final',
        'semester' => 'current',
        'marks_obtained' => 66,
        'total_marks' => 100,
    ])->assertForbidden();

    $this->getJson('/api/scores/'.$scoreAssigned->id)->assertForbidden();
    $this->getJson('/api/scores/'.$scoreOther->id)->assertOk();
    $this->getJson('/api/scores/'.$scoreUnassigned->id)->assertOk();

    $this->getJson('/api/scores/class/'.$classAssigned->id)
        ->assertOk()
        ->assertJsonCount(1, 'scores')
        ->assertJsonPath('scores.0.id', $scoreOther->id);

    $this->getJson('/api/scores/student/'.$studentA->id)
        ->assertOk()
        ->assertJsonCount(1, 'scores')
        ->assertJsonPath('scores.0.id', $scoreOther->id);

    $this->putJson('/api/scores/'.$scoreOther->id, ['marks_obtained' => 77, 'total_marks' => 100])->assertOk();
    $this->putJson('/api/scores/'.$scoreAssigned->id, ['marks_obtained' => 77, 'total_marks' => 100])->assertForbidden();
});

test('students only see their own scores', function () {
    [
        'studentA' => $studentA,
        'studentB' => $studentB,
        'classAssigned' => $classAssigned,
        'classUnassigned' => $classUnassigned,
        'scoreAssigned' => $scoreAssigned,
        'scorePeer' => $scorePeer,
        'scoreOther' => $scoreOther,
    ] = scoreModeFixture();

    Sanctum::actingAs($studentA->user);

    $this->getJson('/api/scores/'.$scoreAssigned->id)->assertOk();
    $this->getJson('/api/scores/'.$scoreOther->id)->assertOk();
    $this->getJson('/api/scores/'.$scorePeer->id)->assertForbidden();
    $this->getJson('/api/scores/class/'.$classAssigned->id)
        ->assertOk()
        ->assertJsonCount(2, 'scores');
    $this->getJson('/api/scores/class/'.$classUnassigned->id)->assertForbidden();
    $this->getJson('/api/scores/student/'.$studentB->id)->assertForbidden();
});

test('cross-tenant score references are rejected', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'subjectAssigned' => $subjectAssigned,
        'studentA' => $studentA,
        'foreignClass' => $foreignClass,
        'foreignSubject' => $foreignSubject,
        'foreignStudent' => $foreignStudent,
        'foreignScore' => $foreignScore,
    ] = scoreModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(scoreModeHeader())
        ->postJson('/api/scores', [
            'student_id' => $studentA->id,
            'subject_id' => $foreignSubject->id,
            'class_id' => $classAssigned->id,
            'exam_type' => 'final',
            'semester' => 'current',
            'marks_obtained' => 70,
            'total_marks' => 100,
        ])->assertStatus(422);

    $this->withHeaders(scoreModeHeader())
        ->postJson('/api/scores', [
            'student_id' => $foreignStudent->id,
            'subject_id' => $subjectAssigned->id,
            'class_id' => $classAssigned->id,
            'exam_type' => 'final',
            'semester' => 'current',
            'marks_obtained' => 70,
            'total_marks' => 100,
        ])->assertStatus(422);

    $this->withHeaders(scoreModeHeader())
        ->postJson('/api/scores', [
            'student_id' => $studentA->id,
            'subject_id' => $subjectAssigned->id,
            'class_id' => $foreignClass->id,
            'exam_type' => 'final',
            'semester' => 'current',
            'marks_obtained' => 70,
            'total_marks' => 100,
        ])->assertStatus(422);

    $this->withHeaders(scoreModeHeader())->getJson('/api/scores/'.$foreignScore->id)->assertNotFound();
});

test('teacher mode does not change the admin role or account identity', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'subjectAssigned' => $subjectAssigned,
        'studentA2' => $studentA2,
    ] = scoreModeFixture();

    $tenantId = $admin->tenant_id;
    $userCount = User::where('tenant_id', $tenantId)->count();
    $teacherCount = Teacher::where('tenant_id', $tenantId)->count();
    $name = $admin->name;
    $email = $admin->email;

    Sanctum::actingAs($admin);

    $this->withHeaders(scoreModeHeader())
        ->postJson('/api/scores', [
            'student_id' => $studentA2->id,
            'subject_id' => $subjectAssigned->id,
            'class_id' => $classAssigned->id,
            'exam_type' => 'final',
            'semester' => 'current',
            'marks_obtained' => 88,
            'total_marks' => 100,
        ])->assertCreated();

    $admin->refresh();

    expect($admin->role)->toBe('admin')
        ->and($admin->name)->toBe($name)
        ->and($admin->email)->toBe($email)
        ->and($admin->tenant_id)->toBe($tenantId)
        ->and(User::where('tenant_id', $tenantId)->count())->toBe($userCount)
        ->and(Teacher::where('tenant_id', $tenantId)->count())->toBe($teacherCount);
});
