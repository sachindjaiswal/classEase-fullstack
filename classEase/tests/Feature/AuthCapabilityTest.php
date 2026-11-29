<?php

use App\Models\Teacher;
use App\Models\Tenant;
use App\Models\User;
use App\Tenant\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    Cache::store(config('cache.limiter'))->flush();
});

function authCapUser(string $role, array $overrides = []): User
{
    if ($role === 'platform_admin') {
        $previous = TenantContext::id();
        TenantContext::set(null);

        $user = User::factory()->create(array_merge([
            'role' => $role,
            'tenant_id' => null,
        ], $overrides));

        TenantContext::set($previous);

        return $user;
    }

    return User::factory()->create(array_merge(['role' => $role], $overrides));
}

function authCapTeacherFor(User $user, array $overrides = []): Teacher
{
    return Teacher::create(array_merge([
        'user_id' => $user->id,
        'email' => $user->email,
        'first_name' => 'Amina',
        'middle_name' => 'R',
        'surname' => 'Khan',
        'contact' => '9876543210',
        'designation' => 'Principal',
        'monthly_salary' => 50000,
    ], $overrides));
}

function authCapToken(User $user): string
{
    return $user->createToken('auth-capability-test')->plainTextToken;
}

test('admin without teacher profile gets false and null on login', function () {
    $admin = authCapUser('admin');

    $this->postJson('/api/login', [
        'email' => $admin->email,
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonStructure(['teacher_capability', 'teacher'])
        ->assertJsonPath('user.role', 'admin')
        ->assertJsonPath('teacher_capability', false)
        ->assertJsonPath('teacher', null);
});

test('admin without teacher profile gets false and null on me', function () {
    $admin = authCapUser('admin');

    auth()->forgetGuards();

    $this->withToken(authCapToken($admin))
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonStructure(['teacher_capability', 'teacher'])
        ->assertJsonPath('user.role', 'admin')
        ->assertJsonPath('teacher_capability', false)
        ->assertJsonPath('teacher', null);
});

test('admin with active teacher profile gets true and the profile on login', function () {
    $admin = authCapUser('admin');
    $teacher = authCapTeacherFor($admin, [
        'email' => 'teacher-profile@auth-capability.test',
        'monthly_salary' => 77777,
    ]);

    $this->postJson('/api/login', [
        'email' => $admin->email,
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('user.role', 'admin')
        ->assertJsonPath('teacher_capability', true)
        ->assertJsonPath('teacher.id', $teacher->id)
        ->assertJsonPath('teacher.first_name', 'Amina')
        ->assertJsonPath('teacher.middle_name', 'R')
        ->assertJsonPath('teacher.surname', 'Khan')
        ->assertJsonPath('teacher.contact', '9876543210')
        ->assertJsonPath('teacher.designation', 'Principal');
});

test('admin with active teacher profile gets the same capability on me', function () {
    $admin = authCapUser('admin');
    $teacher = authCapTeacherFor($admin);

    auth()->forgetGuards();

    $this->withToken(authCapToken($admin))
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('user.role', 'admin')
        ->assertJsonPath('teacher_capability', true)
        ->assertJsonPath('teacher.id', $teacher->id)
        ->assertJsonPath('teacher.first_name', 'Amina');
});

test('ordinary teacher with active profile gets true on login and me', function () {
    $teacherUser = authCapUser('teacher');
    $teacher = authCapTeacherFor($teacherUser);

    $login = $this->postJson('/api/login', [
        'email' => $teacherUser->email,
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('user.role', 'teacher')
        ->assertJsonPath('teacher_capability', true)
        ->assertJsonPath('teacher.id', $teacher->id);

    auth()->forgetGuards();

    $this->withToken($login->json('token'))
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('user.role', 'teacher')
        ->assertJsonPath('teacher_capability', true)
        ->assertJsonPath('teacher.id', $teacher->id);
});

test('ordinary teacher without active profile gets false on login and me', function () {
    $teacherUser = authCapUser('teacher');

    $login = $this->postJson('/api/login', [
        'email' => $teacherUser->email,
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('user.role', 'teacher')
        ->assertJsonPath('teacher_capability', false)
        ->assertJsonPath('teacher', null);

    auth()->forgetGuards();

    $this->withToken($login->json('token'))
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('teacher_capability', false)
        ->assertJsonPath('teacher', null);
});

test('student gets false on login and me', function () {
    $student = authCapUser('student');

    $login = $this->postJson('/api/login', [
        'email' => $student->email,
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('user.role', 'student')
        ->assertJsonPath('teacher_capability', false)
        ->assertJsonPath('teacher', null);

    auth()->forgetGuards();

    $this->withToken($login->json('token'))
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('teacher_capability', false)
        ->assertJsonPath('teacher', null);
});

test('platform admin gets false on login and me', function () {
    $platformAdmin = authCapUser('platform_admin');

    $login = $this->postJson('/api/login', [
        'email' => $platformAdmin->email,
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('user.role', 'platform_admin')
        ->assertJsonPath('teacher_capability', false)
        ->assertJsonPath('teacher', null);

    auth()->forgetGuards();
    TenantContext::clear();

    $this->withToken($login->json('token'))
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('teacher_capability', false)
        ->assertJsonPath('teacher', null);
});

test('soft deleted teacher profile does not grant capability', function () {
    $admin = authCapUser('admin');
    $teacher = authCapTeacherFor($admin);
    $teacher->delete();

    $login = $this->postJson('/api/login', [
        'email' => $admin->email,
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('teacher_capability', false)
        ->assertJsonPath('teacher', null);

    auth()->forgetGuards();

    $this->withToken($login->json('token'))
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('teacher_capability', false)
        ->assertJsonPath('teacher', null);
});

test('teacher profile from another tenant is never returned', function () {
    $admin = authCapUser('admin');
    $defaultTenant = TenantContext::id();

    $otherTenant = Tenant::create([
        'name' => 'Other School',
        'slug' => 'other-school',
    ]);

    TenantContext::set($otherTenant->id);
    $teacher = authCapTeacherFor($admin);
    TenantContext::set($defaultTenant);

    expect((int) $teacher->tenant_id)->toBe((int) $otherTenant->id)
        ->and((int) $teacher->user_id)->toBe((int) $admin->id);

    $login = $this->postJson('/api/login', [
        'email' => $admin->email,
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('teacher_capability', false)
        ->assertJsonPath('teacher', null);

    auth()->forgetGuards();

    $this->withToken($login->json('token'))
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('teacher_capability', false)
        ->assertJsonPath('teacher', null);
});

test('teacher response is curated and excludes sensitive attributes', function () {
    $admin = authCapUser('admin');
    $teacher = authCapTeacherFor($admin, [
        'email' => 'private-teacher-email@auth-capability.test',
        'monthly_salary' => 77777,
    ]);

    $response = $this->postJson('/api/login', [
        'email' => $admin->email,
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonStructure([
            'teacher' => [
                'id',
                'first_name',
                'middle_name',
                'surname',
                'contact',
                'designation',
            ],
        ]);

    $teacherPayload = $response->json('teacher');

    expect(array_keys($teacherPayload))->toEqualCanonicalizing([
        'id',
        'first_name',
        'middle_name',
        'surname',
        'contact',
        'designation',
    ])
        ->and($response->json('teacher.id'))->toBe($teacher->id)
        ->and(array_key_exists('email', $teacherPayload))->toBeFalse()
        ->and(array_key_exists('monthly_salary', $teacherPayload))->toBeFalse()
        ->and(array_key_exists('user_id', $teacherPayload))->toBeFalse()
        ->and(array_key_exists('tenant_id', $teacherPayload))->toBeFalse()
        ->and(array_key_exists('deleted_at', $teacherPayload))->toBeFalse()
        ->and(array_key_exists('created_at', $teacherPayload))->toBeFalse()
        ->and(array_key_exists('updated_at', $teacherPayload))->toBeFalse();
});

test('login keeps the admin role identity and token behavior unchanged', function () {
    $admin = authCapUser('admin');
    $teacher = authCapTeacherFor($admin);
    $userCount = User::count();
    $passwordHash = $admin->password;
    $originalEmail = $admin->email;

    $login = $this->postJson('/api/login', [
        'email' => $admin->email,
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('user.id', $admin->id)
        ->assertJsonPath('user.email', $admin->email)
        ->assertJsonPath('user.role', 'admin')
        ->assertJsonPath('teacher.id', $teacher->id);

    expect($login->json('token'))->toBeString()->not->toBeEmpty()
        ->and(User::count())->toBe($userCount);

    $admin->refresh();

    expect($admin->role)->toBe('admin')
        ->and($admin->email)->toBe($originalEmail)
        ->and($admin->password)->toBe($passwordHash)
        ->and(Hash::check('password', $admin->password))->toBeTrue();

    auth()->forgetGuards();

    $this->withToken($login->json('token'))
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('user.id', $admin->id)
        ->assertJsonPath('user.role', 'admin')
        ->assertJsonPath('teacher.id', $teacher->id);
});

test('student registration includes false capability and null teacher', function () {
    $response = $this->postJson('/api/register', [
        'name' => 'New Student',
        'email' => 'new-student@auth-capability.test',
        'password' => 'password',
        'password_confirmation' => 'password',
        'tenant_slug' => 'test-school',
    ])
        ->assertCreated()
        ->assertJsonPath('user.role', 'student')
        ->assertJsonStructure(['teacher_capability', 'teacher'])
        ->assertJsonPath('teacher_capability', false)
        ->assertJsonPath('teacher', null);

    expect($response->json('token'))->toBeString()->not->toBeEmpty();
});
