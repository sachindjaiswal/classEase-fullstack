<?php

use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\classes;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Tenant;
use App\Models\User;
use App\Tenant\TenantContext;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

function attendanceModeHeader(): array
{
    return ['X-ClassEase-Acting-As' => 'teacher'];
}

function attendanceModeFixture(): array
{
    $admin = User::factory()->create(['role' => 'admin']);
    $adminTeacher = Teacher::create([
        'user_id' => $admin->id,
        'first_name' => 'Amina',
        'middle_name' => '',
        'surname' => 'Khan',
        'email' => 'attendance-mode-admin@example.test',
        'contact' => '9000000001',
        'designation' => 'Class Teacher',
        'monthly_salary' => 50000,
    ]);

    $otherTeacherUser = User::factory()->create(['role' => 'teacher']);
    $otherTeacher = Teacher::create([
        'user_id' => $otherTeacherUser->id,
        'first_name' => 'Rohan',
        'middle_name' => '',
        'surname' => 'Desai',
        'email' => 'attendance-mode-other@example.test',
        'contact' => '9000000002',
        'designation' => 'Physics',
        'monthly_salary' => 40000,
    ]);

    $classAssigned = classes::create([
        'class_teacher' => $adminTeacher->id,
        'class_name' => 'Grade 10',
        'section' => 'A',
        'room_no' => '101',
    ]);

    $classSubjectOnly = classes::create([
        'class_name' => 'Grade 9',
        'section' => 'B',
        'room_no' => '102',
    ]);

    $classUnassigned = classes::create([
        'class_teacher' => $otherTeacher->id,
        'class_name' => 'Grade 8',
        'section' => 'C',
        'room_no' => '103',
    ]);

    Subject::create([
        'classId' => $classAssigned->id,
        'subjectName' => 'Mathematics',
        'teacherId' => $adminTeacher->id,
    ]);

    Subject::create([
        'classId' => $classSubjectOnly->id,
        'subjectName' => 'Science',
        'teacherId' => $adminTeacher->id,
    ]);

    Subject::create([
        'classId' => $classUnassigned->id,
        'subjectName' => 'Physics',
        'teacherId' => $otherTeacher->id,
    ]);

    $studentAUser = User::factory()->create(['role' => 'student']);
    $studentA = Student::create([
        'user_id' => $studentAUser->id,
        'classId' => $classAssigned->id,
        'firstName' => 'Arjun',
        'middleName' => '',
        'surname' => 'Mehta',
        'email' => 'attendance-mode-student-a@example.test',
        'password' => Hash::make('secret123'),
        'contact' => '9000000003',
        'parentContact' => '9000000004',
        'address' => 'Test address',
    ]);

    $studentA2User = User::factory()->create(['role' => 'student']);
    $studentA2 = Student::create([
        'user_id' => $studentA2User->id,
        'classId' => $classAssigned->id,
        'firstName' => 'Nikita',
        'middleName' => '',
        'surname' => 'Patel',
        'email' => 'attendance-mode-student-a2@example.test',
        'password' => Hash::make('secret123'),
        'contact' => '9000000005',
        'parentContact' => '9000000006',
        'address' => 'Test address',
    ]);

    $studentBUser = User::factory()->create(['role' => 'student']);
    $studentB = Student::create([
        'user_id' => $studentBUser->id,
        'classId' => $classUnassigned->id,
        'firstName' => 'Kabir',
        'middleName' => '',
        'surname' => 'Shah',
        'email' => 'attendance-mode-student-b@example.test',
        'password' => Hash::make('secret123'),
        'contact' => '9000000007',
        'parentContact' => '9000000008',
        'address' => 'Test address',
    ]);

    $assignedAttendance = Attendance::create([
        'student_id' => $studentA->id,
        'class_id' => $classAssigned->id,
        'date' => '2026-10-01',
        'status' => 'absent',
        'marked_by' => $adminTeacher->id,
    ]);

    $unassignedAttendance = Attendance::create([
        'student_id' => $studentB->id,
        'class_id' => $classUnassigned->id,
        'date' => '2026-10-01',
        'status' => 'absent',
        'marked_by' => $otherTeacher->id,
    ]);

    $assignedOtherMarkedAttendance = Attendance::create([
        'student_id' => $studentA2->id,
        'class_id' => $classAssigned->id,
        'date' => '2026-10-02',
        'status' => 'absent',
        'marked_by' => $otherTeacher->id,
    ]);

    Attendance::create([
        'student_id' => $studentA->id,
        'class_id' => $classUnassigned->id,
        'date' => '2026-10-03',
        'status' => 'present',
        'marked_by' => $otherTeacher->id,
    ]);

    $assignedCorrection = AttendanceCorrection::create([
        'attendance_id' => $assignedAttendance->id,
        'student_id' => $studentA->id,
        'previous_status' => 'absent',
        'requested_status' => 'present',
        'message' => 'I was present in class that day.',
        'status' => 'pending',
    ]);

    $unassignedCorrection = AttendanceCorrection::create([
        'attendance_id' => $unassignedAttendance->id,
        'student_id' => $studentB->id,
        'previous_status' => 'absent',
        'requested_status' => 'present',
        'message' => 'I was present in class that day.',
        'status' => 'pending',
    ]);

    $defaultTenant = TenantContext::id();
    $foreignTenant = Tenant::create([
        'name' => 'Foreign School',
        'slug' => 'attendance-mode-foreign-school',
    ]);

    TenantContext::set($foreignTenant->id);
    $foreignClass = classes::create([
        'class_name' => 'Foreign Grade',
        'section' => 'Z',
        'room_no' => '999',
    ]);
    $foreignStudentUser = User::factory()->create(['role' => 'student']);
    $foreignStudent = Student::create([
        'user_id' => $foreignStudentUser->id,
        'classId' => $foreignClass->id,
        'firstName' => 'Foreign',
        'middleName' => '',
        'surname' => 'Student',
        'email' => 'attendance-mode-foreign-student@example.test',
        'password' => Hash::make('secret123'),
        'contact' => '9000000009',
        'parentContact' => '9000000010',
        'address' => 'Foreign address',
    ]);
    TenantContext::set($defaultTenant);

    return [
        'admin' => $admin,
        'adminTeacher' => $adminTeacher,
        'otherTeacherUser' => $otherTeacherUser,
        'otherTeacher' => $otherTeacher,
        'classAssigned' => $classAssigned,
        'classSubjectOnly' => $classSubjectOnly,
        'classUnassigned' => $classUnassigned,
        'studentA' => $studentA,
        'studentA2' => $studentA2,
        'studentB' => $studentB,
        'assignedAttendance' => $assignedAttendance,
        'unassignedAttendance' => $unassignedAttendance,
        'assignedOtherMarkedAttendance' => $assignedOtherMarkedAttendance,
        'assignedCorrection' => $assignedCorrection,
        'unassignedCorrection' => $unassignedCorrection,
        'foreignClass' => $foreignClass,
        'foreignStudent' => $foreignStudent,
    ];
}

test('an admin without acting context keeps full attendance permissions', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'classUnassigned' => $classUnassigned,
        'studentB' => $studentB,
        'assignedAttendance' => $assignedAttendance,
        'unassignedAttendance' => $unassignedAttendance,
        'unassignedCorrection' => $unassignedCorrection,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->getJson('/api/attendance/class?class_id='.$classUnassigned->id.'&date=2026-10-01')
        ->assertOk()
        ->assertJsonPath('class_id', (string) $classUnassigned->id);

    $this->postJson('/api/attendance', [
        'class_id' => $classUnassigned->id,
        'date' => '2026-10-05',
        'attendances' => [
            ['student_id' => $studentB->id, 'status' => 'present'],
        ],
    ])->assertOk();

    $this->putJson("/api/attendance/{$unassignedAttendance->id}", [
        'status' => 'late',
    ])->assertOk();

    $this->putJson("/api/attendance/{$assignedAttendance->id}", [
        'status' => 'present',
    ])->assertOk();

    $this->getJson('/api/attendance-corrections')
        ->assertOk()
        ->assertJsonCount(2, 'corrections');

    $this->putJson("/api/attendance-corrections/{$unassignedCorrection->id}", [
        'decision' => 'rejected',
    ])->assertOk();
});

test('an admin in teacher mode can view attendance for assigned classes', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'classSubjectOnly' => $classSubjectOnly,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->getJson('/api/attendance/class?class_id='.$classAssigned->id.'&date=2026-10-01')
        ->assertOk()
        ->assertJsonPath('class_id', (string) $classAssigned->id)
        ->assertJsonCount(2, 'attendance');

    $this->withHeaders(attendanceModeHeader())
        ->getJson('/api/attendance/class?class_id='.$classSubjectOnly->id.'&date=2026-10-01')
        ->assertOk()
        ->assertJsonPath('class_id', (string) $classSubjectOnly->id);
});

test('an admin in teacher mode cannot view attendance for an unassigned class', function () {
    [
        'admin' => $admin,
        'classUnassigned' => $classUnassigned,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->getJson('/api/attendance/class?class_id='.$classUnassigned->id.'&date=2026-10-01')
        ->assertForbidden();
});

test('an admin in teacher mode can mark attendance for an assigned class', function () {
    [
        'admin' => $admin,
        'adminTeacher' => $adminTeacher,
        'classAssigned' => $classAssigned,
        'studentA2' => $studentA2,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->postJson('/api/attendance', [
            'class_id' => $classAssigned->id,
            'date' => '2026-10-06',
            'attendances' => [
                ['student_id' => $studentA2->id, 'status' => 'present'],
            ],
        ])->assertOk();

    expect(Attendance::where('student_id', $studentA2->id)
        ->whereDate('date', '2026-10-06')
        ->where('marked_by', $adminTeacher->id)
        ->exists())->toBeTrue();
});

test('an admin in teacher mode cannot mark attendance for an unassigned class', function () {
    [
        'admin' => $admin,
        'classUnassigned' => $classUnassigned,
        'studentB' => $studentB,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->postJson('/api/attendance', [
            'class_id' => $classUnassigned->id,
            'date' => '2026-10-07',
            'attendances' => [
                ['student_id' => $studentB->id, 'status' => 'present'],
            ],
        ])->assertForbidden();

    expect(Attendance::whereDate('date', '2026-10-07')->exists())->toBeFalse();
});

test('an admin in teacher mode cannot correct attendance for an unassigned class', function () {
    [
        'admin' => $admin,
        'unassignedAttendance' => $unassignedAttendance,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->putJson("/api/attendance/{$unassignedAttendance->id}", [
            'status' => 'present',
        ])->assertForbidden();
});

test('an admin in teacher mode cannot update an assigned-class record marked by another teacher', function () {
    [
        'admin' => $admin,
        'assignedOtherMarkedAttendance' => $assignedOtherMarkedAttendance,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->putJson("/api/attendance/{$assignedOtherMarkedAttendance->id}", [
            'status' => 'present',
        ])->assertForbidden();
});

test('an admin in teacher mode cannot read a student attendance history from an unassigned class', function () {
    [
        'admin' => $admin,
        'studentB' => $studentB,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->getJson("/api/attendance/student/{$studentB->id}")
        ->assertForbidden();
});

test('an admin in teacher mode only sees assigned-class records in student history', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'studentA' => $studentA,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->getJson("/api/attendance/student/{$studentA->id}")
        ->assertOk()
        ->assertJsonCount(1, 'attendance')
        ->assertJsonPath('attendance.0.class_id', $classAssigned->id)
        ->assertJsonPath('summary.total', 1);
});

test('bulk attendance rejects any student outside the requested class and writes nothing', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'studentA' => $studentA,
        'studentB' => $studentB,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->postJson('/api/attendance', [
            'class_id' => $classAssigned->id,
            'date' => '2026-10-08',
            'attendances' => [
                ['student_id' => $studentA->id, 'status' => 'present'],
                ['student_id' => $studentB->id, 'status' => 'present'],
            ],
        ])->assertForbidden();

    expect(Attendance::whereDate('date', '2026-10-08')->count())->toBe(0);
});

test('cross-tenant class and student ids are rejected in teacher mode', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'studentA' => $studentA,
        'foreignClass' => $foreignClass,
        'foreignStudent' => $foreignStudent,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->postJson('/api/attendance', [
            'class_id' => $foreignClass->id,
            'date' => '2026-10-09',
            'attendances' => [
                ['student_id' => $studentA->id, 'status' => 'present'],
            ],
        ])->assertStatus(422);

    $this->withHeaders(attendanceModeHeader())
        ->postJson('/api/attendance', [
            'class_id' => $classAssigned->id,
            'date' => '2026-10-09',
            'attendances' => [
                ['student_id' => $foreignStudent->id, 'status' => 'present'],
            ],
        ])->assertStatus(422);

    $this->withHeaders(attendanceModeHeader())
        ->getJson("/api/attendance/student/{$foreignStudent->id}")
        ->assertNotFound();
});

test('an admin in teacher mode can handle an appeal for an assigned record they marked', function () {
    [
        'admin' => $admin,
        'assignedAttendance' => $assignedAttendance,
        'assignedCorrection' => $assignedCorrection,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->putJson("/api/attendance-corrections/{$assignedCorrection->id}", [
            'decision' => 'approved',
            'response_reason' => 'Confirmed with the class register.',
        ])->assertOk()
        ->assertJsonPath('correction.status', 'approved');

    expect($assignedAttendance->fresh()->status)->toBe('present');
});

test('an admin in teacher mode only sees appeals for records they marked', function () {
    [
        'admin' => $admin,
        'assignedCorrection' => $assignedCorrection,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->getJson('/api/attendance-corrections')
        ->assertOk()
        ->assertJsonCount(1, 'corrections')
        ->assertJsonPath('corrections.0.id', $assignedCorrection->id);
});

test('an admin in teacher mode cannot handle an appeal for an unassigned class', function () {
    [
        'admin' => $admin,
        'unassignedCorrection' => $unassignedCorrection,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->putJson("/api/attendance-corrections/{$unassignedCorrection->id}", [
            'decision' => 'rejected',
        ])->assertForbidden();

    expect($unassignedCorrection->fresh()->status)->toBe('pending');
});

test('an admin in teacher mode cannot inspect a handled appeal for an unassigned class', function () {
    [
        'admin' => $admin,
        'unassignedCorrection' => $unassignedCorrection,
    ] = attendanceModeFixture();

    $unassignedCorrection->update(['status' => 'rejected']);

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->putJson("/api/attendance-corrections/{$unassignedCorrection->id}", [
            'decision' => 'approved',
        ])->assertForbidden();
});

test('ordinary teacher attendance behavior is unchanged without the acting header', function () {
    [
        'otherTeacherUser' => $otherTeacherUser,
        'classUnassigned' => $classUnassigned,
        'studentB' => $studentB,
    ] = attendanceModeFixture();

    Sanctum::actingAs($otherTeacherUser);

    $this->getJson('/api/attendance/class?class_id='.$classUnassigned->id.'&date=2026-10-01')
        ->assertOk();

    $this->postJson('/api/attendance', [
        'class_id' => $classUnassigned->id,
        'date' => '2026-10-10',
        'attendances' => [
            ['student_id' => $studentB->id, 'status' => 'present'],
        ],
    ])->assertOk();

    $this->getJson('/api/attendance/student/'.$studentB->id)
        ->assertOk();
});

test('invalid acting context is rejected before attendance authorization', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
    ] = attendanceModeFixture();

    Sanctum::actingAs($admin);

    $this->withHeaders(['X-ClassEase-Acting-As' => 'student'])
        ->getJson('/api/attendance/class?class_id='.$classAssigned->id.'&date=2026-10-01')
        ->assertStatus(400);
});

test('teacher mode does not change the admin role or account identity', function () {
    [
        'admin' => $admin,
        'classAssigned' => $classAssigned,
        'studentA2' => $studentA2,
    ] = attendanceModeFixture();

    $originalTenant = $admin->tenant_id;
    $userCount = User::where('tenant_id', $originalTenant)->count();
    $teacherCount = Teacher::where('tenant_id', $originalTenant)->count();
    $originalName = $admin->name;
    $originalEmail = $admin->email;

    Sanctum::actingAs($admin);

    $this->withHeaders(attendanceModeHeader())
        ->getJson('/api/attendance/class?class_id='.$classAssigned->id.'&date=2026-10-01')
        ->assertOk();

    $this->withHeaders(attendanceModeHeader())
        ->postJson('/api/attendance', [
            'class_id' => $classAssigned->id,
            'date' => '2026-10-11',
            'attendances' => [
                ['student_id' => $studentA2->id, 'status' => 'present'],
            ],
        ])->assertOk();

    $admin->refresh();

    expect($admin->role)->toBe('admin')
        ->and($admin->name)->toBe($originalName)
        ->and($admin->email)->toBe($originalEmail)
        ->and($admin->tenant_id)->toBe($originalTenant)
        ->and(User::where('tenant_id', $originalTenant)->count())->toBe($userCount)
        ->and(Teacher::where('tenant_id', $originalTenant)->count())->toBe($teacherCount);
});
