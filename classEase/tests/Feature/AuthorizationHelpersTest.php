<?php

use App\Models\Announcement;
use App\Models\classes;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Tenant;
use App\Models\User;
use App\Tenant\TenantContext;

function helperTeacher(string $suffix): Teacher
{
    $user = User::factory()->create(['role' => 'teacher']);

    return Teacher::create([
        'user_id' => $user->id,
        'first_name' => 'Helper',
        'middle_name' => '',
        'surname' => 'Teacher '.$suffix,
        'email' => "helper-teacher-{$suffix}@classease.com",
        'contact' => '9100000001',
        'designation' => 'Teacher',
        'monthly_salary' => 25000,
    ]);
}

function helperClass(string $suffix, ?int $teacherId = null): classes
{
    return classes::create([
        'class_teacher' => $teacherId,
        'class_name' => 'Helper Grade '.$suffix,
        'section' => 'A',
        'room_no' => '101',
    ]);
}

function helperSubject(int $classId, ?int $teacherId = null): Subject
{
    return Subject::create([
        'classId' => $classId,
        'subjectName' => 'Helper Subject',
        'teacherId' => $teacherId,
    ]);
}

test('authorizedClassIds includes classes taught via subject assignment', function () {
    $teacher = helperTeacher('subject');
    $class = helperClass('Subject');
    helperSubject($class->id, $teacher->id);

    expect($teacher->authorizedClassIds()->all())->toBe([$class->id]);
});

test('authorizedClassIds includes classes with class-teacher assignment', function () {
    $teacher = helperTeacher('class-teacher');
    $class = helperClass('ClassTeacher', $teacher->id);

    expect($teacher->authorizedClassIds()->all())->toBe([$class->id]);
});

test('authorizedClassIds deduplicates a class assigned through both relations', function () {
    $teacher = helperTeacher('union');
    $class = helperClass('Union', $teacher->id);
    helperSubject($class->id, $teacher->id);

    expect($teacher->authorizedClassIds()->all())->toBe([$class->id]);
});

test('authorizedClassIds returns mixed assignments without duplicates', function () {
    $teacher = helperTeacher('mixed');
    $classTeacherClass = helperClass('MixedA', $teacher->id);
    $subjectClass = helperClass('MixedB');
    helperSubject($subjectClass->id, $teacher->id);

    expect($teacher->authorizedClassIds()->all())
        ->toEqualCanonicalizing([$classTeacherClass->id, $subjectClass->id]);
});

test('authorizedClassIds ignores assignments belonging to another teacher', function () {
    $teacher = helperTeacher('own');
    $otherTeacher = helperTeacher('other');
    $otherClassTeacherClass = helperClass('OtherA', $otherTeacher->id);
    $otherSubjectClass = helperClass('OtherB');
    helperSubject($otherSubjectClass->id, $otherTeacher->id);

    expect($teacher->authorizedClassIds()->all())->toBe([]);
});

test('authorizedClassIds returns empty for a teacher with no assignments', function () {
    $teacher = helperTeacher('none');

    expect($teacher->authorizedClassIds()->all())->toBe([]);
});

test('authorizedClassIds excludes foreign-tenant assignments', function () {
    $defaultTenantId = TenantContext::id();
    $teacher = helperTeacher('tenant');

    $foreignTenant = Tenant::query()->create([
        'name' => 'Foreign Helper School',
        'slug' => 'foreign-helper-school',
    ]);
    TenantContext::set($foreignTenant->id);

    $foreignClass = helperClass('Foreign', $teacher->id);
    helperSubject($foreignClass->id, $teacher->id);

    TenantContext::set($defaultTenantId);

    expect($teacher->authorizedClassIds()->all())->toBe([]);
});

test('visibleToStudentClass returns general and own-class announcements only', function () {
    $ownClass = helperClass('Own');
    $otherClass = helperClass('Other');

    $general = Announcement::create(['class_id' => null, 'title' => 'General']);
    $own = Announcement::create(['class_id' => $ownClass->id, 'title' => 'Own class']);
    Announcement::create(['class_id' => $otherClass->id, 'title' => 'Other class']);

    $ids = Announcement::visibleToStudentClass($ownClass->id)
        ->orderBy('id')
        ->pluck('id')
        ->all();

    expect($ids)->toBe([$general->id, $own->id]);
});

test('visibleToStudentClass excludes foreign-tenant announcements', function () {
    $defaultTenantId = TenantContext::id();
    $ownClass = helperClass('Isolation');

    $own = Announcement::create(['class_id' => $ownClass->id, 'title' => 'Own tenant']);

    $foreignTenant = Tenant::query()->create([
        'name' => 'Foreign Announcement School',
        'slug' => 'foreign-announcement-school',
    ]);
    TenantContext::set($foreignTenant->id);

    Announcement::create(['class_id' => null, 'title' => 'Foreign tenant']);

    TenantContext::set($defaultTenantId);

    $ids = Announcement::visibleToStudentClass($ownClass->id)
        ->orderBy('id')
        ->pluck('id')
        ->all();

    expect($ids)->toBe([$own->id]);
});

test('isVisibleToStudentClass permits general and own class but rejects other class', function () {
    $ownClass = helperClass('PredicateOwn');
    $otherClass = helperClass('PredicateOther');

    $general = Announcement::create(['class_id' => null, 'title' => 'General']);
    $own = Announcement::create(['class_id' => $ownClass->id, 'title' => 'Own class']);
    $other = Announcement::create(['class_id' => $otherClass->id, 'title' => 'Other class']);

    expect($general->isVisibleToStudentClass($ownClass->id))->toBeTrue();
    expect($own->isVisibleToStudentClass($ownClass->id))->toBeTrue();
    expect($other->isVisibleToStudentClass($ownClass->id))->toBeFalse();
});
