<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/exam_service.php';
require_once __DIR__ . '/attendance_service.php'; // get_class_roster(), get_student_attendance_summary(), get_attendance_settings()

const EXAM_ELIGIBILITY_OVERRIDE_STATUSES = ['approved', 'denied'];
const EXAM_ELIGIBILITY_REASON_CATEGORIES = ['fee_not_cleared', 'disciplinary_case', 'attendance_waiver', 'other'];

// ============================================================
// Candidates (derived live -- never stored)
// ============================================================

// Distinct students sitting this exam: every exam_subjects row anchors a
// class via class_subjects, so the candidate roster is the union of each
// distinct class's current roster, deduplicated by student_id (a student's
// current enrollment belongs to exactly one class, so classes never
// overlap in practice -- the dedupe is defensive, not load-bearing).
function get_exam_candidates(mysqli $conn, int $examId): array
{
    $exam = get_exam($conn, $examId);
    if ($exam === null) {
        return [];
    }

    $classIds = [];
    foreach (get_exam_subjects($conn, $examId) as $subject) {
        if ($subject['class_id'] !== null) {
            $classIds[$subject['class_id']] = true;
        }
    }

    $students = [];
    foreach (array_keys($classIds) as $classId) {
        foreach (get_exam_class_roster($conn, $classId, $exam['academic_year_id']) as $student) {
            $students[$student['student_id']] = $student;
        }
    }

    return array_values($students);
}

// ============================================================
// Eligibility exceptions (manual overrides only)
// ============================================================

function exam_eligibility_exception_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'exam_id' => (int) $row['exam_id'],
        'student_id' => (int) $row['student_id'],
        'override_status' => (string) $row['override_status'],
        'reason_category' => (string) $row['reason_category'],
        'reason_notes' => $row['reason_notes'],
        'decided_by' => isset($row['decided_by']) ? (int) $row['decided_by'] : null,
        'decided_by_name' => $row['decided_by_name'] ?? null,
        'decided_at' => $row['decided_at'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_eligibility_override(mysqli $conn, int $examId, int $studentId): ?array
{
    $sql = 'SELECT ee.*, u.full_name AS decided_by_name FROM exam_eligibility_exceptions ee
            LEFT JOIN users u ON u.id = ee.decided_by
            WHERE ee.exam_id = ? AND ee.student_id = ? AND ee.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $examId, $studentId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? exam_eligibility_exception_row_to_array($row) : null;
}

function get_eligibility_override_by_id(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT ee.*, u.full_name AS decided_by_name FROM exam_eligibility_exceptions ee
            LEFT JOIN users u ON u.id = ee.decided_by
            WHERE ee.id = ? LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? exam_eligibility_exception_row_to_array($row) : null;
}

// ============================================================
// Computed eligibility
// ============================================================

// Two real, computed checks -- Attendance (vs
// attendance_settings.min_attendance_percent_for_exams, that column's first
// real consumer) and Enrollment (active student + a current
// student_enrollments row for the exam's academic year) -- then a manual
// override (exam_eligibility_exceptions) wins regardless of the computed
// result in either direction. Fee Clearance / Discipline are override-only
// (reason_category values fee_not_cleared/disciplinary_case) -- no real fee
// ledger or discipline case table exists anywhere in this codebase to
// compute either from.
function compute_student_exam_eligibility(mysqli $conn, int $studentId, int $examId): array
{
    $exam = get_exam($conn, $examId);
    if ($exam === null) {
        return ['success' => false, 'message' => 'Exam not found.'];
    }

    $enrollmentStmt = mysqli_prepare($conn, "SELECT s.status AS student_status, e.id AS enrollment_id
        FROM students s
        LEFT JOIN student_enrollments e ON e.student_id = s.id AND e.academic_year_id = ? AND e.is_current = 1 AND e.status = 'active' AND e.is_deleted = 0
        WHERE s.id = ? AND s.is_deleted = 0 LIMIT 1");
    mysqli_stmt_bind_param($enrollmentStmt, 'ii', $exam['academic_year_id'], $studentId);
    mysqli_stmt_execute($enrollmentStmt);
    $enrollmentRow = mysqli_fetch_assoc(mysqli_stmt_get_result($enrollmentStmt));
    mysqli_stmt_close($enrollmentStmt);
    if ($enrollmentRow === null) {
        return ['success' => false, 'message' => 'Student not found.'];
    }
    $enrollmentStatus = ($enrollmentRow['student_status'] === 'active' && $enrollmentRow['enrollment_id'] !== null) ? 'pass' : 'fail';

    $requiredPercent = get_attendance_settings($conn)['min_attendance_percent_for_exams'];
    $attendancePercent = get_student_attendance_summary($conn, $studentId, (int) $exam['term_id'])['attendance_percent'];
    // No attendance has been recorded at all for this term -- treat as
    // "no_data" rather than silently failing the student for a data gap
    // that isn't their fault; a human still sees this flagged distinctly
    // from a genuine pass.
    if ($attendancePercent === null) {
        $attendanceStatus = 'no_data';
    } else {
        $attendanceStatus = $attendancePercent >= $requiredPercent ? 'pass' : 'fail';
    }

    $computedEligible = $attendanceStatus !== 'fail' && $enrollmentStatus === 'pass';
    $override = get_eligibility_override($conn, $examId, $studentId);

    return [
        'success' => true,
        'student_id' => $studentId,
        'computed_eligible' => $computedEligible,
        'eligible' => $override !== null ? ($override['override_status'] === 'approved') : $computedEligible,
        'checks' => [
            'attendance' => [
                'status' => $attendanceStatus,
                'attendance_percent' => $attendancePercent,
                'required_percent' => $requiredPercent,
            ],
            'enrollment' => ['status' => $enrollmentStatus],
        ],
        'override' => $override,
    ];
}

// Powers modules/exams/eligibility.php: every candidate's computed +
// final eligibility, plus roll-up counts for the page's summary tiles.
function get_exam_eligibility_summary(mysqli $conn, int $examId): array
{
    $candidates = get_exam_candidates($conn, $examId);

    $students = [];
    $eligibleCount = 0;
    $ineligibleCount = 0;
    $overrideCount = 0;

    foreach ($candidates as $candidate) {
        $result = compute_student_exam_eligibility($conn, $candidate['student_id'], $examId);
        if (empty($result['success'])) {
            continue;
        }
        $result['full_name'] = $candidate['full_name'];
        $result['admission_number'] = $candidate['admission_number'];

        if ($result['eligible']) {
            $eligibleCount++;
        } else {
            $ineligibleCount++;
        }
        if ($result['override'] !== null) {
            $overrideCount++;
        }
        $students[] = $result;
    }

    return [
        'total_candidates' => count($candidates),
        'eligible_count' => $eligibleCount,
        'ineligible_count' => $ineligibleCount,
        'override_count' => $overrideCount,
        'students' => $students,
    ];
}

// ============================================================
// Override mutations (DOS/Director judgment calls only)
// ============================================================

function set_eligibility_override(mysqli $conn, int $actorUserId, int $examId, int $studentId, string $status, string $reasonCategory, string $notes): array
{
    if (get_exam($conn, $examId) === null) {
        return ['success' => false, 'message' => 'Exam not found.'];
    }
    if (!in_array($status, EXAM_ELIGIBILITY_OVERRIDE_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid override status.'];
    }
    if (!in_array($reasonCategory, EXAM_ELIGIBILITY_REASON_CATEGORIES, true)) {
        return ['success' => false, 'message' => 'Invalid reason category.'];
    }

    $studentCheckStmt = mysqli_prepare($conn, 'SELECT id FROM students WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($studentCheckStmt, 'i', $studentId);
    mysqli_stmt_execute($studentCheckStmt);
    $studentExists = mysqli_fetch_assoc(mysqli_stmt_get_result($studentCheckStmt));
    mysqli_stmt_close($studentCheckStmt);
    if ($studentExists === null) {
        return ['success' => false, 'message' => 'Student not found.'];
    }

    $cleanNotes = normalize_string($notes, 500) ?: null;

    // Restore-if-soft-deleted-exists pattern -- UNIQUE(exam_id, student_id)
    // does not distinguish is_deleted, the same bug class caught repeatedly
    // this phase (exam_service.php, exam_timetable_service.php,
    // exam_invigilator_service.php).
    $existingStmt = mysqli_prepare($conn, 'SELECT id FROM exam_eligibility_exceptions WHERE exam_id = ? AND student_id = ? LIMIT 1');
    mysqli_stmt_bind_param($existingStmt, 'ii', $examId, $studentId);
    mysqli_stmt_execute($existingStmt);
    $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($existingStmt));
    mysqli_stmt_close($existingStmt);

    $before = $existing !== null ? get_eligibility_override_by_id($conn, (int) $existing['id']) : null;

    mysqli_begin_transaction($conn);
    if ($existing !== null) {
        $newId = (int) $existing['id'];
        $stmt = mysqli_prepare($conn, 'UPDATE exam_eligibility_exceptions SET override_status = ?, reason_category = ?, reason_notes = ?, decided_by = ?, decided_at = CURRENT_TIMESTAMP, is_deleted = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'sssii', $status, $reasonCategory, $cleanNotes, $actorUserId, $newId);
        $ok = mysqli_stmt_execute($stmt);
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT INTO exam_eligibility_exceptions (exam_id, student_id, override_status, reason_category, reason_notes, decided_by, decided_at) VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)');
        mysqli_stmt_bind_param($stmt, 'iisssi', $examId, $studentId, $status, $reasonCategory, $cleanNotes, $actorUserId);
        $ok = mysqli_stmt_execute($stmt);
        $newId = (int) mysqli_insert_id($conn);
    }
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Set eligibility override failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to record eligibility decision.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_ELIGIBILITY_OVERRIDE', 'exam_eligibility_exceptions', $newId, $before, ['override_status' => $status, 'reason_category' => $reasonCategory, 'notes' => $cleanNotes]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to record eligibility decision.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Eligibility decision recorded.', 'data' => ['id' => $newId]];
}

// Inverse of set_eligibility_override() -- reverts a student back to the
// computed-only result, same CRUD-pair precedent as archive/restore_exam_type().
function clear_eligibility_override(mysqli $conn, int $actorUserId, int $examId, int $studentId): array
{
    $before = get_eligibility_override($conn, $examId, $studentId);
    if ($before === null) {
        return ['success' => false, 'message' => 'No override exists for this student.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE exam_eligibility_exceptions SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $before['id']);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to clear the override.'];
    }

    insert_audit_log($conn, $actorUserId, 'EXAM_ELIGIBILITY_OVERRIDE_CLEAR', 'exam_eligibility_exceptions', $before['id'], $before, null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Override cleared. Eligibility now follows the computed result.'];
}
