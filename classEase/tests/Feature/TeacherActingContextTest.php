<?php

use App\Models\classes;
use App\Models\Teacher;
use App\Models\Tenant;
use App\Models\User;
use App\Tenant\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::middleware(['auth:sanctum', 'resolve-tenant', 'acting-context'])
        ->get('/api/testing/acting-context', function (Request $request) {
            return response()->json([
                'acting_as' => $request->attributes->get('acting_as'),
                'teacher_id' => $request->attributes->get('acting_teacher_id'),
            ]);
        });
});

function actingCtxUser(string $role, array $overrides = []): User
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

function actingCtxTeacherFor(User $user, array $overrides = []): Teacher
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

function actingCtxToken(User $user): string
{
    return $user->createToken('teacher-acting-context-test')->plainTextToken;
}

function actingCtxHeader(string $value = 'teacher'): array
{
    return ['X-ClassEase-Acting-As' => $value];
}

test('an admin with an active same-tenant teacher profile resolves teacher context', function () {
    $admin = actingCtxUser('admin');
    $teacher = actingCtxTeacherFor($admin);

    $this->withToken(actingCtxToken($admin))
        ->withHeaders(actingCtxHeader())
        ->getJson('/api/testing/acting-context')
        ->assertOk()
        ->assertJsonPath('acting_as', 'teacher')
        ->assertJsonPath('teacher_id', $teacher->id);
});

test('an admin without a teacher profile is rejected', function () {
    $admin = actingCtxUser('admin');

    $this->withToken(actingCtxToken($admin))
        ->withHeaders(actingCtxHeader())
        ->getJson('/api/testing/acting-context')
        ->assertForbidden();
});

test('an admin with a soft-deleted teacher profile is rejected', function () {
    $admin = actingCtxUser('admin');
    $teacher = actingCtxTeacherFor($admin);
    $teacher->delete();

    $this->withToken(actingCtxToken($admin))
        ->withHeaders(actingCtxHeader())
        ->getJson('/api/testing/acting-context')
        ->assertForbidden();
});

test('an admin with a teacher profile in another tenant is rejected', function () {
    $admin = actingCtxUser('admin');
    $defaultTenant = TenantContext::id();

    $otherTenant = Tenant::create([
        'name' => 'Other School',
        'slug' => 'acting-context-other-school',
    ]);

    TenantContext::set($otherTenant->id);
    $teacher = actingCtxTeacherFor($admin);
    TenantContext::set($defaultTenant);

    expect((int) $teacher->tenant_id)->toBe((int) $otherTenant->id);

    $this->withToken(actingCtxToken($admin))
        ->withHeaders(actingCtxHeader())
        ->getJson('/api/testing/acting-context')
        ->assertForbidden();
});

test('an ordinary teacher without the header keeps existing behavior', function () {
    $teacherUser = actingCtxUser('teacher');
    $teacher = actingCtxTeacherFor($teacherUser);
    $token = actingCtxToken($teacherUser);

    $this->withToken($token)
        ->getJson('/api/testing/acting-context')
        ->assertOk()
        ->assertJsonPath('acting_as', null)
        ->assertJsonPath('teacher_id', null);

    $this->withToken($token)
        ->getJson('/api/teacher/me')
        ->assertOk()
        ->assertJsonPath('id', $teacher->id);
});

test('an ordinary teacher cannot activate teacher acting context for extra access', function () {
    $teacherUser = actingCtxUser('teacher');
    actingCtxTeacherFor($teacherUser);
    $token = actingCtxToken($teacherUser);

    $this->withToken($token)
        ->withHeaders(actingCtxHeader())
        ->getJson('/api/testing/acting-context')
        ->assertForbidden();

    $this->withToken($token)
        ->withHeaders(actingCtxHeader())
        ->getJson('/api/classes')
        ->assertForbidden();
});

test('a student cannot activate teacher acting context', function () {
    $student = actingCtxUser('student');

    $this->withToken(actingCtxToken($student))
        ->withHeaders(actingCtxHeader())
        ->getJson('/api/testing/acting-context')
        ->assertForbidden();
});

test('a platform admin cannot activate teacher acting context', function () {
    $platformAdmin = actingCtxUser('platform_admin');
    TenantContext::clear();

    $this->withToken(actingCtxToken($platformAdmin))
        ->withHeaders(actingCtxHeader())
        ->getJson('/api/testing/acting-context')
        ->assertForbidden();
});

test('an unsupported acting context value returns a bad request', function () {
    $admin = actingCtxUser('admin');
    actingCtxTeacherFor($admin);

    $this->withToken(actingCtxToken($admin))
        ->withHeaders(actingCtxHeader('student'))
        ->getJson('/api/testing/acting-context')
        ->assertStatus(400)
        ->assertJsonPath('message', 'Unsupported acting context.');
});

test('a missing header preserves existing admin behavior', function () {
    $admin = actingCtxUser('admin');
    actingCtxTeacherFor($admin);

    $this->withToken(actingCtxToken($admin))
        ->getJson('/api/testing/acting-context')
        ->assertOk()
        ->assertJsonPath('acting_as', null)
        ->assertJsonPath('teacher_id', null);

    $this->withToken(actingCtxToken($admin))
        ->getJson('/api/classes')
        ->assertOk();
});

test('activating teacher context does not change the stored admin role', function () {
    $admin = actingCtxUser('admin');
    actingCtxTeacherFor($admin);

    $this->withToken(actingCtxToken($admin))
        ->withHeaders(actingCtxHeader())
        ->getJson('/api/testing/acting-context')
        ->assertOk();

    $admin->refresh();

    expect($admin->role)->toBe('admin');
});

test('activating teacher context creates no user or teacher profile', function () {
    $admin = actingCtxUser('admin');
    actingCtxTeacherFor($admin);

    $userCount = User::count();
    $teacherCount = Teacher::count();

    $this->withToken(actingCtxToken($admin))
        ->withHeaders(actingCtxHeader())
        ->getJson('/api/testing/acting-context')
        ->assertOk();

    expect(User::count())->toBe($userCount)
        ->and(Teacher::count())->toBe($teacherCount);
});

test('the linked teacher profile is resolved from the authenticated account', function () {
    $admin = actingCtxUser('admin');
    $ownTeacher = actingCtxTeacherFor($admin);

    $otherAdmin = actingCtxUser('admin', ['email' => 'other-teacher-owner@example.test']);
    $otherTeacher = actingCtxTeacherFor($otherAdmin, [
        'email' => 'other-teacher-owner@example.test',
    ]);

    $this->withToken(actingCtxToken($admin))
        ->withHeaders(actingCtxHeader())
        ->withHeader('X-Teacher-Id', (string) $otherTeacher->id)
        ->getJson('/api/testing/acting-context?teacher_id='.$otherTeacher->id)
        ->assertOk()
        ->assertJsonPath('teacher_id', $ownTeacher->id)
        ->assertJsonPath('teacher_id', fn ($id) => (int) $id !== (int) $otherTeacher->id);
});

test('tenant isolation remains enforced while teacher context is active', function () {
    $admin = actingCtxUser('admin');
    $teacher = actingCtxTeacherFor($admin);

    $ownClass = classes::create([
        'class_name' => 'Own Class',
        'section' => 'A',
        'room_no' => '101',
        'class_teacher' => $teacher->id,
    ]);

    $defaultTenant = TenantContext::id();
    $otherTenant = Tenant::create([
        'name' => 'Foreign School',
        'slug' => 'acting-context-foreign-school',
    ]);

    TenantContext::set($otherTenant->id);
    $foreignClass = classes::create([
        'class_name' => 'Foreign Class',
        'section' => 'B',
        'room_no' => '202',
    ]);
    TenantContext::set($defaultTenant);

    $classIds = collect(
        $this->withToken(actingCtxToken($admin))
            ->withHeaders(actingCtxHeader())
            ->getJson('/api/classes')
            ->assertOk()
            ->json('classes')
    )->pluck('id');

    expect($classIds)->toContain($ownClass->id)
        ->not->toContain($foreignClass->id);
});

test('an unauthenticated request with an acting header still receives 401', function () {
    $this->withHeaders(actingCtxHeader())
        ->getJson('/api/testing/acting-context')
        ->assertUnauthorized();
});
