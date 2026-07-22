<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/subject_service.php';

// A configurable ceiling used only to flag overloaded teachers in the
// workload view -- schools vary widely here, this is a sane default, not a
// hard rule enforced anywhere.
const MAX_TEACHER_WEEKLY_HOURS = 30;

function teacher_allocation_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'class_subject_id' => (int) $row['class_subject_id'],
        'teacher_user_id' => (int) $row['teacher_user_id'],
        'teacher_name' => $row['teacher_name'] ?? null,
        'term_id' => isset($row['term_id']) ? (int) $row['term_id'] : null,
        'term_name' => $row['term_name'] ?? null,
        'max_lessons' => isset($row['max_lessons']) ? (int) $row['max_lessons'] : null,
        'appointment_date' => $row['appointment_date'],
        'end_date' => $row['end_date'],
        'is_current' => ((int) $row['is_current']) === 1,
        'status' => (string) $row['status'],
    ];
}

function get_teacher_allocation_history(mysqli $conn, int $classSubjectId): array
{
    $sql = "SELECT ta.*, u.full_name AS teacher_name, t.name AS term_name
            FROM teacher_allocations ta
            JOIN users u ON u.id = ta.teacher_user_id
            LEFT JOIN terms t ON t.id = ta.term_id
            WHERE ta.class_subject_id = ? AND ta.is_deleted = 0
            ORDER BY ta.is_current DESC, ta.appointment_date DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $classSubjectId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = teacher_allocation_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function assign_teacher_to_class_subject(mysqli $conn, int $actorUserId, int $classSubjectId, int $teacherUserId, ?int $termId, ?int $maxLessons, ?string $appointmentDate): array
{
    $classSubject = get_class_subject($conn, $classSubjectId);
    if ($classSubject === null) {
        return ['success' => false, 'message' => 'This class-subject assignment was not found.'];
    }

    $appointmentDate = normalize_string((string) $appointmentDate, 20) ?: date('Y-m-d');

    mysqli_begin_transaction($conn);

    $endStmt = mysqli_prepare($conn, "UPDATE teacher_allocations SET is_current = 0, status = 'ended', end_date = CURDATE(), updated_at = CURRENT_TIMESTAMP WHERE class_subject_id = ? AND is_current = 1");
    mysqli_stmt_bind_param($endStmt, 'i', $classSubjectId);
    mysqli_stmt_execute($endStmt);
    mysqli_stmt_close($endStmt);

    $sql = 'INSERT INTO teacher_allocations (class_subject_id, teacher_user_id, term_id, max_lessons, appointment_date, is_current, status, created_by)
            VALUES (?, ?, ?, ?, ?, 1, \'active\', ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iiiisi', $classSubjectId, $teacherUserId, $termId, $maxLessons, $appointmentDate, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Assign teacher allocation failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to assign teacher.'];
    }

    $updateStmt = mysqli_prepare($conn, 'UPDATE class_subjects SET teacher_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($updateStmt, 'ii', $teacherUserId, $classSubjectId);
    $updateOk = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$updateOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to assign teacher.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'TEACHER_ALLOCATION_ASSIGN', 'teacher_allocations', $newId, ['teacher_user_id' => $classSubject['teacher_user_id']], ['teacher_user_id' => $teacherUserId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to assign teacher.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Teacher assigned.', 'data' => ['id' => $newId]];
}

function end_teacher_allocation(mysqli $conn, int $actorUserId, int $classSubjectId): array
{
    $classSubject = get_class_subject($conn, $classSubjectId);
    if ($classSubject === null) {
        return ['success' => false, 'message' => 'This class-subject assignment was not found.'];
    }
    if ($classSubject['teacher_user_id'] === null) {
        return ['success' => false, 'message' => 'No teacher is currently assigned.'];
    }

    mysqli_begin_transaction($conn);

    $endStmt = mysqli_prepare($conn, "UPDATE teacher_allocations SET is_current = 0, status = 'ended', end_date = CURDATE(), updated_at = CURRENT_TIMESTAMP WHERE class_subject_id = ? AND is_current = 1");
    mysqli_stmt_bind_param($endStmt, 'i', $classSubjectId);
    $endOk = mysqli_stmt_execute($endStmt);
    mysqli_stmt_close($endStmt);

    if (!$endOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to end teacher allocation.'];
    }

    $updateStmt = mysqli_prepare($conn, 'UPDATE class_subjects SET teacher_user_id = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($updateStmt, 'i', $classSubjectId);
    $updateOk = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$updateOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to end teacher allocation.'];
    }

    insert_audit_log($conn, $actorUserId, 'TEACHER_ALLOCATION_END', 'class_subjects', $classSubjectId, ['teacher_user_id' => $classSubject['teacher_user_id']], ['teacher_user_id' => null]);

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Teacher allocation ended.'];
}

function get_teacher_workload(mysqli $conn, int $teacherUserId): array
{
    $sql = "SELECT
                (SELECT COALESCE(SUM(weekly_hours), 0) FROM class_subjects WHERE teacher_user_id = ? AND status = 'active' AND is_deleted = 0) AS total_weekly_hours,
                (SELECT COUNT(*) FROM class_subjects WHERE teacher_user_id = ? AND status = 'active' AND is_deleted = 0) AS subject_assignment_count,
                (SELECT COUNT(DISTINCT class_id) FROM class_subjects WHERE teacher_user_id = ? AND status = 'active' AND is_deleted = 0) AS class_count,
                (SELECT COUNT(*) FROM class_teachers WHERE user_id = ? AND is_current = 1 AND is_deleted = 0) AS class_teacher_count,
                (SELECT COUNT(*) FROM department_heads WHERE user_id = ? AND is_current = 1 AND is_deleted = 0) AS hod_count";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iiiii', $teacherUserId, $teacherUserId, $teacherUserId, $teacherUserId, $teacherUserId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    $totalHours = (int) ($row['total_weekly_hours'] ?? 0);

    return [
        'teacher_user_id' => $teacherUserId,
        'total_weekly_hours' => $totalHours,
        'subject_assignment_count' => (int) ($row['subject_assignment_count'] ?? 0),
        'class_count' => (int) ($row['class_count'] ?? 0),
        'class_teacher_count' => (int) ($row['class_teacher_count'] ?? 0),
        'hod_count' => (int) ($row['hod_count'] ?? 0),
        'is_overloaded' => $totalHours > MAX_TEACHER_WEEKLY_HOURS,
    ];
}

function get_all_teacher_workloads(mysqli $conn): array
{
    $sql = "SELECT DISTINCT u.id, u.full_name FROM users u
            WHERE u.is_deleted = 0 AND (
                EXISTS (SELECT 1 FROM class_subjects cs WHERE cs.teacher_user_id = u.id AND cs.is_deleted = 0)
                OR EXISTS (SELECT 1 FROM class_teachers ct WHERE ct.user_id = u.id AND ct.is_current = 1 AND ct.is_deleted = 0)
                OR EXISTS (SELECT 1 FROM department_heads dh WHERE dh.user_id = u.id AND dh.is_current = 1 AND dh.is_deleted = 0)
            )
            ORDER BY u.full_name ASC";
    $result = mysqli_query($conn, $sql);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $workload = get_teacher_workload($conn, (int) $row['id']);
            $workload['teacher_name'] = $row['full_name'];
            $rows[] = $workload;
        }
    }

    return $rows;
}

function get_unassigned_class_subjects(mysqli $conn): array
{
    $sql = "SELECT cs.id, c.name AS class_name, s.name AS subject_name, y.name AS academic_year_name
            FROM class_subjects cs
            JOIN classes c ON c.id = cs.class_id
            JOIN subjects s ON s.id = cs.subject_id
            JOIN academic_years y ON y.id = cs.academic_year_id
            WHERE cs.teacher_user_id IS NULL AND cs.is_deleted = 0 AND cs.status = 'active'
            ORDER BY c.display_order ASC, s.name ASC";
    $result = mysqli_query($conn, $sql);

    return $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
}

function get_classes_without_class_teacher(mysqli $conn): array
{
    $sql = "SELECT c.id, c.name FROM classes c
            WHERE c.is_deleted = 0
              AND NOT EXISTS (SELECT 1 FROM class_teachers ct WHERE ct.class_id = c.id AND ct.is_current = 1 AND ct.is_deleted = 0)
            ORDER BY c.display_order ASC";
    $result = mysqli_query($conn, $sql);

    return $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
}
