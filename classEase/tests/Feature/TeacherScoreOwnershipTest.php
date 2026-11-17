<?php

use App\Models\classes;
use App\Models\Score;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Tenant;
use App\Models\User;
use App\Tenant\TenantContext;
use Laravel\Sanctum\Sanctum;

function scoreOwnClass(): classes
{
    return classes::create([
        'class_name' => 'Grade 12',
        'section' => 'D',
        'room_no' => '401',
    ]);
}

function scoreOwnStudent(classes $class, string $email): Student
{
    $user = User::factory()->create(['role' => 'student', 'email' => $email]);

    return Student::create([
        'user_id' => $user->id,
        'classId' => $class->id,
        'firstName' => 'Sana',
        'surname' => 'Scorer',
        'email' => $email,
        'password' => 'score-fixture-value',
        'contact' => '7000000001',
        'parentContact' => '7000000002',
        'address' => 'Score street 1',
    ]);
}

function scoreOwnTeacher(string $email): array
{
    $user = User::factory()->create(['role' => 'teacher', 'email' => $email]);
    $teacher = Teacher::create([
        'user_id' => $user->id,
        'email' => $email,
        'first_name' => 'Teo',
        'middle_name' => '',
        'surname' => 'Scorer',
        'contact' => '7000000003',
        'designation' => 'Mathematics',
        'monthly_salary' => 40000,
    ]);

    return [$user, $teacher];
}

function scoreOwnSubject(classes $class, ?Teacher $teacher = null, string $name = 'Scored Maths'): Subject
{
    return Subject::create([
        'classId' => $class->id,
        'subjectName' => $name,
        'teacherId' => $teacher?->id,
    ]);
}

function scoreOwnPayload(Student $student, Subject $subject): array
{
    return [
        'student_id' => $student->id,
        'subject_id' => $subject->id,
        'class_id' => $student->classId,
        'exam_type' => 'midterm',
        'semester' => 'current',
        'marks_obtained' => 75,
        'total_marks' => 100,
    ];
}

test('teacher can record a score for a subject they teach', function () {
    $class = scoreOwnClass();
    $student = scoreOwnStudent($class, 'score-own-student@classease.test');
    [$user, $teacher] = scoreOwnTeacher('score-own-teacher@classease.test');
    $subject = scoreOwnSubject($class, $teacher);

    Sanctum::actingAs($user);

    $this->postJson('/api/scores', scoreOwnPayload($student, $subject))->assertCreated();
});

test('teacher cannot record a score for a subject they do not teach', function () {
    $class = scoreOwnClass();
    $student = scoreOwnStudent($class, 'score-student-b@classease.test');
    [$user] = scoreOwnTeacher('score-teacher-a@classease.test');
    $subject = scoreOwnSubject($class, null, 'Foreign Subject');

    Sanctum::actingAs($user);

    $this->postJson('/api/scores', scoreOwnPayload($student, $subject))->assertForbidden();
});

test('teacher cannot update a score for a subject they do not teach', function () {
    $class = scoreOwnClass();
    $student = scoreOwnStudent($class, 'score-student-c@classease.test');
    [$user] = scoreOwnTeacher('score-teacher-c@classease.test');
    $subject = scoreOwnSubject($class, null, 'Foreign Subject C');
    $score = Score::create(scoreOwnPayload($student, $subject));

    Sanctum::actingAs($user);

    $this->putJson("/api/scores/{$score->id}", ['marks_obtained' => 95, 'total_marks' => 100])->assertForbidden();
});

test('teacher cannot delete a score for a subject they do not teach', function () {
    $class = scoreOwnClass();
    $student = scoreOwnStudent($class, 'score-student-d@classease.test');
    [$user] = scoreOwnTeacher('score-teacher-d@classease.test');
    $subject = scoreOwnSubject($class, null, 'Foreign Subject D');
    $score = Score::create(scoreOwnPayload($student, $subject));

    Sanctum::actingAs($user);

    $this->deleteJson("/api/scores/{$score->id}")->assertForbidden();
});

test('teacher can update and delete scores for subjects they teach', function () {
    $class = scoreOwnClass();
    $student = scoreOwnStudent($class, 'score-own-e@classease.test');
    [$user, $teacher] = scoreOwnTeacher('score-teacher-e@classease.test');
    $subject = scoreOwnSubject($class, $teacher);
    $score = Score::create(scoreOwnPayload($student, $subject));

    Sanctum::actingAs($user);

    $this->putJson("/api/scores/{$score->id}", ['marks_obtained' => 95, 'total_marks' => 100])->assertOk();
    $this->deleteJson("/api/scores/{$score->id}")->assertOk();
});

test('admin can record update and delete scores for any subject', function () {
    $class = scoreOwnClass();
    $student = scoreOwnStudent($class, 'score-admin-f@classease.test');
    $subject = scoreOwnSubject($class, null, 'Admin Subject');

    Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

    $created = $this->postJson('/api/scores', scoreOwnPayload($student, $subject))
        ->assertCreated()
        ->json('score.id');

    $this->putJson("/api/scores/{$created}", ['marks_obtained' => 99, 'total_marks' => 100])->assertOk();
    $this->deleteJson("/api/scores/{$created}")->assertOk();
});

test('unauthenticated score writes are rejected', function () {
    $class = scoreOwnClass();
    $student = scoreOwnStudent($class, 'score-student-g@classease.test');
    $subject = scoreOwnSubject($class);

    $this->postJson('/api/scores', scoreOwnPayload($student, $subject))->assertUnauthorized();
});

test('score writes cannot reference another tenant subject', function () {
    $class = scoreOwnClass();
    $student = scoreOwnStudent($class, 'score-student-h@classease.test');
    [$user, $teacher] = scoreOwnTeacher('score-teacher-h@classease.test');

    $previous = TenantContext::id();
    $foreign = Tenant::query()->create(['name' => 'Score Foreign', 'slug' => 'score-foreign']);
    TenantContext::set((int) $foreign->id);
    $foreignSubject = scoreOwnSubject($class, $teacher, 'Foreign Tenant Subject');
    TenantContext::set($previous);

    Sanctum::actingAs($user);

    $this->postJson('/api/scores', scoreOwnPayload($student, $foreignSubject))->assertStatus(422);
});
