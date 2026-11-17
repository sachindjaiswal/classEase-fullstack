<?php

use App\Models\classes;
use App\Models\Homework;
use App\Models\Score;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

function guardClass(): classes
{
    return classes::create([
        'class_name' => 'Grade 11',
        'section' => 'C',
        'room_no' => '301',
    ]);
}

function guardStudent(string $email, string $first, classes $class): Student
{
    $user = User::factory()->create([
        'role' => 'student',
        'email' => $email,
        'password' => 'guard-fixture-value',
    ]);

    return Student::create([
        'user_id' => $user->id,
        'classId' => $class->id,
        'firstName' => $first,
        'surname' => 'Guarder',
        'email' => $email,
        'password' => 'guard-fixture-value',
        'contact' => '8000000001',
        'parentContact' => '8000000002',
        'address' => 'Guard street 1',
    ]);
}

function guardSubject(classes $class): Subject
{
    return Subject::create([
        'classId' => $class->id,
        'subjectName' => 'Guarded Physics',
    ]);
}

function guardScore(Student $student, Subject $subject): Score
{
    return Score::create([
        'student_id' => $student->id,
        'subject_id' => $subject->id,
        'class_id' => $student->classId,
        'exam_type' => 'midterm',
        'semester' => 'current',
        'marks_obtained' => 80,
        'total_marks' => 100,
    ]);
}

function guardHomework(Student $student, Subject $subject): Homework
{
    return Homework::create([
        'class_id' => $student->classId,
        'subject_id' => $subject->id,
        'title' => 'Guarded homework',
        'assigned_date' => '2026-11-01',
        'due_date' => '2026-11-10',
    ]);
}

test('student can access their own student profile', function () {
    $class = guardClass();
    $student = guardStudent('guard-own@classease.test', 'Own', $class);

    Sanctum::actingAs($student->user);

    $json = $this->getJson("/api/student/{$student->id}")
        ->assertOk()
        ->json();

    expect($json['student'])
        ->toHaveKey('firstName', 'Own')
        ->and($json['student']['id'])->toBe($student->id);
});

test('student cannot access another student profile within the same tenant', function () {
    $class = guardClass();
    $own = guardStudent('guard-a@classease.test', 'Alice', $class);
    $other = guardStudent('guard-b@classease.test', 'Bob', $class);

    Sanctum::actingAs($own->user);

    $this->getJson("/api/student/{$other->id}")->assertForbidden();
});

test('student cannot access another student subjects', function () {
    $class = guardClass();
    $own = guardStudent('guard-a2@classease.test', 'Alice', $class);
    $other = guardStudent('guard-b2@classease.test', 'Bob', $class);
    guardSubject($class);

    Sanctum::actingAs($own->user);

    $this->getJson("/api/student/{$other->id}/subjects")->assertForbidden();
});

test('student cannot access another student scores', function () {
    $class = guardClass();
    $own = guardStudent('guard-a3@classease.test', 'Alice', $class);
    $other = guardStudent('guard-b3@classease.test', 'Bob', $class);
    guardScore($other, guardSubject($class));

    Sanctum::actingAs($own->user);

    $this->getJson("/api/scores/student/{$other->id}")->assertForbidden();
});

test('student cannot access another student homework', function () {
    $class = guardClass();
    $own = guardStudent('guard-a4@classease.test', 'Alice', $class);
    $other = guardStudent('guard-b4@classease.test', 'Bob', $class);
    guardHomework($other, guardSubject($class));

    Sanctum::actingAs($own->user);

    $this->getJson("/api/homework/student/{$other->id}")->assertForbidden();
});

test('student can still access their own subjects scores and homework', function () {
    $class = guardClass();
    $student = guardStudent('guard-ownfull@classease.test', 'Own', $class);
    $subject = guardSubject($class);
    guardScore($student, $subject);
    guardHomework($student, $subject);

    Sanctum::actingAs($student->user);

    $this->getJson("/api/student/{$student->id}/subjects")->assertOk();
    $this->getJson("/api/scores/student/{$student->id}")->assertOk();
    $this->getJson("/api/homework/student/{$student->id}")->assertOk();
});

test('admin can access any student profile subjects scores and homework', function () {
    $class = guardClass();
    guardStudent('guard-a5@classease.test', 'Alice', $class);
    $other = guardStudent('guard-b5@classease.test', 'Bob', $class);
    $subject = guardSubject($class);
    guardScore($other, $subject);
    guardHomework($other, $subject);

    Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

    $this->getJson("/api/student/{$other->id}")->assertOk();
    $this->getJson("/api/student/{$other->id}/subjects")->assertOk();
    $this->getJson("/api/scores/student/{$other->id}")->assertOk();
    $this->getJson("/api/homework/student/{$other->id}")->assertOk();
});

test('teacher can access student profile subjects scores and homework', function () {
    $class = guardClass();
    guardStudent('guard-a6@classease.test', 'Alice', $class);
    $other = guardStudent('guard-b6@classease.test', 'Bob', $class);
    $subject = guardSubject($class);
    guardScore($other, $subject);
    guardHomework($other, $subject);

    $user = User::factory()->create(['role' => 'teacher']);
    $teacher = Teacher::create([
        'user_id' => $user->id,
        'email' => $user->email,
        'first_name' => 'Tina',
        'middle_name' => '',
        'surname' => 'Guarder',
        'contact' => '8000000003',
        'designation' => 'Physics',
        'monthly_salary' => 30000,
    ]);
    $subject->update(['teacherId' => $teacher->id]);

    Sanctum::actingAs($user);

    $this->getJson("/api/student/{$other->id}")->assertOk();
    $this->getJson("/api/student/{$other->id}/subjects")->assertOk();
    $this->getJson("/api/scores/student/{$other->id}")->assertOk();
    $this->getJson("/api/homework/student/{$other->id}")->assertOk();
});

test('student cannot read a foreign tenant student profile', function () {
    $class = guardClass();
    $own = guardStudent('guard-a7@classease.test', 'Alice', $class);

    $previous = App\Tenant\TenantContext::id();
    $foreignTenant = Tenant::query()->create(['name' => 'Guard Foreign', 'slug' => 'guard-foreign']);
    App\Tenant\TenantContext::set((int) $foreignTenant->id);
    $foreign = guardStudent('guard-f7@classease.test', 'Zoe', $class);
    App\Tenant\TenantContext::set($previous);

    Sanctum::actingAs($own->user);

    $this->getJson("/api/student/{$foreign->id}")->assertNotFound();
});

test('unauthenticated student profile requests are rejected', function () {
    $class = guardClass();
    $student = guardStudent('guard-a8@classease.test', 'Alice', $class);

    $this->getJson("/api/student/{$student->id}")->assertUnauthorized();
});
