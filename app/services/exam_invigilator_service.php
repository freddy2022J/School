<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/exam_timetable_service.php';

// ============================================================
// Row normalizers / select
// ============================================================

function exam_invigilator_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'exam_timetable_entry_id' => (int) $row['exam_timetable_entry_id'],
        'teacher_user_id' => (int) $row['teacher_user_id'],
        'teacher_name' => $row['teacher_name'] ?? null,
        'assigned_by' => isset($row['assigned_by']) ? (int) $row['assigned_by'] : null,
        'assigned_by_name' => $row['assigned_by_name'] ?? null,
        'created_at' => (string) $row['created_at'],
    ];
}

function exam_invigilator_select_sql(): string
{
    return "SELECT ei.*, u.full_name AS teacher_name, ab.full_name AS assigned_by_name
            FROM exam_invigilators ei
            JOIN users u ON u.id = ei.teacher_user_id
            LEFT JOIN users ab ON ab.id = ei.assigned_by";
}

function get_exam_invigilators(mysqli $conn, int $entryId): array
{
    $sql = exam_invigilator_select_sql() . ' WHERE ei.exam_timetable_entry_id = ? AND ei.is_deleted = 0 ORDER BY u.full_name ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $entryId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = exam_invigilator_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_exam_invigilator(mysqli $conn, int $id): ?array
{
    $sql = exam_invigilator_select_sql() . ' WHERE ei.id = ? AND ei.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? exam_invigilator_row_to_array($row) : null;
}

// Board data for invigilators.php: every entry for this exam, each carrying
// its own current invigilator list. One query for all assignments (grouped
// in PHP) rather than an N+1 per entry.
function get_exam_invigilator_board(mysqli $conn, int $examId): array
{
    $entries = get_exam_timetable_entries($conn, $examId);

    $sql = exam_invigilator_select_sql() . '
            JOIN exam_timetable_entries ete ON ete.id = ei.exam_timetable_entry_id
            WHERE ete.exam_id = ? AND ei.is_deleted = 0 AND ete.is_deleted = 0
            ORDER BY u.full_name ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $examId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $byEntry = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $byEntry[(int) $row['exam_timetable_entry_id']][] = exam_invigilator_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    foreach ($entries as &$entry) {
        $entry['invigilators'] = $byEntry[$entry['id']] ?? [];
    }
    unset($entry);

    return $entries;
}

// Powers modules/exam_timetable/my.php's "My Invigilation Duties" section --
// reuses exam_entry_select_sql()/exam_entry_row_to_array() from
// exam_timetable_service.php so callers get the same full entry shape
// (class/subject/period names included) as everywhere else.
function get_teacher_invigilation_duties(mysqli $conn, int $teacherUserId): array
{
    $sql = exam_entry_select_sql() . '
            JOIN exam_invigilators ei ON ei.exam_timetable_entry_id = ete.id
            WHERE ei.teacher_user_id = ? AND ei.is_deleted = 0 AND ete.is_deleted = 0
            ORDER BY ete.exam_date ASC, ep.period_order ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $teacherUserId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = exam_entry_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// ============================================================
// Slot-conflict check
// ============================================================

// Mirrors exam_teacher_slot_conflict() in exam_timetable_service.php, scoped
// to exam_invigilators instead. The DB's UNIQUE(exam_timetable_entry_id,
// teacher_user_id) only stops a duplicate assignment to the SAME entry, not
// a double-booking across two different entries at the same date/period --
// this query-based check is the only real guard against that.
function invigilator_slot_conflict(mysqli $conn, int $teacherUserId, string $examDate, int $examPeriodId, ?int $excludeInvigilatorId = null): bool
{
    $sql = 'SELECT 1 FROM exam_invigilators ei
            JOIN exam_timetable_entries ete ON ete.id = ei.exam_timetable_entry_id
            WHERE ei.teacher_user_id = ? AND ete.exam_date = ? AND ete.exam_period_id = ?
              AND ei.is_deleted = 0 AND ete.is_deleted = 0' . ($excludeInvigilatorId !== null ? ' AND ei.id != ?' : '') . ' LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if ($excludeInvigilatorId !== null) {
        mysqli_stmt_bind_param($stmt, 'isii', $teacherUserId, $examDate, $examPeriodId, $excludeInvigilatorId);
    } else {
        mysqli_stmt_bind_param($stmt, 'isi', $teacherUserId, $examDate, $examPeriodId);
    }
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row !== null;
}

// ============================================================
// Assign / unassign
// ============================================================

function assign_invigilator(mysqli $conn, int $actorUserId, int $entryId, int $teacherUserId): array
{
    $entry = get_exam_timetable_entry($conn, $entryId);
    if ($entry === null) {
        return ['success' => false, 'message' => 'Exam entry not found.'];
    }

    $teacherCheckStmt = mysqli_prepare($conn, "SELECT 1 FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.code = 'teacher' AND u.is_active = 1 AND u.is_deleted = 0 LIMIT 1");
    mysqli_stmt_bind_param($teacherCheckStmt, 'i', $teacherUserId);
    mysqli_stmt_execute($teacherCheckStmt);
    $validTeacher = mysqli_fetch_assoc(mysqli_stmt_get_result($teacherCheckStmt));
    mysqli_stmt_close($teacherCheckStmt);
    if ($validTeacher === null) {
        return ['success' => false, 'message' => 'Select a valid teacher.', 'errors' => ['teacher_user_id' => 'Invalid.']];
    }

    // A subject's own teacher cannot invigilate their own exam sitting.
    if ($entry['teacher_user_id'] !== null && $entry['teacher_user_id'] === $teacherUserId) {
        return ['success' => false, 'message' => 'The subject teacher cannot invigilate their own exam.'];
    }

    if (invigilator_slot_conflict($conn, $teacherUserId, $entry['exam_date'], $entry['exam_period_id'])) {
        return ['success' => false, 'message' => 'This teacher is already invigilating another exam at that date and period.'];
    }
    // exam_teacher_slot_conflict() comes from exam_timetable_service.php --
    // catches the case where this teacher is already the SUBJECT teacher of
    // a different sitting at the same date+period (can't be in two rooms
    // at once regardless of which role puts them there).
    if (exam_teacher_slot_conflict($conn, $teacherUserId, $entry['exam_date'], $entry['exam_period_id'])) {
        return ['success' => false, 'message' => 'This teacher is already the subject teacher for another exam at that date and period.'];
    }

    // Restore-if-soft-deleted-exists pattern (same bug class caught in
    // exam_service.php's add_exam_subject() and exam_timetable_service.php's
    // add_exam_entry()) -- UNIQUE(exam_timetable_entry_id, teacher_user_id)
    // does not distinguish is_deleted, so a plain INSERT after a prior
    // unassign would hit a duplicate-key failure.
    $existingStmt = mysqli_prepare($conn, 'SELECT id, is_deleted FROM exam_invigilators WHERE exam_timetable_entry_id = ? AND teacher_user_id = ? LIMIT 1');
    mysqli_stmt_bind_param($existingStmt, 'ii', $entryId, $teacherUserId);
    mysqli_stmt_execute($existingStmt);
    $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($existingStmt));
    mysqli_stmt_close($existingStmt);
    if ($existing !== null && ((int) $existing['is_deleted']) === 0) {
        return ['success' => false, 'message' => 'This teacher is already assigned to invigilate this exam.'];
    }

    mysqli_begin_transaction($conn);
    if ($existing !== null) {
        $newId = (int) $existing['id'];
        $stmt = mysqli_prepare($conn, 'UPDATE exam_invigilators SET assigned_by = ?, is_deleted = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $actorUserId, $newId);
        $ok = mysqli_stmt_execute($stmt);
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT INTO exam_invigilators (exam_timetable_entry_id, teacher_user_id, assigned_by) VALUES (?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'iii', $entryId, $teacherUserId, $actorUserId);
        $ok = mysqli_stmt_execute($stmt);
        $newId = (int) mysqli_insert_id($conn);
    }
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Assign invigilator failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to assign invigilator.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_INVIGILATOR_ASSIGN', 'exam_invigilators', $newId, null, ['exam_timetable_entry_id' => $entryId, 'teacher_user_id' => $teacherUserId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to assign invigilator.'];
    }

    mysqli_commit($conn);
    notify_invigilator_assigned($conn, $entry['exam_id'], $entryId, $teacherUserId);
    return ['success' => true, 'message' => 'Invigilator assigned.', 'data' => ['id' => $newId]];
}

function unassign_invigilator(mysqli $conn, int $actorUserId, int $invigilatorId): array
{
    $before = get_exam_invigilator($conn, $invigilatorId);
    if ($before === null) {
        return ['success' => false, 'message' => 'Invigilator assignment not found.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE exam_invigilators SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $invigilatorId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to remove invigilator.'];
    }

    insert_audit_log($conn, $actorUserId, 'EXAM_INVIGILATOR_UNASSIGN', 'exam_invigilators', $invigilatorId, $before, null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Invigilator removed.'];
}

// ============================================================
// Workload / suggestions
// ============================================================

// Candidate pool for invigilation duty: every active teacher-role account.
// Kept local (same query shape as homework_service.php's get_teacher_users())
// rather than requiring homework_service.php, to avoid a surprising
// cross-module coupling -- same reasoning exam_service.php already documents
// for teacher_teaches_class_subject_for_exam().
function get_exam_invigilator_candidate_pool(mysqli $conn): array
{
    $sql = "SELECT u.id, u.full_name FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE r.code = 'teacher' AND u.is_active = 1 AND u.is_deleted = 0
            ORDER BY u.full_name ASC";
    $result = mysqli_query($conn, $sql);

    return $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
}

function get_invigilator_workload(mysqli $conn, int $teacherUserId): array
{
    $sql = 'SELECT COUNT(*) AS invigilation_count
            FROM exam_invigilators ei
            JOIN exam_timetable_entries ete ON ete.id = ei.exam_timetable_entry_id
            WHERE ei.teacher_user_id = ? AND ei.is_deleted = 0 AND ete.is_deleted = 0';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $teacherUserId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return [
        'teacher_user_id' => $teacherUserId,
        'invigilation_count' => (int) ($row['invigilation_count'] ?? 0),
    ];
}

// Ordered ascending by current load -- least-loaded teacher first, the
// direct ordering input suggest_invigilators_for_entry() consumes.
function get_all_invigilator_workloads(mysqli $conn): array
{
    $teachers = get_exam_invigilator_candidate_pool($conn);

    $rows = [];
    foreach ($teachers as $t) {
        $workload = get_invigilator_workload($conn, (int) $t['id']);
        $workload['teacher_name'] = $t['full_name'];
        $rows[] = $workload;
    }

    usort($rows, fn (array $a, array $b): int => $a['invigilation_count'] <=> $b['invigilation_count']);

    return $rows;
}

// Excludes the entry's own subject teacher (cannot invigilate their own
// exam) and anyone already assigned to THIS entry, then drops anyone
// already invigilating elsewhere at the exact same date+period. Remaining
// candidates come back pre-ordered by current invigilation load ascending.
function suggest_invigilators_for_entry(mysqli $conn, int $entryId): array
{
    $entry = get_exam_timetable_entry($conn, $entryId);
    if ($entry === null) {
        return [];
    }

    $exclude = array_column(get_exam_invigilators($conn, $entryId), 'teacher_user_id');
    if ($entry['teacher_user_id'] !== null) {
        $exclude[] = $entry['teacher_user_id'];
    }

    $candidates = [];
    foreach (get_all_invigilator_workloads($conn) as $w) {
        if (in_array($w['teacher_user_id'], $exclude, true)) {
            continue;
        }
        if (invigilator_slot_conflict($conn, $w['teacher_user_id'], $entry['exam_date'], $entry['exam_period_id'])) {
            continue;
        }
        if (exam_teacher_slot_conflict($conn, $w['teacher_user_id'], $entry['exam_date'], $entry['exam_period_id'])) {
            continue;
        }
        $candidates[] = $w;
    }

    return $candidates;
}

// ============================================================
// Notifications
// ============================================================

function notify_invigilator_assigned(mysqli $conn, int $examId, int $entryId, int $teacherUserId): void
{
    if (!get_exam_settings($conn)['notifications_enabled']) {
        return;
    }

    $entry = get_exam_timetable_entry($conn, $entryId);
    if ($entry === null) {
        return;
    }

    $message = 'You have been assigned to invigilate "' . ($entry['subject_name'] ?? 'an exam') . '" (' . $entry['class_name'] . ') on ' . $entry['exam_date'] . ' during ' . $entry['period_name'] . '.';
    $stmt = mysqli_prepare($conn, "INSERT INTO exam_notifications (exam_id, exam_timetable_entry_id, recipient_user_id, event_type, message) VALUES (?, ?, ?, 'invigilation_assigned', ?)");
    mysqli_stmt_bind_param($stmt, 'iiis', $examId, $entryId, $teacherUserId, $message);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}
