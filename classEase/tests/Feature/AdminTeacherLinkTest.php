<?php

use App\Models\Teacher;
use App\Models\Tenant;
use App\Models\User;
use App\Tenant\TenantContext;
use Illuminate\Support\Facades\Hash;

function adminLinkAdmin(array $overrides = []): User
{
    return User::factory()->create(array_merge(['role' => 'admin'], $overrides));
}

function adminLinkToken(User $user): string
{
    return $user->createToken('admin-teacher-link-test')->plainTextToken;
}

function adminLinkPayload(array $overrides = []): array
{
    return array_merge([
        'first_name' => 'Amina',
        'middle_name' => 'R',
        'surname' => 'Khan',
        'contact' => '9876543210',
        'designation' => 'Principal',
        'monthly_salary' => 50000,
    ], $overrides);
}

function adminLinkTeacherFor(User $user, array $overrides = []): Teacher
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

function adminLinkPlatformAdmin(): User
{
    $previous = TenantContext::id();
    TenantContext::set(null);

    $user = User::factory()->create([
        'role' => 'platform_admin',
        'tenant_id' => null,
    ]);

    TenantContext::set($previous);

    return $user;
}

test('a tenant admin can link a teacher profile to their own account', function () {
    $admin = adminLinkAdmin();
    $token = adminLinkToken($admin);

    $response = $this->withToken($token)
        ->postJson('/api/teachers/me', adminLinkPayload())
        ->assertCreated()
        ->assertJsonPath('message', 'Teacher profile linked successfully.')
        ->assertJsonPath('teacher.email', $admin->email)
        ->assertJsonPath('teacher.first_name', 'Amina')
        ->assertJsonPath('teacher.tenant_id', $admin->tenant_id);

    $teacher = Teacher::where('user_id', $admin->id)->first();

    expect($teacher)->not->toBeNull()
        ->and($teacher->id)->toBe($response->json('teacher.id'))
        ->and((int) $teacher->user_id)->toBe((int) $admin->id)
        ->and((int) $teacher->tenant_id)->toBe((int) $admin->tenant_id);
});

test('linking keeps the admin identity and creates no second user', function () {
    $admin = adminLinkAdmin();
    $originalEmail = $admin->email;
    $originalPassword = $admin->password;
    $userCount = User::count();

    $this->withToken(adminLinkToken($admin))
        ->postJson('/api/teachers/me', adminLinkPayload())
        ->assertCreated();

    $admin->refresh();

    expect(User::count())->toBe($userCount)
        ->and($admin->role)->toBe('admin')
        ->and($admin->email)->toBe($originalEmail)
        ->and($admin->password)->toBe($originalPassword)
        ->and(Hash::check('password', $admin->password))->toBeTrue();
});

test('linking keeps the existing sanctum token valid', function () {
    $admin = adminLinkAdmin();
    $token = adminLinkToken($admin);

    $this->withToken($token)
        ->postJson('/api/teachers/me', adminLinkPayload())
        ->assertCreated();

    auth()->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('user.id', $admin->id);
});

test('repeating the link request does not create a duplicate profile', function () {
    $admin = adminLinkAdmin();
    $token = adminLinkToken($admin);

    $teacherId = $this->withToken($token)
        ->postJson('/api/teachers/me', adminLinkPayload())
        ->assertCreated()
        ->json('teacher.id');

    auth()->forgetGuards();

    $this->withToken($token)
        ->postJson('/api/teachers/me', adminLinkPayload())
        ->assertOk()
        ->assertJsonPath('teacher.id', $teacherId);

    expect(Teacher::withTrashed()->where('user_id', $admin->id)->count())->toBe(1);
});

test('a soft deleted teacher profile produces a conflict instead of a duplicate', function () {
    $admin = adminLinkAdmin();
    $teacher = adminLinkTeacherFor($admin);
    $teacher->delete();

    $this->withToken(adminLinkToken($admin))
        ->postJson('/api/teachers/me', adminLinkPayload())
        ->assertStatus(409)
        ->assertJsonPath('message', 'A deleted teacher profile exists for this account. Restore it before linking again.');

    expect(Teacher::withTrashed()->where('user_id', $admin->id)->count())->toBe(1)
        ->and(Teacher::where('user_id', $admin->id)->exists())->toBeFalse();
});

test('linking validates the required teacher profile fields', function () {
    $admin = adminLinkAdmin();

    $this->withToken(adminLinkToken($admin))
        ->postJson('/api/teachers/me', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'first_name',
            'surname',
            'contact',
            'designation',
            'monthly_salary',
        ]);

    expect(Teacher::where('user_id', $admin->id)->exists())->toBeFalse();
});

test('linking rejects a negative monthly salary', function () {
    $admin = adminLinkAdmin();

    $this->withToken(adminLinkToken($admin))
        ->postJson('/api/teachers/me', adminLinkPayload(['monthly_salary' => -1]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['monthly_salary']);

    expect(Teacher::where('user_id', $admin->id)->exists())->toBeFalse();
});

test('a platform admin cannot link a teacher profile', function () {
    $platform = adminLinkPlatformAdmin();
    TenantContext::clear();

    $this->withToken(adminLinkToken($platform))
        ->postJson('/api/teachers/me', adminLinkPayload())
        ->assertForbidden();

    expect(Teacher::where('user_id', $platform->id)->exists())->toBeFalse();
});

test('the admin keeps admin-only access after linking', function () {
    $admin = adminLinkAdmin();
    $token = adminLinkToken($admin);

    $this->withToken($token)
        ->postJson('/api/teachers/me', adminLinkPayload())
        ->assertCreated();

    auth()->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/classes')
        ->assertOk();
});

test('crafted identity fields cannot change the linked identity', function () {
    $admin = adminLinkAdmin();
    $originalEmail = $admin->email;
    $otherAdmin = adminLinkAdmin(['email' => 'other-admin@example.test']);
    $foreignTenant = Tenant::query()->create([
        'name' => 'Foreign School',
        'slug' => 'admin-link-foreign-school',
    ]);

    $this->withToken(adminLinkToken($admin))
        ->postJson('/api/teachers/me', adminLinkPayload([
            'user_id' => $otherAdmin->id,
            'tenant_id' => $foreignTenant->id,
            'role' => 'teacher',
            'email' => 'attacker@example.test',
            'password' => 'changed-password',
        ]))
        ->assertCreated();

    $teacher = Teacher::where('user_id', $admin->id)->first();
    $admin->refresh();

    expect($teacher)->not->toBeNull()
        ->and((int) $teacher->tenant_id)->toBe((int) $admin->tenant_id)
        ->and($teacher->email)->toBe($originalEmail)
        ->and($admin->email)->toBe($originalEmail)
        ->and($admin->role)->toBe('admin')
        ->and(Hash::check('password', $admin->password))->toBeTrue()
        ->and(Teacher::where('user_id', $otherAdmin->id)->exists())->toBeFalse();
});

test('deleting an admin owned teacher profile is rejected without deleting the admin', function () {
    $admin = adminLinkAdmin();
    $teacher = adminLinkTeacherFor($admin);
    $token = adminLinkToken($admin);

    $this->withToken($token)
        ->deleteJson("/api/teachers/{$teacher->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Teacher profiles linked to an admin account cannot be deleted.');

    expect(User::find($admin->id))->not->toBeNull()
        ->and(Teacher::find($teacher->id))->not->toBeNull();

    auth()->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/me')
        ->assertOk();
});

test('updating an admin owned teacher profile cannot change the admin identity', function () {
    $admin = adminLinkAdmin(['name' => 'Original Admin']);
    $original = [
        'name' => $admin->name,
        'email' => $admin->email,
        'password' => $admin->password,
        'role' => $admin->role,
        'tenant_id' => $admin->tenant_id,
    ];
    $teacher = adminLinkTeacherFor($admin);
    $token = adminLinkToken($admin);

    $this->withToken($token)
        ->putJson("/api/teachers/{$teacher->id}", [
            'first_name' => 'Changed',
            'middle_name' => 'X',
            'surname' => 'Name',
            'email' => 'changed-admin-teacher@example.test',
            'password' => 'changed-secret',
            'contact' => '9111111111',
            'designation' => 'Senior Teacher',
            'monthly_salary' => 61000,
        ])
        ->assertOk();

    $teacher->refresh();
    $admin->refresh();

    expect($teacher->first_name)->toBe('Changed')
        ->and($teacher->middle_name)->toBe('X')
        ->and($teacher->surname)->toBe('Name')
        ->and($teacher->contact)->toBe('9111111111')
        ->and($teacher->designation)->toBe('Senior Teacher')
        ->and((int) $teacher->monthly_salary)->toBe(61000)
        ->and($admin->name)->toBe($original['name'])
        ->and($admin->email)->toBe($original['email'])
        ->and($admin->password)->toBe($original['password'])
        ->and($admin->role)->toBe($original['role'])
        ->and((int) $admin->tenant_id)->toBe((int) $original['tenant_id'])
        ->and(Hash::check('password', $admin->password))->toBeTrue();

    auth()->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('user.id', $admin->id);
});

test('ordinary teacher updates still change their linked user identity', function () {
    $admin = adminLinkAdmin();
    $token = adminLinkToken($admin);
    $teacherUser = User::factory()->create([
        'role' => 'teacher',
        'name' => 'Old Teacher',
        'email' => 'old-teacher@example.test',
        'password' => Hash::make('old-secret'),
    ]);
    $teacher = adminLinkTeacherFor($teacherUser);

    $this->withToken($token)
        ->putJson("/api/teachers/{$teacher->id}", [
            'first_name' => 'New',
            'middle_name' => '',
            'surname' => 'Teacher',
            'email' => 'new-teacher@example.test',
            'password' => 'new-secret',
            'contact' => '9222222222',
            'designation' => 'Mathematics',
            'monthly_salary' => 42000,
        ])
        ->assertOk();

    $teacherUser->refresh();
    $teacher->refresh();

    expect($teacherUser->name)->toBe('New Teacher')
        ->and($teacherUser->email)->toBe('new-teacher@example.test')
        ->and(Hash::check('new-secret', $teacherUser->password))->toBeTrue()
        ->and($teacherUser->role)->toBe('teacher')
        ->and($teacher->email)->toBe('new-teacher@example.test')
        ->and($teacher->first_name)->toBe('New')
        ->and($teacher->surname)->toBe('Teacher');
});

test('ordinary teacher registration and deletion still work', function () {
    $admin = adminLinkAdmin();
    $token = adminLinkToken($admin);

    $teacherId = $this->withToken($token)
        ->postJson('/api/teachers', [
            'first_name' => 'Normal',
            'middle_name' => '',
            'surname' => 'Teacher',
            'email' => 'normal-teacher@example.test',
            'password' => 'secret123',
            'contact' => '9000000000',
            'designation' => 'Science',
            'monthly_salary' => 30000,
        ])
        ->assertCreated()
        ->json('teacher.id');

    auth()->forgetGuards();

    $this->withToken($token)
        ->deleteJson("/api/teachers/{$teacherId}")
        ->assertOk();

    expect(Teacher::withTrashed()->find($teacherId))->toBeNull()
        ->and(User::where('email', 'normal-teacher@example.test')->exists())->toBeFalse();
});
