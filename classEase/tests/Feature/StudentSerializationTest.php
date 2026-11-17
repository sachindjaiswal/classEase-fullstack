<?php

use App\Models\classes;
use App\Models\Student;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

function serializationAdmin(): User
{
    return User::factory()->create(['role' => 'admin']);
}

function serializationClass(): classes
{
    return classes::create([
        'class_name' => 'Grade 9',
        'section' => 'B',
        'room_no' => '204',
    ]);
}

function serializationStudent(classes $class): Student
{
    $user = User::factory()->create([
        'role' => 'student',
        'email' => 'asha.serialize@classease.test',
        'password' => 'serialization-fixture-value',
    ]);

    return Student::create([
        'user_id' => $user->id,
        'classId' => $class->id,
        'firstName' => 'Asha',
        'middleName' => 'P',
        'surname' => 'Nair',
        'email' => 'asha.serialize@classease.test',
        'password' => 'serialization-fixture-value',
        'contact' => '9000000001',
        'parentContact' => '9000000002',
        'address' => 'Serialization street 1',
    ]);
}

test('student model serialization never includes the password field', function () {
    $class = serializationClass();
    $student = serializationStudent($class);

    $array = $student->toArray();

    expect($array)
        ->not->toHaveKey('password')
        ->not->toHaveKey('user_id')
        ->and($array)
        ->toHaveKey('firstName')
        ->toHaveKey('surname')
        ->toHaveKey('email')
        ->toHaveKey('contact');
});

test('single student api response does not expose the password field', function () {
    $class = serializationClass();
    $student = serializationStudent($class);

    Sanctum::actingAs(serializationAdmin());

    $json = $this->getJson("/api/student/{$student->id}")
        ->assertOk()
        ->json();

    expect($json['student'])
        ->not->toHaveKey('password')
        ->and($json['student'])
        ->toHaveKey('firstName')
        ->toHaveKey('surname')
        ->toHaveKey('email')
        ->toHaveKey('contact')
        ->and($json['student']['class'])
        ->toHaveKey('class_name');
});

test('student roster response does not expose the password field', function () {
    $class = serializationClass();
    serializationStudent($class);

    Sanctum::actingAs(serializationAdmin());

    $json = $this->getJson("/api/student/class/{$class->id}")
        ->assertOk()
        ->json();

    expect($json)
        ->toBeArray()
        ->not->toBeEmpty()
        ->and($json[0])
        ->not->toHaveKey('password')
        ->and($json[0])
        ->toHaveKey('firstName')
        ->toHaveKey('surname');
});

test('creating a student returns a payload without the password field', function () {
    $class = serializationClass();

    Sanctum::actingAs(serializationAdmin());

    $json = $this->postJson('/api/students', [
        'classId' => $class->id,
        'firstName' => 'Vikram',
        'surname' => 'Rao',
        'email' => 'vikram.serialize@classease.test',
        'password' => 'vikram-serialization-fixture',
        'contact' => '9000000003',
        'parentContact' => '9000000004',
        'address' => 'Serialization street 2',
    ])->assertCreated()
        ->json();

    expect($json['student'])
        ->not->toHaveKey('password')
        ->and($json['student'])
        ->toHaveKey('firstName')
        ->toHaveKey('surname')
        ->toHaveKey('email');
});
