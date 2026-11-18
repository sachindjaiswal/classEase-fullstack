<?php

use App\Models\Announcement;
use App\Models\classes;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Tenant;
use App\Models\User;
use App\Tenant\TenantContext;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

function annAuthClass(string $name, ?int $classTeacherId = null): classes
{
    return classes::create([
        'class_teacher' => $classTeacherId,
        'class_name' => $name,
        'section' => 'A',
        'room_no' => '101',
    ]);
}

function annAuthTeacher(string $email, ?classes $classTeacherOf = null, ?classes $subjectTeacherOf = null): array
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

    if ($classTeacherOf !== null) {
        $classTeacherOf->update(['class_teacher' => $teacher->id]);
    }

    if ($subjectTeacherOf !== null) {
        Subject::create([
            'classId' => $subjectTeacherOf->id,
            'subjectName' => 'Mathematics',
            'teacherId' => $teacher->id,
        ]);
    }

    return [$user, $teacher];
}

function annAuthStudent(int $classId, string $email): array
{
    $user = User::factory()->create(['role' => 'student']);
    $student = Student::create([
        'user_id' => $user->id,
        'classId' => $classId,
        'firstName' => 'Arjun',
        'middleName' => '',
        'surname' => 'Mehta',
        'email' => $email,
        'password' => Hash::make('secret123'),
        'contact' => '9000000001',
        'parentContact' => '9000000002',
        'address' => 'Test address',
    ]);

    return [$user, $student];
}

function annAuthAnnouncement(?int $classId, string $title, ?int $postedBy = null): Announcement
{
    return Announcement::create([
        'class_id' => $classId,
        'title' => $title,
        'description' => 'Test notice',
        'posted_by' => $postedBy,
    ]);
}

function annAuthForeignTenant(): Tenant
{
    return Tenant::query()->firstOrCreate(
        ['slug' => 'ann-other-school'],
        ['name' => 'Ann Other School'],
    );
}

function annAuthForeignClass(): classes
{
    $previous = TenantContext::id();
    TenantContext::set((int) annAuthForeignTenant()->id);

    $class = annAuthClass('Foreign Class');

    TenantContext::set($previous);

    return $class;
}

function annAuthForeignAnnouncement(?int $classId, string $title): Announcement
{
    $previous = TenantContext::id();
    TenantContext::set((int) annAuthForeignTenant()->id);

    $announcement = annAuthAnnouncement($classId, $title);

    TenantContext::set($previous);

    return $announcement;
}

function annAuthForeignUser(string $role): User
{
    $previous = TenantContext::id();
    TenantContext::set((int) annAuthForeignTenant()->id);

    $user = User::factory()->create(['role' => $role]);

    TenantContext::set($previous);

    return $user;
}

function annAuthPlatformAdmin(): User
{
    $previous = TenantContext::id();
    TenantContext::set(null);

    $user = User::factory()->create(['role' => 'platform_admin', 'tenant_id' => null]);

    TenantContext::set($previous);

    return $user;
}

// ── Tenant Admin ─────────────────────────────────────────────

test('tenant admin can list all announcements in their tenant', function () {
    $classA = annAuthClass('Grade 10');
    $classB = annAuthClass('Grade 11');

    annAuthAnnouncement(null, 'General notice');
    annAuthAnnouncement($classA->id, 'Class A notice');
    annAuthAnnouncement($classB->id, 'Class B notice');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $titles = collect($this->getJson('/api/announcements')->assertOk()->json('announcements'))
        ->pluck('title');

    expect($titles)->toContain('General notice', 'Class A notice', 'Class B notice')
        ->and($titles)->toHaveCount(3);
});

test('tenant admin can create a class announcement', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $class = annAuthClass('Grade 10');
    Sanctum::actingAs($admin);

    $this->postJson('/api/announcements', [
        'class_id' => $class->id,
        'title' => 'Admin class notice',
        'description' => 'For Grade 10.',
    ])->assertCreated()
        ->assertJsonPath('announcement.class_id', $class->id);

    expect(Announcement::where('title', 'Admin class notice')->exists())->toBeTrue();
});

test('tenant admin can create a general announcement', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/announcements', [
        'class_id' => null,
        'title' => 'Admin general notice',
    ])->assertCreated()
        ->assertJsonPath('announcement.class_id', null);

    expect(Announcement::where('title', 'Admin general notice')->first()->class_id)->toBeNull();
});

test('tenant admin can update another teacher\'s announcement', function () {
    $class = annAuthClass('Grade 10');
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', null, $class);
    $announcement = annAuthAnnouncement($class->id, 'Teacher notice', $teacherUser->id);

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/announcements/{$announcement->id}", [
        'title' => 'Admin edited notice',
    ])->assertOk()
        ->assertJsonPath('announcement.title', 'Admin edited notice');

    expect(Announcement::find($announcement->id)->title)->toBe('Admin edited notice');
});

test('tenant admin can delete another teacher\'s announcement', function () {
    $class = annAuthClass('Grade 10');
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', null, $class);
    $announcement = annAuthAnnouncement($class->id, 'Teacher notice', $teacherUser->id);

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->deleteJson("/api/announcements/{$announcement->id}")->assertOk();

    expect(Announcement::find($announcement->id))->toBeNull();
});

test('tenant admin cannot read announcements of another tenant', function () {
    annAuthClass('Own Class');
    annAuthAnnouncement(null, 'Own general notice');

    $foreignAnnouncement = annAuthForeignAnnouncement(null, 'Foreign general notice');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $titles = collect($this->getJson('/api/announcements')->assertOk()->json('announcements'))
        ->pluck('title');

    expect($titles)->toContain('Own general notice')
        ->not->toContain('Foreign general notice');

    $this->getJson("/api/announcements/{$foreignAnnouncement->id}")->assertNotFound();
});

test('tenant admin cannot update or delete announcements of another tenant', function () {
    $foreignAnnouncement = annAuthForeignAnnouncement(null, 'Foreign general notice');

    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $this->putJson("/api/announcements/{$foreignAnnouncement->id}", [
        'title' => 'Hijacked',
    ])->assertNotFound();

    $this->deleteJson("/api/announcements/{$foreignAnnouncement->id}")->assertNotFound();

    expect($foreignAnnouncement->fresh()->title)->toBe('Foreign general notice');
});

// ── Teacher reads ────────────────────────────────────────────

test('teacher can list all tenant announcements including other classes', function () {
    $classA = annAuthClass('Grade 10');
    $classB = annAuthClass('Grade 11');

    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', null, $classA);
    Sanctum::actingAs($teacherUser);

    annAuthAnnouncement(null, 'General notice');
    annAuthAnnouncement($classB->id, 'Other class notice');

    $titles = collect($this->getJson('/api/announcements')->assertOk()->json('announcements'))
        ->pluck('title');

    expect($titles)->toContain('General notice', 'Other class notice');
});

test('teacher cannot see announcements of another tenant', function () {
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test');
    Sanctum::actingAs($teacherUser);

    annAuthForeignAnnouncement(null, 'Foreign general notice');

    $titles = collect($this->getJson('/api/announcements')->assertOk()->json('announcements'))
        ->pluck('title');

    expect($titles)->not->toContain('Foreign general notice')
        ->and($titles)->toHaveCount(0);
});

// ── Teacher creates ──────────────────────────────────────────

test('teacher can create an announcement for a class assigned via class_teacher', function () {
    $class = annAuthClass('Grade 10');
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', $class);
    Sanctum::actingAs($teacherUser);

    $this->postJson('/api/announcements', [
        'class_id' => $class->id,
        'title' => 'Class teacher notice',
        'description' => 'Posted by the class teacher.',
    ])->assertCreated()
        ->assertJsonPath('announcement.class_id', $class->id);

    expect(Announcement::where('title', 'Class teacher notice')->exists())->toBeTrue();
});

test('teacher can create an announcement for a class assigned via a subject', function () {
    $class = annAuthClass('Grade 10');
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', null, $class);
    Sanctum::actingAs($teacherUser);

    $this->postJson('/api/announcements', [
        'class_id' => $class->id,
        'title' => 'Subject teacher notice',
    ])->assertCreated()
        ->assertJsonPath('announcement.class_id', $class->id);

    expect(Announcement::where('title', 'Subject teacher notice')->exists())->toBeTrue();
});

test('teacher cannot create an announcement for an unassigned class', function () {
    $assigned = annAuthClass('Grade 10');
    $unassigned = annAuthClass('Grade 11');
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', null, $assigned);
    Sanctum::actingAs($teacherUser);

    $this->postJson('/api/announcements', [
        'class_id' => $unassigned->id,
        'title' => 'Unauthorized notice',
    ])->assertForbidden();

    expect(Announcement::where('title', 'Unauthorized notice')->exists())->toBeFalse();
});

test('teacher cannot create a general announcement', function () {
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test');
    Sanctum::actingAs($teacherUser);

    $this->postJson('/api/announcements', [
        'class_id' => null,
        'title' => 'Teacher general notice',
    ])->assertForbidden();

    expect(Announcement::where('title', 'Teacher general notice')->exists())->toBeFalse();
});

test('teacher cannot create an announcement referencing another tenant class', function () {
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test');
    $foreignClass = annAuthForeignClass();
    Sanctum::actingAs($teacherUser);

    $this->postJson('/api/announcements', [
        'class_id' => $foreignClass->id,
        'title' => 'Smuggled notice',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['class_id']);

    expect(Announcement::where('title', 'Smuggled notice')->exists())->toBeFalse();
});

// ── Teacher updates ──────────────────────────────────────────

test('teacher can update their own announcement within an authorized class', function () {
    $classA = annAuthClass('Grade 10');
    $classB = annAuthClass('Grade 11');
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', $classB, $classA);
    $announcement = annAuthAnnouncement($classA->id, 'Own notice', $teacherUser->id);
    Sanctum::actingAs($teacherUser);

    $this->putJson("/api/announcements/{$announcement->id}", [
        'class_id' => $classB->id,
        'title' => 'Moved own notice',
    ])->assertOk()
        ->assertJsonPath('announcement.class_id', $classB->id);

    expect(Announcement::find($announcement->id)->title)->toBe('Moved own notice');
});

test('teacher cannot update another teacher\'s announcement', function () {
    $class = annAuthClass('Grade 10');
    [$otherUser] = annAuthTeacher('ann-teacher-b@classease.test', null, $class);
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', null, $class);
    $announcement = annAuthAnnouncement($class->id, 'Other teacher notice', $otherUser->id);
    Sanctum::actingAs($teacherUser);

    $this->putJson("/api/announcements/{$announcement->id}", [
        'title' => 'Hijacked',
    ])->assertForbidden();

    expect(Announcement::find($announcement->id)->title)->toBe('Other teacher notice');
});

test('teacher cannot update a tenant admin announcement', function () {
    $class = annAuthClass('Grade 10');
    $admin = User::factory()->create(['role' => 'admin']);
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', null, $class);
    $announcement = annAuthAnnouncement($class->id, 'Admin notice', $admin->id);
    Sanctum::actingAs($teacherUser);

    $this->putJson("/api/announcements/{$announcement->id}", [
        'title' => 'Hijacked',
    ])->assertForbidden();

    expect(Announcement::find($announcement->id)->title)->toBe('Admin notice');
});

test('teacher cannot move their own announcement to an unauthorized class', function () {
    $classA = annAuthClass('Grade 10');
    $unassigned = annAuthClass('Grade 11');
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', null, $classA);
    $announcement = annAuthAnnouncement($classA->id, 'Own notice', $teacherUser->id);
    Sanctum::actingAs($teacherUser);

    $this->putJson("/api/announcements/{$announcement->id}", [
        'class_id' => $unassigned->id,
    ])->assertForbidden();

    expect((int) Announcement::find($announcement->id)->class_id)->toBe((int) $classA->id);
});

test('teacher cannot convert their own announcement into a general announcement', function () {
    $classA = annAuthClass('Grade 10');
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', null, $classA);
    $announcement = annAuthAnnouncement($classA->id, 'Own notice', $teacherUser->id);
    Sanctum::actingAs($teacherUser);

    $this->putJson("/api/announcements/{$announcement->id}", [
        'class_id' => null,
    ])->assertForbidden();

    expect((int) Announcement::find($announcement->id)->class_id)->toBe((int) $classA->id);
});

test('teacher cannot change the creator of their announcement', function () {
    $class = annAuthClass('Grade 10');
    [$otherUser] = annAuthTeacher('ann-teacher-b@classease.test', null, $class);
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', null, $class);
    $announcement = annAuthAnnouncement($class->id, 'Own notice', $teacherUser->id);
    Sanctum::actingAs($teacherUser);

    $this->putJson("/api/announcements/{$announcement->id}", [
        'title' => 'Retitled notice',
        'posted_by' => $otherUser->id,
    ])->assertOk()
        ->assertJsonPath('announcement.posted_by', $teacherUser->id);

    expect((int) Announcement::find($announcement->id)->posted_by)->toBe((int) $teacherUser->id);
});

// ── Teacher deletes ──────────────────────────────────────────

test('teacher can delete their own announcement', function () {
    $class = annAuthClass('Grade 10');
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', null, $class);
    $announcement = annAuthAnnouncement($class->id, 'Own notice', $teacherUser->id);
    Sanctum::actingAs($teacherUser);

    $this->deleteJson("/api/announcements/{$announcement->id}")->assertOk();

    expect(Announcement::find($announcement->id))->toBeNull();
});

test('teacher cannot delete another teacher\'s announcement', function () {
    $class = annAuthClass('Grade 10');
    [$otherUser] = annAuthTeacher('ann-teacher-b@classease.test', null, $class);
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', null, $class);
    $announcement = annAuthAnnouncement($class->id, 'Other teacher notice', $otherUser->id);
    Sanctum::actingAs($teacherUser);

    $this->deleteJson("/api/announcements/{$announcement->id}")->assertForbidden();

    expect(Announcement::find($announcement->id))->not->toBeNull();
});

test('teacher cannot delete a tenant admin announcement', function () {
    $class = annAuthClass('Grade 10');
    $admin = User::factory()->create(['role' => 'admin']);
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test', null, $class);
    $announcement = annAuthAnnouncement($class->id, 'Admin notice', $admin->id);
    Sanctum::actingAs($teacherUser);

    $this->deleteJson("/api/announcements/{$announcement->id}")->assertForbidden();

    expect(Announcement::find($announcement->id))->not->toBeNull();
});

// ── Student reads ────────────────────────────────────────────

test('student list contains only own class and general announcements', function () {
    $classA = annAuthClass('Grade 10');
    $classB = annAuthClass('Grade 11');

    [$studentUser] = annAuthStudent($classA->id, 'ann-student-a@classease.test');
    Sanctum::actingAs($studentUser);

    annAuthAnnouncement(null, 'General notice');
    annAuthAnnouncement($classA->id, 'Own class notice');
    annAuthAnnouncement($classB->id, 'Other class notice');

    $titles = collect($this->getJson('/api/announcements')->assertOk()->json('announcements'))
        ->pluck('title');

    expect($titles)->toContain('General notice', 'Own class notice')
        ->not->toContain('Other class notice')
        ->and($titles)->toHaveCount(2);
});

test('student own class route returns own class and general announcements', function () {
    $classA = annAuthClass('Grade 10');
    $classB = annAuthClass('Grade 11');

    [$studentUser] = annAuthStudent($classA->id, 'ann-student-a@classease.test');
    Sanctum::actingAs($studentUser);

    annAuthAnnouncement(null, 'General notice');
    annAuthAnnouncement($classA->id, 'Own class notice');
    annAuthAnnouncement($classB->id, 'Other class notice');

    $titles = collect(
        $this->getJson("/api/announcements/class/{$classA->id}")->assertOk()->json('announcements')
    )->pluck('title');

    expect($titles)->toContain('General notice', 'Own class notice')
        ->not->toContain('Other class notice');
});

test('student other class route is forbidden', function () {
    $classA = annAuthClass('Grade 10');
    $classB = annAuthClass('Grade 11');

    [$studentUser] = annAuthStudent($classA->id, 'ann-student-a@classease.test');
    Sanctum::actingAs($studentUser);

    $this->getJson("/api/announcements/class/{$classB->id}")->assertForbidden();
});

test('student can view a general single announcement', function () {
    [$studentUser] = annAuthStudent(annAuthClass('Grade 10')->id, 'ann-student-a@classease.test');
    Sanctum::actingAs($studentUser);

    $announcement = annAuthAnnouncement(null, 'General notice');

    $this->getJson("/api/announcements/{$announcement->id}")->assertOk()
        ->assertJsonPath('announcement.title', 'General notice');
});

test('student can view an own class single announcement', function () {
    $classA = annAuthClass('Grade 10');
    [$studentUser] = annAuthStudent($classA->id, 'ann-student-a@classease.test');
    Sanctum::actingAs($studentUser);

    $announcement = annAuthAnnouncement($classA->id, 'Own class notice');

    $this->getJson("/api/announcements/{$announcement->id}")->assertOk()
        ->assertJsonPath('announcement.title', 'Own class notice');
});

test('student cannot view another class single announcement', function () {
    $classA = annAuthClass('Grade 10');
    $classB = annAuthClass('Grade 11');
    [$studentUser] = annAuthStudent($classA->id, 'ann-student-a@classease.test');
    Sanctum::actingAs($studentUser);

    $announcement = annAuthAnnouncement($classB->id, 'Other class notice');

    $this->getJson("/api/announcements/{$announcement->id}")->assertForbidden();
});

test('student can access their own student announcement feed', function () {
    $classA = annAuthClass('Grade 10');
    [$studentUser, $student] = annAuthStudent($classA->id, 'ann-student-a@classease.test');
    Sanctum::actingAs($studentUser);

    annAuthAnnouncement(null, 'General notice');
    annAuthAnnouncement($classA->id, 'Own class notice');

    $titles = collect(
        $this->getJson("/api/announcements/student/{$student->id}")->assertOk()->json('announcements')
    )->pluck('title');

    expect($titles)->toContain('General notice', 'Own class notice');
});

test('student cannot request another student\'s announcement feed', function () {
    $classA = annAuthClass('Grade 10');
    $classB = annAuthClass('Grade 11');
    [$studentUser] = annAuthStudent($classA->id, 'ann-student-a@classease.test');
    [, $otherStudent] = annAuthStudent($classB->id, 'ann-student-b@classease.test');
    Sanctum::actingAs($studentUser);

    annAuthAnnouncement($classB->id, 'Other class notice');

    $this->getJson("/api/announcements/student/{$otherStudent->id}")->assertForbidden();
});

// ── Student writes ───────────────────────────────────────────

test('student cannot create, update, or delete announcements', function () {
    $class = annAuthClass('Grade 10');
    [$studentUser] = annAuthStudent($class->id, 'ann-student-a@classease.test');
    Sanctum::actingAs($studentUser);

    $announcement = annAuthAnnouncement($class->id, 'Existing notice');

    $this->postJson('/api/announcements', [
        'class_id' => $class->id,
        'title' => 'Student notice',
    ])->assertForbidden();

    $this->putJson("/api/announcements/{$announcement->id}", [
        'title' => 'Hijacked',
    ])->assertForbidden();

    $this->deleteJson("/api/announcements/{$announcement->id}")->assertForbidden();

    expect(Announcement::find($announcement->id)->title)->toBe('Existing notice')
        ->and(Announcement::where('title', 'Student notice')->exists())->toBeFalse();
});

// ── Platform Admin ───────────────────────────────────────────

test('platform admin cannot list or view announcements', function () {
    $class = annAuthClass('Grade 10');
    $announcement = annAuthAnnouncement($class->id, 'Tenant notice');
    $platform = annAuthPlatformAdmin();
    Sanctum::actingAs($platform);

    $this->getJson('/api/announcements')->assertForbidden();
    $this->getJson("/api/announcements/{$announcement->id}")->assertForbidden();
    $this->getJson("/api/announcements/class/{$class->id}")->assertForbidden();
});

test('platform admin cannot view the dashboard announcement feed', function () {
    $platform = annAuthPlatformAdmin();
    Sanctum::actingAs($platform);

    $this->getJson('/api/dashboard/feed')->assertForbidden();
});

test('platform admin cannot create, update, or delete announcements', function () {
    $class = annAuthClass('Grade 10');
    $announcement = annAuthAnnouncement($class->id, 'Tenant notice');
    $platform = annAuthPlatformAdmin();
    Sanctum::actingAs($platform);

    $this->postJson('/api/announcements', [
        'class_id' => $class->id,
        'title' => 'Platform notice',
    ])->assertForbidden();

    $this->putJson("/api/announcements/{$announcement->id}", [
        'title' => 'Hijacked',
    ])->assertForbidden();

    $this->deleteJson("/api/announcements/{$announcement->id}")->assertForbidden();

    expect(Announcement::find($announcement->id)->title)->toBe('Tenant notice')
        ->and(Announcement::where('title', 'Platform notice')->exists())->toBeFalse();
});

// ── Tenant isolation for teachers ────────────────────────────

test('teacher cannot update or delete announcements of another tenant', function () {
    [$teacherUser] = annAuthTeacher('ann-teacher-a@classease.test');
    $foreignAnnouncement = annAuthForeignAnnouncement(null, 'Foreign general notice');
    Sanctum::actingAs($teacherUser);

    $this->putJson("/api/announcements/{$foreignAnnouncement->id}", [
        'title' => 'Hijacked',
    ])->assertNotFound();

    $this->deleteJson("/api/announcements/{$foreignAnnouncement->id}")->assertNotFound();

    expect($foreignAnnouncement->fresh()->title)->toBe('Foreign general notice');
});
