<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/exam_service.php';

// ============================================================
// Exam periods
// ============================================================

function exam_period_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'start_time' => (string) $row['start_time'],
        'end_time' => (string) $row['end_time'],
        'period_order' => (int) $row['period_order'],
    ];
}

function get_exam_periods(mysqli $conn): array
{
    $result = mysqli_query($conn, 'SELECT * FROM exam_periods WHERE is_deleted = 0 ORDER BY period_order ASC');
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = exam_period_row_to_array($row);
        }
    }

    return $rows;
}

function get_exam_period(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM exam_periods WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? exam_period_row_to_array($row) : null;
}

function validate_exam_period_input(mysqli $conn, array $input, ?int $excludeId = null): array
{
    $errors = [];
    $name = normalize_string((string) ($input['name'] ?? ''), 50);
    $startTime = (string) ($input['start_time'] ?? '');
    $endTime = (string) ($input['end_time'] ?? '');

    if ($name === '') {
        $errors['name'] = 'Name is required.';
    }
    if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $startTime)) {
        $errors['start_time'] = 'Enter a valid start time.';
    }
    if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $endTime)) {
        $errors['end_time'] = 'Enter a valid end time.';
    }
    if (empty($errors['start_time']) && empty($errors['end_time']) && $endTime <= $startTime) {
        $errors['end_time'] = 'End time must be after start time.';
    }

    $order = (int) ($input['period_order'] ?? 0);
    if ($order <= 0) {
        $errors['period_order'] = 'Order must be a positive number.';
    } else {
        $sql = 'SELECT id FROM exam_periods WHERE period_order = ? AND is_deleted = 0' . ($excludeId !== null ? ' AND id != ?' : '') . ' LIMIT 1';
        $stmt = mysqli_prepare($conn, $sql);
        if ($excludeId !== null) {
            mysqli_stmt_bind_param($stmt, 'ii', $order, $excludeId);
        } else {
            mysqli_stmt_bind_param($stmt, 'i', $order);
        }
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if ($exists) {
            $errors['period_order'] = 'That order number is already in use.';
        }
    }

    return $errors;
}

function create_exam_period(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_exam_period_input($conn, $input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Please correct the errors below.', 'errors' => $errors];
    }

    $name = normalize_string((string) $input['name'], 50);
    $startTime = (string) $input['start_time'];
    $endTime = (string) $input['end_time'];
    $order = (int) $input['period_order'];

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'INSERT INTO exam_periods (name, start_time, end_time, period_order) VALUES (?, ?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'sssi', $name, $startTime, $endTime, $order);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create period.'];
    }

    insert_audit_log($conn, $actorUserId, 'EXAM_PERIOD_CREATE', 'exam_periods', $newId, null, ['name' => $name]);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Period created.', 'data' => ['id' => $newId]];
}

function update_exam_period(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_exam_period($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Period not found.'];
    }

    $errors = validate_exam_period_input($conn, $input, $id);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Please correct the errors below.', 'errors' => $errors];
    }

    $name = normalize_string((string) $input['name'], 50);
    $startTime = (string) $input['start_time'];
    $endTime = (string) $input['end_time'];
    $order = (int) $input['period_order'];

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE exam_periods SET name = ?, start_time = ?, end_time = ?, period_order = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'sssii', $name, $startTime, $endTime, $order, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update period.'];
    }

    insert_audit_log($conn, $actorUserId, 'EXAM_PERIOD_UPDATE', 'exam_periods', $id, $before, ['name' => $name]);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Period updated.'];
}

function delete_exam_period(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_exam_period($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Period not found.'];
    }

    $usedStmt = mysqli_prepare($conn, 'SELECT id FROM exam_timetable_entries WHERE exam_period_id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($usedStmt, 'i', $id);
    mysqli_stmt_execute($usedStmt);
    $inUse = mysqli_fetch_assoc(mysqli_stmt_get_result($usedStmt));
    mysqli_stmt_close($usedStmt);
    if ($inUse) {
        return ['success' => false, 'message' => 'This period is used by at least one scheduled exam entry and cannot be deleted.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE exam_periods SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete period.'];
    }

    insert_audit_log($conn, $actorUserId, 'EXAM_PERIOD_DELETE', 'exam_periods', $id, $before, null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Period deleted.'];
}

// ============================================================
// Exam timetable entries
// ============================================================

function exam_entry_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'exam_id' => (int) $row['exam_id'],
        'exam_subject_id' => (int) $row['exam_subject_id'],
        'class_id' => (int) $row['class_id'],
        'class_name' => $row['class_name'] ?? null,
        'subject_name' => $row['subject_name'] ?? null,
        'teacher_user_id' => isset($row['teacher_user_id']) ? (int) $row['teacher_user_id'] : null,
        'teacher_name' => $row['teacher_name'] ?? null,
        'duration_minutes' => isset($row['duration_minutes']) ? (int) $row['duration_minutes'] : null,
        'exam_date' => (string) $row['exam_date'],
        'exam_period_id' => (int) $row['exam_period_id'],
        'period_name' => $row['period_name'] ?? null,
        'period_start_time' => $row['period_start_time'] ?? null,
        'period_end_time' => $row['period_end_time'] ?? null,
        'room_name' => $row['room_name'],
        'is_locked' => ((int) $row['is_locked']) === 1,
        'notes' => $row['notes'],
        'created_at' => (string) $row['created_at'],
    ];
}

function exam_entry_select_sql(): string
{
    return "SELECT ete.*, c.name AS class_name, sub.name AS subject_name, u.full_name AS teacher_name,
                es.duration_minutes, ep.name AS period_name, ep.start_time AS period_start_time, ep.end_time AS period_end_time
            FROM exam_timetable_entries ete
            JOIN exam_subjects es ON es.id = ete.exam_subject_id
            JOIN class_subjects cs ON cs.id = es.class_subject_id
            JOIN classes c ON c.id = cs.class_id
            JOIN subjects sub ON sub.id = cs.subject_id
            LEFT JOIN users u ON u.id = ete.teacher_user_id
            JOIN exam_periods ep ON ep.id = ete.exam_period_id";
}

function get_exam_timetable_entries(mysqli $conn, int $examId): array
{
    $sql = exam_entry_select_sql() . ' WHERE ete.exam_id = ? AND ete.is_deleted = 0 ORDER BY ete.exam_date ASC, ep.period_order ASC, c.display_order ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $examId);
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

// One teacher's own subject-teaching sittings across EVERY (non-archived)
// exam -- powers modules/exam_timetable/my.php's "My Exam Duties" list.
function get_teacher_exam_entries(mysqli $conn, int $teacherUserId): array
{
    $sql = "SELECT ete.*, c.name AS class_name, sub.name AS subject_name, u.full_name AS teacher_name,
                es.duration_minutes, ep.name AS period_name, ep.start_time AS period_start_time, ep.end_time AS period_end_time,
                e.name AS exam_name
            FROM exam_timetable_entries ete
            JOIN exam_subjects es ON es.id = ete.exam_subject_id
            JOIN class_subjects cs ON cs.id = es.class_subject_id
            JOIN classes c ON c.id = cs.class_id
            JOIN subjects sub ON sub.id = cs.subject_id
            LEFT JOIN users u ON u.id = ete.teacher_user_id
            JOIN exam_periods ep ON ep.id = ete.exam_period_id
            JOIN exams e ON e.id = ete.exam_id
            WHERE ete.teacher_user_id = ? AND ete.is_deleted = 0 AND e.is_deleted = 0 AND e.status != 'archived'
            ORDER BY ete.exam_date ASC, ep.period_order ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $teacherUserId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $entry = exam_entry_row_to_array($row);
            $entry['exam_name'] = (string) $row['exam_name'];
            $rows[] = $entry;
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// Cross-exam, date-ranged entry list -- powers modules/exams/calendar.php's
// month grid, where entries from many different exams may fall in the same
// visible month. Excludes archived exams (nothing actionable to show for
// those); draft and published both appear, since staff planning benefits
// from seeing a draft schedule before it's published.
function get_exam_entries_in_date_range(mysqli $conn, string $startDate, string $endDate): array
{
    $sql = "SELECT ete.*, c.name AS class_name, sub.name AS subject_name, u.full_name AS teacher_name,
                es.duration_minutes, ep.name AS period_name, ep.start_time AS period_start_time, ep.end_time AS period_end_time,
                e.name AS exam_name, e.status AS exam_status
            FROM exam_timetable_entries ete
            JOIN exam_subjects es ON es.id = ete.exam_subject_id
            JOIN class_subjects cs ON cs.id = es.class_subject_id
            JOIN classes c ON c.id = cs.class_id
            JOIN subjects sub ON sub.id = cs.subject_id
            LEFT JOIN users u ON u.id = ete.teacher_user_id
            JOIN exam_periods ep ON ep.id = ete.exam_period_id
            JOIN exams e ON e.id = ete.exam_id
            WHERE ete.is_deleted = 0 AND e.is_deleted = 0 AND e.status != 'archived'
              AND ete.exam_date BETWEEN ? AND ?
            ORDER BY ete.exam_date ASC, ep.period_order ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ss', $startDate, $endDate);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $entry = exam_entry_row_to_array($row);
            $entry['exam_name'] = (string) $row['exam_name'];
            $entry['exam_status'] = (string) $row['exam_status'];
            $rows[] = $entry;
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_exam_timetable_entry(mysqli $conn, int $id): ?array
{
    $sql = exam_entry_select_sql() . ' WHERE ete.id = ? AND ete.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? exam_entry_row_to_array($row) : null;
}

// Query-based pre-checks. class_id has a DB unique constraint too (belt and
// suspenders, gives a friendly error instead of a raw DB failure);
// teacher_user_id is nullable and NOT part of any unique key, so this is
// the only thing preventing a teacher double-booking at write time (same
// reasoning teacher_slot_conflict() already documents in timetable_service.php).
function exam_class_slot_conflict(mysqli $conn, int $classId, string $examDate, int $examPeriodId, ?int $excludeEntryId = null): bool
{
    $sql = 'SELECT 1 FROM exam_timetable_entries WHERE class_id = ? AND exam_date = ? AND exam_period_id = ? AND is_deleted = 0' . ($excludeEntryId !== null ? ' AND id != ?' : '') . ' LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if ($excludeEntryId !== null) {
        mysqli_stmt_bind_param($stmt, 'isii', $classId, $examDate, $examPeriodId, $excludeEntryId);
    } else {
        mysqli_stmt_bind_param($stmt, 'isi', $classId, $examDate, $examPeriodId);
    }
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row !== null;
}

function exam_teacher_slot_conflict(mysqli $conn, int $teacherUserId, string $examDate, int $examPeriodId, ?int $excludeEntryId = null): bool
{
    $sql = 'SELECT 1 FROM exam_timetable_entries WHERE teacher_user_id = ? AND exam_date = ? AND exam_period_id = ? AND is_deleted = 0' . ($excludeEntryId !== null ? ' AND id != ?' : '') . ' LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if ($excludeEntryId !== null) {
        mysqli_stmt_bind_param($stmt, 'isii', $teacherUserId, $examDate, $examPeriodId, $excludeEntryId);
    } else {
        mysqli_stmt_bind_param($stmt, 'isi', $teacherUserId, $examDate, $examPeriodId);
    }
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row !== null;
}

function add_exam_entry(mysqli $conn, int $actorUserId, int $examSubjectId, string $examDate, int $examPeriodId, ?string $roomName = null): array
{
    $examSubject = get_exam_subject($conn, $examSubjectId);
    if ($examSubject === null) {
        return ['success' => false, 'message' => 'Exam subject not found.'];
    }
    if (!is_valid_date($examDate)) {
        return ['success' => false, 'message' => 'Enter a valid date.'];
    }
    if (get_exam_period($conn, $examPeriodId) === null) {
        return ['success' => false, 'message' => 'Select a valid period.'];
    }

    // Check for ANY existing row (including soft-deleted), not just an
    // active one -- UNIQUE(exam_subject_id) does not distinguish is_deleted,
    // so a plain INSERT after a prior remove/regenerate would hit a
    // duplicate-key failure. Restore-and-refresh the old row instead, same
    // fix and precedent as add_exam_subject() in exam_service.php.
    $existingStmt = mysqli_prepare($conn, 'SELECT id, is_deleted FROM exam_timetable_entries WHERE exam_subject_id = ? LIMIT 1');
    mysqli_stmt_bind_param($existingStmt, 'i', $examSubjectId);
    mysqli_stmt_execute($existingStmt);
    $existingRow = mysqli_fetch_assoc(mysqli_stmt_get_result($existingStmt));
    mysqli_stmt_close($existingStmt);
    if ($existingRow !== null && ((int) $existingRow['is_deleted']) === 0) {
        return ['success' => false, 'message' => 'This subject already has a scheduled sitting.'];
    }

    $classId = (int) $examSubject['class_id'];
    $teacherUserId = $examSubject['teacher_user_id'];

    if (exam_class_slot_conflict($conn, $classId, $examDate, $examPeriodId)) {
        return ['success' => false, 'message' => 'This class already has an exam at that date and period.'];
    }
    if ($teacherUserId !== null && exam_teacher_slot_conflict($conn, (int) $teacherUserId, $examDate, $examPeriodId)) {
        return ['success' => false, 'message' => 'This teacher already has an exam at that date and period.'];
    }

    $roomName = $roomName !== null ? (normalize_string($roomName, 100) ?: null) : null;
    $examId = $examSubject['exam_id'];

    mysqli_begin_transaction($conn);
    if ($existingRow !== null) {
        $newId = (int) $existingRow['id'];
        $stmt = mysqli_prepare($conn, 'UPDATE exam_timetable_entries SET class_id = ?, teacher_user_id = ?, exam_date = ?, exam_period_id = ?, room_name = ?, is_locked = 0, notes = NULL, created_by = ?, is_deleted = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'iisisii', $classId, $teacherUserId, $examDate, $examPeriodId, $roomName, $actorUserId, $newId);
        $ok = mysqli_stmt_execute($stmt);
    } else {
        $stmt = mysqli_prepare($conn, 'INSERT INTO exam_timetable_entries (exam_id, exam_subject_id, class_id, teacher_user_id, exam_date, exam_period_id, room_name, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'iiiisisi', $examId, $examSubjectId, $classId, $teacherUserId, $examDate, $examPeriodId, $roomName, $actorUserId);
        $ok = mysqli_stmt_execute($stmt);
        $newId = (int) mysqli_insert_id($conn);
    }
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Add exam entry failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to schedule this subject -- that slot may already be taken.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_ENTRY_ADD', 'exam_timetable_entries', $newId, null, ['exam_subject_id' => $examSubjectId, 'exam_date' => $examDate, 'exam_period_id' => $examPeriodId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to schedule this subject.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Exam scheduled.', 'data' => ['id' => $newId]];
}

function move_exam_entry(mysqli $conn, int $actorUserId, int $entryId, string $newDate, int $newPeriodId): array
{
    $before = get_exam_timetable_entry($conn, $entryId);
    if ($before === null) {
        return ['success' => false, 'message' => 'Entry not found.'];
    }
    if ($before['is_locked']) {
        return ['success' => false, 'message' => 'This entry is locked. Unlock it first.'];
    }
    if (!is_valid_date($newDate)) {
        return ['success' => false, 'message' => 'Enter a valid date.'];
    }
    if (get_exam_period($conn, $newPeriodId) === null) {
        return ['success' => false, 'message' => 'Select a valid period.'];
    }

    if (exam_class_slot_conflict($conn, $before['class_id'], $newDate, $newPeriodId, $entryId)) {
        return ['success' => false, 'message' => 'This class already has an exam at that date and period.'];
    }
    if ($before['teacher_user_id'] !== null && exam_teacher_slot_conflict($conn, $before['teacher_user_id'], $newDate, $newPeriodId, $entryId)) {
        return ['success' => false, 'message' => 'This teacher already has an exam at that date and period.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE exam_timetable_entries SET exam_date = ?, exam_period_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'sii', $newDate, $newPeriodId, $entryId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to move this entry -- that slot may already be taken.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_ENTRY_MOVE', 'exam_timetable_entries', $entryId, ['exam_date' => $before['exam_date'], 'exam_period_id' => $before['exam_period_id']], ['exam_date' => $newDate, 'exam_period_id' => $newPeriodId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to move this entry.'];
    }

    mysqli_commit($conn);
    notify_schedule_change($conn, $before['exam_id'], $entryId, 'The date/time of one of your exam sittings has changed.');
    return ['success' => true, 'message' => 'Entry moved.'];
}

function swap_exam_entries(mysqli $conn, int $actorUserId, int $entryId1, int $entryId2): array
{
    $entry1 = get_exam_timetable_entry($conn, $entryId1);
    $entry2 = get_exam_timetable_entry($conn, $entryId2);
    if ($entry1 === null || $entry2 === null) {
        return ['success' => false, 'message' => 'One or both entries were not found.'];
    }
    if ($entry1['is_locked'] || $entry2['is_locked']) {
        return ['success' => false, 'message' => 'One or both entries are locked. Unlock them first.'];
    }

    mysqli_begin_transaction($conn);

    // Temporarily park entry1 on a sentinel date so the (class_id, exam_date,
    // exam_period_id) unique key never sees a transient duplicate mid-swap --
    // same trick timetable_service.php's swap_entries() already uses with a
    // sentinel day_of_week.
    $sentinelStmt = mysqli_prepare($conn, "UPDATE exam_timetable_entries SET exam_date = '1970-01-01' WHERE id = ?");
    mysqli_stmt_bind_param($sentinelStmt, 'i', $entryId1);
    $ok1 = mysqli_stmt_execute($sentinelStmt);
    mysqli_stmt_close($sentinelStmt);

    $moveStmt = mysqli_prepare($conn, 'UPDATE exam_timetable_entries SET exam_date = ?, exam_period_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($moveStmt, 'sii', $entry1['exam_date'], $entry1['exam_period_id'], $entryId2);
    $ok2 = mysqli_stmt_execute($moveStmt);
    mysqli_stmt_bind_param($moveStmt, 'sii', $entry2['exam_date'], $entry2['exam_period_id'], $entryId1);
    $ok3 = mysqli_stmt_execute($moveStmt);
    mysqli_stmt_close($moveStmt);

    if (!$ok1 || !$ok2 || !$ok3) {
        mysqli_rollback($conn);
        log_app_error('Swap exam entries failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to swap these entries.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_ENTRY_SWAP', 'exam_timetable_entries', $entryId1, ['paired_with' => $entryId2], null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to swap these entries.'];
    }

    mysqli_commit($conn);
    notify_schedule_change($conn, $entry1['exam_id'], $entryId1, 'The date/time of one of your exam sittings has changed.');
    notify_schedule_change($conn, $entry2['exam_id'], $entryId2, 'The date/time of one of your exam sittings has changed.');
    return ['success' => true, 'message' => 'Entries swapped.'];
}

function replace_exam_entry_teacher(mysqli $conn, int $actorUserId, int $entryId, ?int $newTeacherUserId): array
{
    $before = get_exam_timetable_entry($conn, $entryId);
    if ($before === null) {
        return ['success' => false, 'message' => 'Entry not found.'];
    }
    if ($before['is_locked']) {
        return ['success' => false, 'message' => 'This entry is locked. Unlock it first.'];
    }
    if ($newTeacherUserId !== null && exam_teacher_slot_conflict($conn, $newTeacherUserId, $before['exam_date'], $before['exam_period_id'], $entryId)) {
        return ['success' => false, 'message' => 'That teacher already has an exam at this date and period.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE exam_timetable_entries SET teacher_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'ii', $newTeacherUserId, $entryId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update the supervising teacher.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_ENTRY_TEACHER_REPLACE', 'exam_timetable_entries', $entryId, ['teacher_user_id' => $before['teacher_user_id']], ['teacher_user_id' => $newTeacherUserId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update the supervising teacher.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Supervising teacher updated.'];
}

function lock_exam_entry(mysqli $conn, int $actorUserId, int $entryId): array
{
    return set_exam_entry_lock($conn, $actorUserId, $entryId, true);
}

function unlock_exam_entry(mysqli $conn, int $actorUserId, int $entryId): array
{
    return set_exam_entry_lock($conn, $actorUserId, $entryId, false);
}

function set_exam_entry_lock(mysqli $conn, int $actorUserId, int $entryId, bool $locked): array
{
    $before = get_exam_timetable_entry($conn, $entryId);
    if ($before === null) {
        return ['success' => false, 'message' => 'Entry not found.'];
    }

    $lockedInt = $locked ? 1 : 0;
    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE exam_timetable_entries SET is_locked = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'ii', $lockedInt, $entryId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update lock state.'];
    }

    insert_audit_log($conn, $actorUserId, $locked ? 'EXAM_ENTRY_LOCK' : 'EXAM_ENTRY_UNLOCK', 'exam_timetable_entries', $entryId, ['is_locked' => $before['is_locked']], ['is_locked' => $locked]);
    mysqli_commit($conn);
    return ['success' => true, 'message' => $locked ? 'Entry locked.' : 'Entry unlocked.'];
}

function remove_exam_entry(mysqli $conn, int $actorUserId, int $entryId): array
{
    $before = get_exam_timetable_entry($conn, $entryId);
    if ($before === null) {
        return ['success' => false, 'message' => 'Entry not found.'];
    }
    if ($before['is_locked']) {
        return ['success' => false, 'message' => 'This entry is locked. Unlock it first.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE exam_timetable_entries SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $entryId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to remove this entry.'];
    }

    insert_audit_log($conn, $actorUserId, 'EXAM_ENTRY_REMOVE', 'exam_timetable_entries', $entryId, $before, null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Entry removed.'];
}

// ============================================================
// Exam settings
// ============================================================

function get_exam_settings(mysqli $conn): array
{
    $result = mysqli_query($conn, 'SELECT * FROM exam_settings WHERE id = 1');
    $row = $result ? mysqli_fetch_assoc($result) : null;

    if (!$row) {
        return ['max_exams_per_day_per_class' => 2, 'default_duration_minutes' => 60, 'include_saturdays_default' => false, 'notifications_enabled' => true];
    }

    return [
        'max_exams_per_day_per_class' => (int) $row['max_exams_per_day_per_class'],
        'default_duration_minutes' => (int) $row['default_duration_minutes'],
        'include_saturdays_default' => ((int) $row['include_saturdays_default']) === 1,
        'notifications_enabled' => ((int) $row['notifications_enabled']) === 1,
    ];
}

function update_exam_settings(mysqli $conn, int $actorUserId, array $input): array
{
    $before = get_exam_settings($conn);

    $maxPerDay = (int) ($input['max_exams_per_day_per_class'] ?? 0);
    if ($maxPerDay < 1 || $maxPerDay > 10) {
        return ['success' => false, 'message' => 'Max exams per day must be between 1 and 10.', 'errors' => ['max_exams_per_day_per_class' => 'Out of range.']];
    }
    $defaultDuration = (int) ($input['default_duration_minutes'] ?? 0);
    if ($defaultDuration < 15 || $defaultDuration > 300) {
        return ['success' => false, 'message' => 'Default duration must be between 15 and 300 minutes.', 'errors' => ['default_duration_minutes' => 'Out of range.']];
    }
    $includeSaturdaysDefault = !empty($input['include_saturdays_default']) ? 1 : 0;
    $notificationsEnabled = !empty($input['notifications_enabled']) ? 1 : 0;

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE exam_settings SET max_exams_per_day_per_class = ?, default_duration_minutes = ?, include_saturdays_default = ?, notifications_enabled = ?, updated_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = 1');
    mysqli_stmt_bind_param($stmt, 'iiiii', $maxPerDay, $defaultDuration, $includeSaturdaysDefault, $notificationsEnabled, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update exam settings failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update exam settings.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'EXAM_SETTINGS_UPDATE', 'exam_settings', 1, $before, ['max_exams_per_day_per_class' => $maxPerDay, 'default_duration_minutes' => $defaultDuration]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update exam settings.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Exam settings updated.'];
}

// ============================================================
// Notifications (in-app log only, staff with real accounts only --
// mirrors attendance_notifications' proven shape/reasoning exactly)
// ============================================================

function notify_exam_publish(mysqli $conn, int $examId): void
{
    if (!get_exam_settings($conn)['notifications_enabled']) {
        return;
    }
    $exam = get_exam($conn, $examId);
    if ($exam === null) {
        return;
    }

    $recipients = [];

    $teacherStmt = mysqli_prepare($conn, 'SELECT DISTINCT teacher_user_id FROM exam_timetable_entries WHERE exam_id = ? AND is_deleted = 0 AND teacher_user_id IS NOT NULL');
    mysqli_stmt_bind_param($teacherStmt, 'i', $examId);
    mysqli_stmt_execute($teacherStmt);
    $teacherResult = mysqli_stmt_get_result($teacherStmt);
    while ($row = mysqli_fetch_assoc($teacherResult)) {
        $recipients[(int) $row['teacher_user_id']] = true;
    }
    mysqli_stmt_close($teacherStmt);

    $invigilatorStmt = mysqli_prepare($conn, 'SELECT DISTINCT ei.teacher_user_id
        FROM exam_invigilators ei
        JOIN exam_timetable_entries ete ON ete.id = ei.exam_timetable_entry_id
        WHERE ete.exam_id = ? AND ei.is_deleted = 0 AND ete.is_deleted = 0');
    mysqli_stmt_bind_param($invigilatorStmt, 'i', $examId);
    mysqli_stmt_execute($invigilatorStmt);
    $invigilatorResult = mysqli_stmt_get_result($invigilatorStmt);
    while ($row = mysqli_fetch_assoc($invigilatorResult)) {
        $recipients[(int) $row['teacher_user_id']] = true;
    }
    mysqli_stmt_close($invigilatorStmt);

    $roleResult = mysqli_query($conn, "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code IN ('dos','director') AND u.is_active = 1 AND u.is_deleted = 0");
    if ($roleResult) {
        while ($row = mysqli_fetch_assoc($roleResult)) {
            $recipients[(int) $row['id']] = true;
        }
    }

    if (empty($recipients)) {
        return;
    }

    $message = 'Exam "' . $exam['name'] . '" (' . $exam['exam_code'] . ') timetable has been published.';
    $insertStmt = mysqli_prepare($conn, "INSERT INTO exam_notifications (exam_id, recipient_user_id, event_type, message) VALUES (?, ?, 'exam_published', ?)");
    foreach (array_keys($recipients) as $recipientUserId) {
        mysqli_stmt_bind_param($insertStmt, 'iis', $examId, $recipientUserId, $message);
        mysqli_stmt_execute($insertStmt);
    }
    mysqli_stmt_close($insertStmt);
}

function notify_schedule_change(mysqli $conn, int $examId, int $entryId, string $message): void
{
    if (!get_exam_settings($conn)['notifications_enabled']) {
        return;
    }

    $recipients = [];
    $entry = get_exam_timetable_entry($conn, $entryId);
    if ($entry !== null && $entry['teacher_user_id'] !== null) {
        $recipients[$entry['teacher_user_id']] = true;
    }

    $invigilatorStmt = mysqli_prepare($conn, 'SELECT teacher_user_id FROM exam_invigilators WHERE exam_timetable_entry_id = ? AND is_deleted = 0');
    mysqli_stmt_bind_param($invigilatorStmt, 'i', $entryId);
    mysqli_stmt_execute($invigilatorStmt);
    $result = mysqli_stmt_get_result($invigilatorStmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $recipients[(int) $row['teacher_user_id']] = true;
    }
    mysqli_stmt_close($invigilatorStmt);

    if (empty($recipients)) {
        return;
    }

    $insertStmt = mysqli_prepare($conn, "INSERT INTO exam_notifications (exam_id, exam_timetable_entry_id, recipient_user_id, event_type, message) VALUES (?, ?, ?, 'schedule_changed', ?)");
    foreach (array_keys($recipients) as $recipientUserId) {
        mysqli_stmt_bind_param($insertStmt, 'iiis', $examId, $entryId, $recipientUserId, $message);
        mysqli_stmt_execute($insertStmt);
    }
    mysqli_stmt_close($insertStmt);
}

function get_user_exam_notifications(mysqli $conn, int $userId, int $limit = 20): array
{
    $limit = max(1, min(100, $limit));
    $stmt = mysqli_prepare($conn, "SELECT n.*, e.name AS exam_name FROM exam_notifications n
        JOIN exams e ON e.id = n.exam_id
        WHERE n.recipient_user_id = ? AND n.is_deleted = 0
        ORDER BY n.created_at DESC LIMIT $limit");
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'id' => (int) $row['id'],
                'exam_id' => (int) $row['exam_id'],
                'exam_name' => (string) $row['exam_name'],
                'event_type' => (string) $row['event_type'],
                'message' => (string) $row['message'],
                'is_read' => ((int) $row['is_read']) === 1,
                'created_at' => (string) $row['created_at'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function mark_exam_notification_read(mysqli $conn, int $userId, int $notificationId): bool
{
    $stmt = mysqli_prepare($conn, 'UPDATE exam_notifications SET is_read = 1 WHERE id = ? AND recipient_user_id = ?');
    mysqli_stmt_bind_param($stmt, 'ii', $notificationId, $userId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}
