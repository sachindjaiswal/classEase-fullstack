export type Role = 'management' | 'teacher' | 'student' | 'platform';

export interface AuthTeacher {
  id: number;
  first_name: string;
  middle_name: string | null;
  surname: string;
  contact: string;
  designation: string;
}

export interface User {
  id: number;
  name: string;
  email: string;
  role: Role;
  teacher_capability: boolean;
  teacher: AuthTeacher | null;
}

// ── Platform (institution management) ───────────────────────────
// Matches GET /platform/tenants — each tenant's first admin is also
// listed under `admins` (id/name/email only, from the eager load).
export interface PlatformAdmin {
  id: number;
  name: string;
  email: string;
  tenant_id: number | null;
}

export interface Tenant {
  id: number;
  name: string;
  slug: string;
  users_count?: number;
  admins_count?: number;
  admins?: PlatformAdmin[];
}

export interface TenantInput {
  name: string;
  slug: string;
}

export interface TenantCreateInput extends TenantInput {
  admin_name: string;
  admin_email: string;
  admin_password: string;
}

export interface TenantAdminInput {
  name: string;
  email: string;
  password: string;
}

// Public sign-up list (GET /tenants) — used by the Register page dropdown.
export interface TenantOption {
  id: number;
  name: string;
  slug: string;
}

// ── Teacher ─────────────────────────────────────────────────────
// Matches App\Models\teacher fillable/casts exactly.
export interface Teacher {
  id: number;
  first_name: string;
  middle_name: string | null;
  surname: string;
  email: string;
  contact: string;
  designation: string;
  monthly_salary: number;
  classes?: ClassSummary[];
}

export type TeacherInput = Omit<Teacher, 'id'> & {
    password?: string;
};

// ── Classes ─────────────────────────────────────────────────────
// Shape as returned by ClassesResource (used by GET /classes list).
// NOTE: GET /classes/{id} (single) currently returns a different,
// unformatted shape (raw model + 'teacher' key instead of
// 'class_teacher'). We deliberately avoid calling that endpoint from
// the frontend for now and read class data from the list instead —
// flagged to the backend team to align the two responses.
export interface ClassTeacherSummary {
  id: number;
  name: string;
  email: string;
  contact: string;
  designation: string;
}

export interface SchoolClass {
  id: number;
  class_name: string;
  section: string;
  room_no: string;
  class_teacher: ClassTeacherSummary | null;
}

// Payload shape for create/update — backend expects the teacher's
// numeric id under 'class_teacher', not a nested object.
export interface ClassInput {
  class_teacher: number | null;
  class_name: string;
  section: string;
  room_no: string;
}

// ── Student ─────────────────────────────────────────────────────
// Matches App\Models\Student fillable. Note: 'classId' and
// 'password' are both hidden on the model, so they never come back
// in a response — only appear in the create payload.
export interface StudentInput {
  classId: number;
  firstName: string;
  middleName: string | null;
  surname: string;
  email: string;
  password: string;
  contact: string;
  parentContact: string;
  address: string;
}

// The nested class info that comes back on a student record via
// ->with('class') — this is the RAW classes model, not the
// ClassesResource shape, so class_teacher here is just a numeric id.
export interface StudentClassSummary {
  id: number;
  class_name: string;
  section: string;
  room_no: string;
  class_teacher: number | null;
}

export interface Student {
  id: number;
  firstName: string;
  middleName: string | null;
  surname: string;
  email: string;
  contact: string;
  parentContact: string;
  address: string;
  class?: StudentClassSummary | null;
}

// ── Subject ────────────────────────────────────────────────
export interface Subject {
  id: number;
  classId: number;
  subjectName: string;
  teacherId: number | null;
}

export type SubjectInput = Omit<Subject, 'id'>;

export interface TeacherSummary {
  id: number;
  first_name: string;
  surname: string;
}

export interface ClassSummary {
  id: number;
  class_name: string;
  section?: string;
  room_no?: string;
}

export interface SubjectFull extends Subject {
  class: ClassSummary | null;
  teacher: TeacherSummary | null;
}

// ── Dashboard ──────────────────────────────────────────────
export interface DashboardStats {
  teachers: number;
  students: number;
  classes: number;
  subjects: number;
}

export interface DashboardFeed {
  message: string;
  announcements: Announcement[];
  homeworks: Homework[];
}

// ── Attendance ──────────────────────────────────────────────
export type AttendanceStatus = 'present' | 'absent' | 'late';

export interface AttendanceItem {
  student_id: number;
  firstName: string;
  surname: string;
  status: AttendanceStatus | null;
  remarks: string | null;
}

export interface AttendancePayload {
  class_id: number;
  date: string;
  attendances: {
    student_id: number;
    status: AttendanceStatus;
    remarks?: string;
  }[];
}

export interface AttendanceRecord {
  id: number;
  student_id: number;
  class_id: number;
  date: string;
  status: AttendanceStatus;
  remarks: string | null;
  class?: ClassSummary;
}

export interface AttendanceSummary {
  total: number;
  present: number;
  absent: number;
  late: number;
}

// ── Attendance Appeals ─────────────────────────────────────
// Backend: app/Http/Controllers/AttendanceCorrectionController
export type AttendanceAppealStatus = 'pending' | 'approved' | 'rejected';

export interface AttendanceAppeal {
  id: number;
  attendance_id: number;
  student_id: number;
  previous_status: AttendanceStatus;
  requested_status: AttendanceStatus;
  message: string | null;
  status: AttendanceAppealStatus;
  response_reason: string | null;
  handled_by: number | null;
  created_at: string;
  updated_at: string;
  student?: AttendanceAppealStudent | null;
  attendance?: {
    id: number;
    date: string;
    class?: AttendanceAppealClass | null;
  } | null;
  handler?: { id: number; name: string } | null;
}

export interface AttendanceAppealStudent {
  id: number;
  firstName: string;
  surname: string;
}

export interface AttendanceAppealClass {
  id: number;
  class_name: string;
  section: string;
}

export interface AttendanceAppealInput {
  attendance_id: number;
  requested_status: AttendanceStatus;
  message: string;
}

export interface AttendanceAppealUpdateInput {
  decision: 'approved' | 'rejected';
  response_reason?: string | null;
}

// ── Homework ──────────────────────────────────────────────
export interface Homework {
  id: number;
  class_id: number;
  subject_id: number;
  assigned_by: number | null;
  title: string;
  description: string | null;
  assigned_date: string;
  due_date: string;
  class?: ClassSummary;
  subject?: Subject;
  teacher?: TeacherSummary;
}

export type HomeworkInput = Omit<Homework, 'id' | 'class' | 'subject' | 'teacher' | 'assigned_by'> & { assigned_by?: number | null };

// ── Scores ──────────────────────────────────────────────
export interface Score {
  id: number;
  student_id: number;
  subject_id: number;
  class_id: number;
  exam_type: string;
  semester: string;
  marks_obtained: number;
  total_marks: number;
}

export type ScoreInput = Omit<Score, 'id'>;

// Minimal student shape nested on score responses (backend
// selects only these columns — password/user_id never exposed).
export interface StudentSummary {
  id: number;
  firstName: string;
  middleName: string | null;
  surname: string;
}

export interface ScoreFull extends Score {
  student?: StudentSummary | null;
  subject?: Subject | null;
  class?: ClassSummary | null;
}

// ── Leaderboard ──────────────────────────────────────────
export interface LeaderboardEntry {
  rank: number;
  student: StudentSummary | null;
  exams_count: number;
  marks_obtained: number;
  total_marks: number;
  average_percentage: number;
}

export interface LeaderboardResponse {
  message: string;
  class: ClassSummary | null;
  exam: string | null;
  semester: string;
  leaderboard: LeaderboardEntry[];
}

// ── Announcements ────────────────────────────────────────
export interface AnnouncementPoster {
  id: number;
  name: string;
}

export interface AnnouncementStudent {
  id: number;
  firstName: string;
  surname: string;
}

export interface Announcement {
  id: number;
  class_id: number | null;
  student_id?: number | null;
  title: string;
  description: string | null;
  posted_by: number | null;
  created_at: string;
  updated_at: string;
  class?: ClassSummary | null;
  student?: AnnouncementStudent | null;
  poster?: AnnouncementPoster | null;
}

export interface AnnouncementInput {
  class_id: number | null;
  student_id?: number | null;
  title: string;
  description: string | null;
}

// ── Timetable ──────────────────────────────────────────────
export type TimetableDay = 'Monday' | 'Tuesday' | 'Wednesday' | 'Thursday' | 'Friday';

export interface TimetableSlot {
  id: number;
  class_id: number;
  day: TimetableDay;
  period: string;
  subject_id: number | null;
  teacher_id: number | null;
  start_time: string | null;
  end_time: string | null;
  class?: ClassSummary | null;
  subject?: Subject | null;
  teacher?: TeacherSummary | null;
}

export interface TimetableSlotInput {
  day: TimetableDay;
  period: string;
  subject_id: number | null;
  teacher_id: number | null;
  start_time: string | null;
  end_time: string | null;
}

export interface SaveTimetablePayload {
  class_id: number;
  day?: TimetableDay;
  slots: TimetableSlotInput[];
}

export interface TimetableByTeacherEntry extends TimetableSlot {
  class: ClassSummary | null;
}

// ── Concerns ─────────────────────────────────────────────
export type ConcernStatus = 'open' | 'in_progress' | 'resolved';

export interface ConcernStudent {
  id: number;
  firstName: string;
  surname: string;
}

export interface ConcernResolver {
  id: number;
  name: string;
}

export interface Concern {
  id: number;
  student_id: number;
  subject: string;
  description: string | null;
  status: ConcernStatus;
  admin_reply: string | null;
  resolved_by: number | null;
  created_at: string;
  updated_at: string;
  student?: ConcernStudent | null;
  resolver?: ConcernResolver | null;
}

export interface ConcernInput {
  subject: string;
  description: string | null;
}

export interface ConcernUpdateInput {
  status?: ConcernStatus;
  admin_reply?: string | null;
}

// ── Comparison / Performance ──────────────────────────
export interface SubjectComparisonEntry {
  student: StudentSummary | null;
  marks_obtained: number;
  total_marks: number;
  percentage: number;
  is_you: boolean;
}

export interface SubjectSummary {
  id: number;
  subjectName: string;
}

export interface SubjectComparisonResponse {
  message: string;
  class: ClassSummary | null;
  subject: SubjectSummary | null;
  exam: string | null;
  semester: string;
  entries: SubjectComparisonEntry[];
  summary: {
    class_average: number;
    min: number;
    max: number;
  };
}

export interface StudentGap {
  subject: SubjectSummary;
  my_percentage: number;
  top3_average: number;
  class_average: number;
  gap_to_top3: number;
  gap_to_class: number;
}

export interface StudentGapsResponse {
  message: string;
  semester: string;
  gaps: StudentGap[];
}

export type ProgressTrend = 'up' | 'down' | 'same' | 'n/a';

export interface ProgressEntry {
  subject: SubjectSummary;
  current_percentage: number | null;
  previous_percentage: number | null;
  previous_semester: string | null;
  delta: number | null;
  trend: ProgressTrend;
}

export interface ProgressResponse {
  message: string;
  progress: ProgressEntry[];
  summary: {
    improved_subjects: number;
    declined_subjects: number;
    overall_delta: number | null;
  };
}

export type HeadToHeadLeader = 'A' | 'B' | 'tie' | 'n/a';

export interface HeadToHeadResult {
  subject: SubjectSummary;
  studentA_percentage: number | null;
  studentB_percentage: number | null;
  delta: number | null;
  leader: HeadToHeadLeader;
}

export interface HeadToHeadResponse {
  message: string;
  semester: string;
  studentA: StudentSummary;
  studentB: StudentSummary;
  studentA_is_you: boolean;
  studentB_is_you: boolean;
  results: HeadToHeadResult[];
  summary: {
    head_to_head_subjects: number;
    studentA_wins: number;
    studentB_wins: number;
    ties: number;
  };
}
