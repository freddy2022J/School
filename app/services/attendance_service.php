<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/timetable_period_service.php'; // get_timetable_settings() -- reused for working_days
require_once __DIR__ . '/notification_settings_service.php';

const ATTENDANCE_SESSION_TYPES = ['full_day', 'morning', 'afternoon', 'subject'];
const ATTENDANCE_SESSION_STATUSES = ['draft', 'submitted', 'locked'];
// Calendar-context labels, not a per-student choice in take.php -- marking an
// individual student "Weekend" isn't a meaningful action; these describe a
// whole day, surfaced instead in history.php's gap-filling.
const ATTENDANCE_CALENDAR_ONLY_CODES = ['H', 'WE', 'U'];

// ============================================================
// Row normalizers
// ============================================================

function attendance_status_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'short_code' => (string) $row['short_code'],
        'color' => (string) $row['color'],
        'counts_towards_percentage' => isset($row['counts_towards_percentage']) && $row['counts_towards_percentage'] !== null
            ? (float) $row['counts_towards_percentage']
            : null,
        'send_notification' => ((int) $row['send_notification']) === 1,
        'display_order' => (int) $row['display_order'],
        'is_system' => ((int) $row['is_system']) === 1,
    ];
}

function attendance_holiday_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'holiday_date' => (string) $row['holiday_date'],
        'name' => (string) $row['name'],
        'is_recurring' => ((int) $row['is_recurring']) === 1,
    ];
}

function attendance_session_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'academic_year_id' => (int) $row['academic_year_id'],
        'term_id' => (int) $row['term_id'],
        'class_id' => (int) $row['class_id'],
        'class_name' => $row['class_name'] ?? null,
        'stream_id' => isset($row['stream_id']) ? (int) $row['stream_id'] : null,
        'stream_name' => $row['stream_name'] ?? null,
        'session_date' => (string) $row['session_date'],
        'session_type' => (string) $row['session_type'],
        'class_subject_id' => isset($row['class_subject_id']) ? (int) $row['class_subject_id'] : null,
        'subject_name' => $row['subject_name'] ?? null,
        'status' => (string) $row['status'],
        'notes' => $row['notes'] ?? null,
        'submitted_by' => isset($row['submitted_by']) ? (int) $row['submitted_by'] : null,
        'submitted_by_name' => $row['submitted_by_name'] ?? null,
        'submitted_at' => $row['submitted_at'] ?? null,
        'locked_by' => isset($row['locked_by']) ? (int) $row['locked_by'] : null,
        'locked_at' => $row['locked_at'] ?? null,
        'present_count' => isset($row['present_count']) ? (int) $row['present_count'] : null,
        'absent_count' => isset($row['absent_count']) ? (int) $row['absent_count'] : null,
        'late_count' => isset($row['late_count']) ? (int) $row['late_count'] : null,
        'total_marked' => isset($row['total_marked']) ? (int) $row['total_marked'] : null,
        'attendance_percent' => isset($row['attendance_percent']) && $row['attendance_percent'] !== null
            ? (float) $row['attendance_percent']
            : null,
    ];
}

function student_attendance_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'session_id' => (int) $row['session_id'],
        'student_id' => (int) $row['student_id'],
        'enrollment_id' => (int) $row['enrollment_id'],
        'status_id' => (int) $row['status_id'],
        'status_name' => $row['status_name'] ?? null,
        'status_short_code' => $row['status_short_code'] ?? null,
        'status_color' => $row['status_color'] ?? null,
        'full_name' => $row['full_name'] ?? null,
        'admission_number' => $row['admission_number'] ?? null,
        'photo_path' => $row['photo_path'] ?? null,
        'gender' => $row['gender'] ?? null,
        'remarks' => $row['remarks'] ?? null,
        'arrival_time' => $row['arrival_time'] ?? null,
        'departure_time' => $row['departure_time'] ?? null,
        'marked_by' => isset($row['marked_by']) ? (int) $row['marked_by'] : null,
    ];
}

// ============================================================
// Statuses
// ============================================================

function get_attendance_statuses(mysqli $conn, bool $selectableOnly = false): array
{
    $sql = 'SELECT * FROM attendance_statuses WHERE is_deleted = 0';
    if ($selectableOnly) {
        $placeholders = implode(',', array_fill(0, count(ATTENDANCE_CALENDAR_ONLY_CODES), '?'));
        $sql .= " AND short_code NOT IN ($placeholders)";
    }
    $sql .= ' ORDER BY display_order ASC, name ASC';

    $stmt = mysqli_prepare($conn, $sql);
    if ($selectableOnly) {
        $types = str_repeat('s', count(ATTENDANCE_CALENDAR_ONLY_CODES));
        mysqli_stmt_bind_param($stmt, $types, ...ATTENDANCE_CALENDAR_ONLY_CODES);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = attendance_status_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_attendance_status(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM attendance_statuses WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? attendance_status_row_to_array($row) : null;
}

function get_attendance_status_by_short_code(mysqli $conn, string $shortCode): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM attendance_statuses WHERE short_code = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 's', $shortCode);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? attendance_status_row_to_array($row) : null;
}

function create_attendance_status(mysqli $conn, int $actorUserId, array $input): array
{
    $name = normalize_string((string) ($input['name'] ?? ''), 50);
    $shortCode = strtoupper(normalize_string((string) ($input['short_code'] ?? ''), 10));
    $color = normalize_string((string) ($input['color'] ?? 'slate'), 20) ?: 'slate';
    $pctRaw = $input['counts_towards_percentage'] ?? '';
    $pct = ($pctRaw === '' || $pctRaw === null) ? null : (float) $pctRaw;
    $notify = !empty($input['send_notification']) ? 1 : 0;
    $displayOrder = (int) ($input['display_order'] ?? 0);

    if ($name === '') {
        return ['success' => false, 'message' => 'Status name is required.', 'errors' => ['name' => 'Required.']];
    }
    if ($shortCode === '') {
        return ['success' => false, 'message' => 'Short code is required.', 'errors' => ['short_code' => 'Required.']];
    }
    if ($pct !== null && ($pct < 0 || $pct > 100)) {
        return ['success' => false, 'message' => 'Percentage weight must be between 0 and 100.', 'errors' => ['counts_towards_percentage' => 'Out of range.']];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM attendance_statuses WHERE (name = ? OR short_code = ?) AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 'ss', $name, $shortCode);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);
    if ($exists) {
        return ['success' => false, 'message' => 'A status with that name or short code already exists.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO attendance_statuses (name, short_code, color, counts_towards_percentage, send_notification, display_order) VALUES (?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sssdii', $name, $shortCode, $color, $pct, $notify, $displayOrder);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create attendance status failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create status.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ATTENDANCE_STATUS_CREATE', 'attendance_statuses', $newId, null, ['name' => $name, 'short_code' => $shortCode]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status created.', 'data' => ['id' => $newId]];
}

function update_attendance_status(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_attendance_status($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Status not found.'];
    }

    $name = normalize_string((string) ($input['name'] ?? ''), 50);
    $shortCode = strtoupper(normalize_string((string) ($input['short_code'] ?? ''), 10));
    $color = normalize_string((string) ($input['color'] ?? 'slate'), 20) ?: 'slate';
    $pctRaw = $input['counts_towards_percentage'] ?? '';
    $pct = ($pctRaw === '' || $pctRaw === null) ? null : (float) $pctRaw;
    $notify = !empty($input['send_notification']) ? 1 : 0;
    $displayOrder = (int) ($input['display_order'] ?? 0);

    if ($name === '') {
        return ['success' => false, 'message' => 'Status name is required.', 'errors' => ['name' => 'Required.']];
    }
    if ($shortCode === '') {
        return ['success' => false, 'message' => 'Short code is required.', 'errors' => ['short_code' => 'Required.']];
    }
    if ($pct !== null && ($pct < 0 || $pct > 100)) {
        return ['success' => false, 'message' => 'Percentage weight must be between 0 and 100.', 'errors' => ['counts_towards_percentage' => 'Out of range.']];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM attendance_statuses WHERE (name = ? OR short_code = ?) AND id != ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 'ssi', $name, $shortCode, $id);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);
    if ($exists) {
        return ['success' => false, 'message' => 'A status with that name or short code already exists.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE attendance_statuses SET name = ?, short_code = ?, color = ?, counts_towards_percentage = ?, send_notification = ?, display_order = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sssdiii', $name, $shortCode, $color, $pct, $notify, $displayOrder, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ATTENDANCE_STATUS_UPDATE', 'attendance_statuses', $id, $before, ['name' => $name, 'short_code' => $shortCode]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status updated.'];
}

function delete_attendance_status(mysqli $conn, int $actorUserId, int $id): array
{
    $status = get_attendance_status($conn, $id);
    if ($status === null) {
        return ['success' => false, 'message' => 'Status not found.'];
    }
    if ($status['is_system']) {
        return ['success' => false, 'message' => 'This is a built-in status and cannot be deleted.'];
    }

    $useStmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS cnt FROM student_attendance WHERE status_id = ? AND is_deleted = 0');
    mysqli_stmt_bind_param($useStmt, 'i', $id);
    mysqli_stmt_execute($useStmt);
    $inUse = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($useStmt))['cnt'] ?? 0);
    mysqli_stmt_close($useStmt);
    if ($inUse > 0) {
        return ['success' => false, 'message' => 'This status is already used on ' . $inUse . ' attendance record(s) and cannot be deleted.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE attendance_statuses SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete status.'];
    }

    insert_audit_log($conn, $actorUserId, 'ATTENDANCE_STATUS_DELETE', 'attendance_statuses', $id, $status, null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status deleted.'];
}

// ============================================================
// Settings
// ============================================================

function get_attendance_settings(mysqli $conn): array
{
    $result = mysqli_query($conn, 'SELECT * FROM attendance_settings WHERE id = 1');
    $row = $result ? mysqli_fetch_assoc($result) : null;

    if (!$row) {
        // Should never happen (seeded on install), but never let a missing
        // config row take the whole module down.
        return [
            'late_after_time' => '08:00:00',
            'min_attendance_percent_for_exams' => 75.00,
            'warning_absence_threshold' => 3,
            'auto_lock_after_days' => 3,
            'default_session_type' => 'full_day',
        ];
    }

    return [
        'late_after_time' => (string) $row['late_after_time'],
        'min_attendance_percent_for_exams' => (float) $row['min_attendance_percent_for_exams'],
        'warning_absence_threshold' => (int) $row['warning_absence_threshold'],
        'auto_lock_after_days' => (int) $row['auto_lock_after_days'],
        'default_session_type' => (string) $row['default_session_type'],
    ];
}

function update_attendance_settings(mysqli $conn, int $actorUserId, array $input): array
{
    $before = get_attendance_settings($conn);

    $lateAfter = (string) ($input['late_after_time'] ?? '');
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:([0-5]\d))?$/', $lateAfter)) {
        return ['success' => false, 'message' => 'Enter a valid time (HH:MM).', 'errors' => ['late_after_time' => 'Invalid.']];
    }
    $minPercent = (float) ($input['min_attendance_percent_for_exams'] ?? 0);
    if ($minPercent < 0 || $minPercent > 100) {
        return ['success' => false, 'message' => 'Minimum attendance % must be between 0 and 100.', 'errors' => ['min_attendance_percent_for_exams' => 'Out of range.']];
    }
    $warningThreshold = (int) ($input['warning_absence_threshold'] ?? 0);
    if ($warningThreshold < 1) {
        return ['success' => false, 'message' => 'Warning absence threshold must be at least 1.', 'errors' => ['warning_absence_threshold' => 'Must be >= 1.']];
    }
    $autoLockDays = (int) ($input['auto_lock_after_days'] ?? 0);
    if ($autoLockDays < 1) {
        return ['success' => false, 'message' => 'Auto-lock days must be at least 1.', 'errors' => ['auto_lock_after_days' => 'Must be >= 1.']];
    }
    $defaultSessionType = (string) ($input['default_session_type'] ?? '');
    if (!in_array($defaultSessionType, ATTENDANCE_SESSION_TYPES, true)) {
        return ['success' => false, 'message' => 'Select a valid default session type.', 'errors' => ['default_session_type' => 'Invalid.']];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE attendance_settings SET late_after_time = ?, min_attendance_percent_for_exams = ?, warning_absence_threshold = ?, auto_lock_after_days = ?, default_session_type = ?, updated_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sdiisi', $lateAfter, $minPercent, $warningThreshold, $autoLockDays, $defaultSessionType, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update settings.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ATTENDANCE_SETTINGS_UPDATE', 'attendance_settings', 1, $before, [
        'late_after_time' => $lateAfter,
        'min_attendance_percent_for_exams' => $minPercent,
        'warning_absence_threshold' => $warningThreshold,
        'auto_lock_after_days' => $autoLockDays,
        'default_session_type' => $defaultSessionType,
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update settings.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Settings updated.'];
}

// ============================================================
// Holidays / school-day calendar
// ============================================================

function get_attendance_holidays(mysqli $conn, ?int $yearFilter = null): array
{
    $sql = 'SELECT * FROM attendance_holidays WHERE is_deleted = 0';
    $params = [];
    $types = '';
    if ($yearFilter !== null) {
        $sql .= ' AND (YEAR(holiday_date) = ? OR is_recurring = 1)';
        $params[] = $yearFilter;
        $types .= 'i';
    }
    $sql .= ' ORDER BY holiday_date ASC';

    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = attendance_holiday_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function create_attendance_holiday(mysqli $conn, int $actorUserId, array $input): array
{
    $date = (string) ($input['holiday_date'] ?? '');
    $name = normalize_string((string) ($input['name'] ?? ''), 150);
    $recurring = !empty($input['is_recurring']) ? 1 : 0;

    if (!is_valid_date($date)) {
        return ['success' => false, 'message' => 'Enter a valid date.', 'errors' => ['holiday_date' => 'Invalid.']];
    }
    if ($name === '') {
        return ['success' => false, 'message' => 'Holiday name is required.', 'errors' => ['name' => 'Required.']];
    }

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO attendance_holidays (holiday_date, name, is_recurring, created_by) VALUES (?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssii', $date, $name, $recurring, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create attendance holiday failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'That holiday already exists, or could not be created.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ATTENDANCE_HOLIDAY_CREATE', 'attendance_holidays', $newId, null, ['holiday_date' => $date, 'name' => $name]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create holiday.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Holiday added.', 'data' => ['id' => $newId]];
}

function delete_attendance_holiday(mysqli $conn, int $actorUserId, int $id): array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM attendance_holidays WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $holiday = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($holiday === null) {
        return ['success' => false, 'message' => 'Holiday not found.'];
    }

    mysqli_begin_transaction($conn);

    $delStmt = mysqli_prepare($conn, 'UPDATE attendance_holidays SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($delStmt, 'i', $id);
    $ok = mysqli_stmt_execute($delStmt);
    mysqli_stmt_close($delStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete holiday.'];
    }

    insert_audit_log($conn, $actorUserId, 'ATTENDANCE_HOLIDAY_DELETE', 'attendance_holidays', $id, ['name' => $holiday['name']], null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Holiday removed.'];
}

function is_holiday_date(mysqli $conn, string $date): bool
{
    $stmt = mysqli_prepare($conn, 'SELECT id FROM attendance_holidays WHERE is_deleted = 0 AND (holiday_date = ? OR (is_recurring = 1 AND DATE_FORMAT(holiday_date, \'%m-%d\') = DATE_FORMAT(?, \'%m-%d\'))) LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'ss', $date, $date);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row !== null;
}

function is_school_day(mysqli $conn, string $date): bool
{
    if (!is_valid_date($date)) {
        return false;
    }

    $settings = get_timetable_settings($conn);
    $workingDays = $settings['working_days'] ?? [1, 2, 3, 4, 5];
    $dayOfWeek = (int) date('N', strtotime($date)); // 1=Monday .. 7=Sunday

    if (!in_array($dayOfWeek, $workingDays, true)) {
        return false;
    }

    return !is_holiday_date($conn, $date);
}

// ============================================================
// Roster / teacher scoping
// ============================================================

function get_class_roster(mysqli $conn, int $classId, ?int $streamId, int $academicYearId): array
{
    $sql = "SELECT e.id AS enrollment_id, s.id AS student_id, s.admission_number, s.gender, s.photo_path,
                CONCAT_WS(' ', s.first_name, NULLIF(s.middle_name, ''), s.last_name) AS full_name
            FROM student_enrollments e
            JOIN students s ON s.id = e.student_id AND s.is_deleted = 0
            WHERE e.class_id = ? AND (e.stream_id <=> ?) AND e.academic_year_id = ?
              AND e.is_current = 1 AND e.status = 'active' AND e.is_deleted = 0
            ORDER BY s.last_name ASC, s.first_name ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iii', $classId, $streamId, $academicYearId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'enrollment_id' => (int) $row['enrollment_id'],
                'student_id' => (int) $row['student_id'],
                'admission_number' => $row['admission_number'],
                'full_name' => (string) $row['full_name'],
                'gender' => $row['gender'],
                'photo_path' => $row['photo_path'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// Whole-class roster, every stream included. get_class_roster() above
// scopes to ONE specific stream (or "no stream" via a NULL streamId) and
// has no way to express "any stream" -- callers anchored at the CLASS level
// rather than a specific stream (class_subjects still has no stream_id
// column, the same whole-class limitation accepted since the Timetable
// phase) need this instead, e.g. exam_eligibility_service.php's candidate
// roster and exam_timetable_generator_service.php's roster-size priority.
function get_exam_class_roster(mysqli $conn, int $classId, int $academicYearId): array
{
    $sql = "SELECT e.id AS enrollment_id, s.id AS student_id, s.admission_number, s.gender, s.photo_path,
                CONCAT_WS(' ', s.first_name, NULLIF(s.middle_name, ''), s.last_name) AS full_name
            FROM student_enrollments e
            JOIN students s ON s.id = e.student_id AND s.is_deleted = 0
            WHERE e.class_id = ? AND e.academic_year_id = ?
              AND e.is_current = 1 AND e.status = 'active' AND e.is_deleted = 0
            ORDER BY s.last_name ASC, s.first_name ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $classId, $academicYearId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'enrollment_id' => (int) $row['enrollment_id'],
                'student_id' => (int) $row['student_id'],
                'admission_number' => $row['admission_number'],
                'full_name' => (string) $row['full_name'],
                'gender' => $row['gender'],
                'photo_path' => $row['photo_path'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// Returns two lists: classes/streams this teacher takes whole-register
// attendance for (as class teacher), and class+subject combinations they
// take subject-mode attendance for (as the allocated subject teacher). Kept
// separate because the two grant very different scopes -- a subject teacher
// must not be able to take a whole class's daily register just because they
// teach one subject there.
function get_takeable_classes_for_teacher(mysqli $conn, int $teacherUserId): array
{
    $classTeacherSql = "SELECT ct.class_id, c.name AS class_name, ct.stream_id, cs.name AS stream_name
            FROM class_teachers ct
            JOIN classes c ON c.id = ct.class_id AND c.is_deleted = 0
            LEFT JOIN class_streams cs ON cs.id = ct.stream_id AND cs.is_deleted = 0
            WHERE ct.user_id = ? AND ct.is_current = 1 AND ct.is_deleted = 0";
    $stmt = mysqli_prepare($conn, $classTeacherSql);
    mysqli_stmt_bind_param($stmt, 'i', $teacherUserId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $classTeacherRows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $classTeacherRows[] = [
                'class_id' => (int) $row['class_id'],
                'class_name' => (string) $row['class_name'],
                'stream_id' => isset($row['stream_id']) ? (int) $row['stream_id'] : null,
                'stream_name' => $row['stream_name'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    $subjectTeacherSql = "SELECT cs.id AS class_subject_id, cs.class_id, c.name AS class_name, sub.name AS subject_name
            FROM teacher_allocations ta
            JOIN class_subjects cs ON cs.id = ta.class_subject_id AND cs.is_deleted = 0
            JOIN classes c ON c.id = cs.class_id AND c.is_deleted = 0
            JOIN subjects sub ON sub.id = cs.subject_id AND sub.is_deleted = 0
            WHERE ta.teacher_user_id = ? AND ta.is_current = 1 AND ta.is_deleted = 0";
    $stmt = mysqli_prepare($conn, $subjectTeacherSql);
    mysqli_stmt_bind_param($stmt, 'i', $teacherUserId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $subjectTeacherRows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $subjectTeacherRows[] = [
                'class_subject_id' => (int) $row['class_subject_id'],
                'class_id' => (int) $row['class_id'],
                'class_name' => (string) $row['class_name'],
                'subject_name' => (string) $row['subject_name'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return ['class_teacher' => $classTeacherRows, 'subject_teacher' => $subjectTeacherRows];
}

function teacher_can_access_session(mysqli $conn, int $teacherUserId, int $classId, ?int $streamId, string $sessionType, ?int $classSubjectId): bool
{
    $scoped = get_takeable_classes_for_teacher($conn, $teacherUserId);

    if ($sessionType === 'subject') {
        foreach ($scoped['subject_teacher'] as $row) {
            if ($row['class_subject_id'] === $classSubjectId && $row['class_id'] === $classId) {
                return true;
            }
        }
        return false;
    }

    foreach ($scoped['class_teacher'] as $row) {
        if ($row['class_id'] === $classId && $row['stream_id'] === $streamId) {
            return true;
        }
    }
    return false;
}

// The "sees every class, not just their own" signal for take.php/edit.php --
// reuses the existing oversight permission rather than inventing a new code.
function user_sees_all_attendance(mysqli $conn, int $userId): bool
{
    return user_has_permission($conn, $userId, 'attendance.report.view') || user_has_permission($conn, $userId, 'attendance.settings.manage');
}

// The current class_id for a student's active enrollment -- used only to
// check a teacher's ownership in history.php; get_student() exposes the
// class *name*, not its id, which isn't enough to compare against
// get_takeable_classes_for_teacher()'s class_id list.
function get_student_current_class_id(mysqli $conn, int $studentId): ?int
{
    $stmt = mysqli_prepare($conn, 'SELECT class_id FROM student_enrollments WHERE student_id = ? AND is_current = 1 AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $studentId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? (int) $row['class_id'] : null;
}

// ============================================================
// Sessions: lookup
// ============================================================

// $extraColumns, if given, must start with a comma -- it's spliced into the
// SELECT list before FROM, so callers needing computed columns (present/
// absent counts, attendance_percent) get them in the right place. Appending
// them AFTER this whole string (as a previous version of this function did)
// put a comma right after the last JOIN clause instead of in the column
// list -- caught by testing get_daily_register() end-to-end.
function attendance_session_select_sql(string $extraColumns = ''): string
{
    return "SELECT ses.*, c.name AS class_name, cs.name AS stream_name, sub.name AS subject_name,
                u.full_name AS submitted_by_name" . $extraColumns . "
            FROM attendance_sessions ses
            JOIN classes c ON c.id = ses.class_id
            LEFT JOIN class_streams cs ON cs.id = ses.stream_id
            LEFT JOIN class_subjects csub ON csub.id = ses.class_subject_id
            LEFT JOIN subjects sub ON sub.id = csub.subject_id
            LEFT JOIN users u ON u.id = ses.submitted_by";
}

function get_attendance_session_by_id(mysqli $conn, int $id): ?array
{
    $sql = attendance_session_select_sql() . ' WHERE ses.id = ? AND ses.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? attendance_session_row_to_array($row) : null;
}

function get_attendance_session(mysqli $conn, array $sessionKey): ?array
{
    $streamKey = (int) ($sessionKey['stream_id'] ?? 0);
    $classSubjectKey = (int) ($sessionKey['class_subject_id'] ?? 0);

    $sql = attendance_session_select_sql()
        . ' WHERE ses.class_id = ? AND ses.stream_key = ? AND ses.session_date = ? AND ses.session_type = ? AND ses.class_subject_key = ? AND ses.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        'iissi',
        $sessionKey['class_id'],
        $streamKey,
        $sessionKey['session_date'],
        $sessionKey['session_type'],
        $classSubjectKey
    );
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? attendance_session_row_to_array($row) : null;
}

function attendance_session_is_editable(array $session, array $settings): bool
{
    if ($session['status'] === 'locked') {
        return false;
    }
    if ($session['status'] === 'draft') {
        return true;
    }
    if ($session['submitted_at'] === null) {
        return true;
    }

    $daysSinceSubmit = (int) floor((time() - strtotime((string) $session['submitted_at'])) / 86400);
    return $daysSinceSubmit < $settings['auto_lock_after_days'];
}

// ============================================================
// Recording attendance
// ============================================================

function record_attendance(mysqli $conn, int $actorUserId, array $sessionKey, array $rows, bool $finalize): array
{
    if (!in_array($sessionKey['session_type'] ?? '', ATTENDANCE_SESSION_TYPES, true)) {
        return ['success' => false, 'message' => 'Invalid session type.'];
    }
    if (!is_valid_date((string) ($sessionKey['session_date'] ?? ''))) {
        return ['success' => false, 'message' => 'Invalid session date.'];
    }
    if ($sessionKey['session_type'] === 'subject' && empty($sessionKey['class_subject_id'])) {
        return ['success' => false, 'message' => 'Select a subject for subject-mode attendance.'];
    }

    $existing = get_attendance_session($conn, $sessionKey);
    if ($existing !== null && $existing['status'] !== 'draft') {
        return ['success' => false, 'message' => 'This session is already submitted. Use Edit Attendance to change it.'];
    }

    $roster = get_class_roster($conn, (int) $sessionKey['class_id'], isset($sessionKey['stream_id']) ? (int) $sessionKey['stream_id'] : null, (int) $sessionKey['academic_year_id']);
    $rosterByStudent = [];
    foreach ($roster as $r) {
        $rosterByStudent[$r['student_id']] = $r;
    }
    if (empty($rosterByStudent)) {
        return ['success' => false, 'message' => 'No enrolled students found for this class/stream.'];
    }

    mysqli_begin_transaction($conn);

    if ($existing === null) {
        $streamKey = (int) ($sessionKey['stream_id'] ?? 0);
        $classSubjectKey = (int) ($sessionKey['class_subject_id'] ?? 0);
        $streamId = $sessionKey['stream_id'] ?? null;
        $classSubjectId = $sessionKey['class_subject_id'] ?? null;
        $timetableEntryId = $sessionKey['timetable_entry_id'] ?? null;

        $insSql = 'INSERT INTO attendance_sessions
                (academic_year_id, term_id, class_id, stream_id, stream_key, session_date, session_type, class_subject_id, class_subject_key, timetable_entry_id, status, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'draft\', ?)';
        $insStmt = mysqli_prepare($conn, $insSql);
        mysqli_stmt_bind_param(
            $insStmt,
            'iiiiissiiii',
            $sessionKey['academic_year_id'],
            $sessionKey['term_id'],
            $sessionKey['class_id'],
            $streamId,
            $streamKey,
            $sessionKey['session_date'],
            $sessionKey['session_type'],
            $classSubjectId,
            $classSubjectKey,
            $timetableEntryId,
            $actorUserId
        );
        $ok = mysqli_stmt_execute($insStmt);
        $sessionId = (int) mysqli_insert_id($conn);
        mysqli_stmt_close($insStmt);

        if (!$ok) {
            mysqli_rollback($conn);
            log_app_error('Create attendance session failed: ' . mysqli_error($conn));
            return ['success' => false, 'message' => 'Unable to start this attendance session.'];
        }
    } else {
        $sessionId = $existing['id'];
    }

    // Replace this session's rows wholesale -- simpler and safer than a
    // per-student upsert, and the roster is re-validated against tampering
    // on every save (only students that are actually enrolled get written).
    $delStmt = mysqli_prepare($conn, 'DELETE FROM student_attendance WHERE session_id = ?');
    mysqli_stmt_bind_param($delStmt, 'i', $sessionId);
    mysqli_stmt_execute($delStmt);
    mysqli_stmt_close($delStmt);

    $insRowSql = 'INSERT INTO student_attendance (session_id, student_id, enrollment_id, status_id, remarks, arrival_time, departure_time, marked_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    $insRowStmt = mysqli_prepare($conn, $insRowSql);

    $insertedCount = 0;
    foreach ($rows as $row) {
        $studentId = (int) ($row['student_id'] ?? 0);
        if (!isset($rosterByStudent[$studentId])) {
            continue; // not actually enrolled here -- ignore silently, tamper guard
        }
        $enrollmentId = $rosterByStudent[$studentId]['enrollment_id'];
        $statusId = (int) ($row['status_id'] ?? 0);
        $remarks = normalize_string((string) ($row['remarks'] ?? ''), 255) ?: null;
        $arrival = normalize_string((string) ($row['arrival_time'] ?? ''), 8) ?: null;
        $departure = normalize_string((string) ($row['departure_time'] ?? ''), 8) ?: null;

        if ($statusId <= 0) {
            continue;
        }

        mysqli_stmt_bind_param($insRowStmt, 'iiiisssi', $sessionId, $studentId, $enrollmentId, $statusId, $remarks, $arrival, $departure, $actorUserId);
        if (mysqli_stmt_execute($insRowStmt)) {
            $insertedCount++;
        }
    }
    mysqli_stmt_close($insRowStmt);

    if ($finalize) {
        $subStmt = mysqli_prepare($conn, "UPDATE attendance_sessions SET status = 'submitted', submitted_by = ?, submitted_at = NOW() WHERE id = ?");
        mysqli_stmt_bind_param($subStmt, 'ii', $actorUserId, $sessionId);
        $ok = mysqli_stmt_execute($subStmt);
        mysqli_stmt_close($subStmt);

        if (!$ok) {
            mysqli_rollback($conn);
            return ['success' => false, 'message' => 'Unable to submit attendance.'];
        }
    }

    $auditOk = insert_audit_log(
        $conn,
        $actorUserId,
        $finalize ? 'ATTENDANCE_SESSION_SUBMIT' : 'ATTENDANCE_SESSION_SAVE_DRAFT',
        'attendance_sessions',
        $sessionId,
        null,
        ['class_id' => (int) $sessionKey['class_id'], 'session_date' => $sessionKey['session_date'], 'rows_marked' => $insertedCount]
    );
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to save attendance.'];
    }

    mysqli_commit($conn);

    if ($finalize) {
        queue_attendance_notifications_for_session($conn, $sessionId);
    }

    return ['success' => true, 'message' => $finalize ? 'Attendance submitted.' : 'Draft saved.', 'data' => ['session_id' => $sessionId]];
}

function edit_attendance_session(mysqli $conn, int $actorUserId, int $sessionId, array $rows): array
{
    $session = get_attendance_session_by_id($conn, $sessionId);
    if ($session === null) {
        return ['success' => false, 'message' => 'Session not found.'];
    }
    if ($session['status'] === 'draft') {
        return ['success' => false, 'message' => 'This session has not been submitted yet -- use Take Attendance instead.'];
    }

    $settings = get_attendance_settings($conn);
    if (!attendance_session_is_editable($session, $settings)) {
        return ['success' => false, 'message' => 'This session is locked and can no longer be edited.'];
    }

    $roster = get_class_roster($conn, $session['class_id'], $session['stream_id'], $session['academic_year_id']);
    $rosterByStudent = [];
    foreach ($roster as $r) {
        $rosterByStudent[$r['student_id']] = $r;
    }

    $old = get_attendance_session_students($conn, $sessionId);

    mysqli_begin_transaction($conn);

    $delStmt = mysqli_prepare($conn, 'DELETE FROM student_attendance WHERE session_id = ?');
    mysqli_stmt_bind_param($delStmt, 'i', $sessionId);
    mysqli_stmt_execute($delStmt);
    mysqli_stmt_close($delStmt);

    $insStmt = mysqli_prepare($conn, 'INSERT INTO student_attendance (session_id, student_id, enrollment_id, status_id, remarks, arrival_time, departure_time, marked_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($rows as $row) {
        $studentId = (int) ($row['student_id'] ?? 0);
        if (!isset($rosterByStudent[$studentId])) {
            continue;
        }
        $enrollmentId = $rosterByStudent[$studentId]['enrollment_id'];
        $statusId = (int) ($row['status_id'] ?? 0);
        if ($statusId <= 0) {
            continue;
        }
        $remarks = normalize_string((string) ($row['remarks'] ?? ''), 255) ?: null;
        $arrival = normalize_string((string) ($row['arrival_time'] ?? ''), 8) ?: null;
        $departure = normalize_string((string) ($row['departure_time'] ?? ''), 8) ?: null;

        mysqli_stmt_bind_param($insStmt, 'iiiisssi', $sessionId, $studentId, $enrollmentId, $statusId, $remarks, $arrival, $departure, $actorUserId);
        mysqli_stmt_execute($insStmt);
    }
    mysqli_stmt_close($insStmt);

    $new = get_attendance_session_students($conn, $sessionId);

    $auditOk = insert_audit_log($conn, $actorUserId, 'ATTENDANCE_SESSION_EDIT', 'attendance_sessions', $sessionId, ['rows' => $old], ['rows' => $new]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to save changes.'];
    }

    mysqli_commit($conn);
    queue_attendance_notifications_for_session($conn, $sessionId);

    return ['success' => true, 'message' => 'Attendance updated.', 'data' => ['old' => $old, 'new' => $new]];
}

function lock_attendance_session(mysqli $conn, int $actorUserId, int $sessionId): array
{
    $session = get_attendance_session_by_id($conn, $sessionId);
    if ($session === null) {
        return ['success' => false, 'message' => 'Session not found.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, "UPDATE attendance_sessions SET status = 'locked', locked_by = ?, locked_at = NOW() WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $actorUserId, $sessionId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to lock session.'];
    }

    insert_audit_log($conn, $actorUserId, 'ATTENDANCE_SESSION_LOCK', 'attendance_sessions', $sessionId, ['status' => $session['status']], ['status' => 'locked']);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Session locked.'];
}

function unlock_attendance_session(mysqli $conn, int $actorUserId, int $sessionId): array
{
    $session = get_attendance_session_by_id($conn, $sessionId);
    if ($session === null) {
        return ['success' => false, 'message' => 'Session not found.'];
    }
    if ($session['status'] !== 'locked') {
        return ['success' => false, 'message' => 'This session is not locked.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, "UPDATE attendance_sessions SET status = 'submitted', locked_by = NULL, locked_at = NULL WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $sessionId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to unlock session.'];
    }

    insert_audit_log($conn, $actorUserId, 'ATTENDANCE_SESSION_UNLOCK', 'attendance_sessions', $sessionId, ['status' => 'locked'], ['status' => 'submitted']);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Session unlocked.'];
}

function delete_attendance_session(mysqli $conn, int $actorUserId, int $sessionId): array
{
    $session = get_attendance_session_by_id($conn, $sessionId);
    if ($session === null) {
        return ['success' => false, 'message' => 'Session not found.'];
    }

    $rows = get_attendance_session_students($conn, $sessionId);

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE attendance_sessions SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $sessionId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete session.'];
    }

    insert_audit_log($conn, $actorUserId, 'ATTENDANCE_SESSION_DELETE', 'attendance_sessions', $sessionId, ['session' => $session, 'rows' => $rows], null);
    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Attendance session deleted.'];
}

function get_attendance_session_students(mysqli $conn, int $sessionId): array
{
    $sql = "SELECT sa.*, st.name AS status_name, st.short_code AS status_short_code, st.color AS status_color,
                s.admission_number, s.gender, s.photo_path,
                CONCAT_WS(' ', s.first_name, NULLIF(s.middle_name, ''), s.last_name) AS full_name
            FROM student_attendance sa
            JOIN attendance_statuses st ON st.id = sa.status_id
            JOIN students s ON s.id = sa.student_id
            WHERE sa.session_id = ? AND sa.is_deleted = 0
            ORDER BY s.last_name ASC, s.first_name ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $sessionId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = student_attendance_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// ============================================================
// Daily register (listing)
// ============================================================

function get_daily_register(mysqli $conn, array $filters, int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    [$whereSql, $params, $types] = build_daily_register_where($filters);

    $countSql = "SELECT COUNT(*) AS cnt FROM attendance_sessions ses WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $sortColumns = [
        'session_date' => 'ses.session_date',
        'class_name' => 'c.name',
        'status' => 'ses.status',
        'attendance_percent' => 'attendance_percent',
    ];
    $sortKey = (string) ($filters['sort'] ?? 'session_date');
    $sortCol = $sortColumns[$sortKey] ?? $sortColumns['session_date'];
    $dir = (strtoupper((string) ($filters['dir'] ?? 'DESC')) === 'ASC') ? 'ASC' : 'DESC';

    $listSql = attendance_session_select_sql(",
                (SELECT COUNT(*) FROM student_attendance sa JOIN attendance_statuses st ON st.id = sa.status_id WHERE sa.session_id = ses.id AND sa.is_deleted = 0 AND st.short_code = 'P') AS present_count,
                (SELECT COUNT(*) FROM student_attendance sa JOIN attendance_statuses st ON st.id = sa.status_id WHERE sa.session_id = ses.id AND sa.is_deleted = 0 AND st.short_code = 'A') AS absent_count,
                (SELECT COUNT(*) FROM student_attendance sa JOIN attendance_statuses st ON st.id = sa.status_id WHERE sa.session_id = ses.id AND sa.is_deleted = 0 AND st.short_code = 'L') AS late_count,
                (SELECT COUNT(*) FROM student_attendance sa WHERE sa.session_id = ses.id AND sa.is_deleted = 0) AS total_marked,
                (SELECT ROUND(AVG(st.counts_towards_percentage), 2) FROM student_attendance sa JOIN attendance_statuses st ON st.id = sa.status_id WHERE sa.session_id = ses.id AND sa.is_deleted = 0 AND st.counts_towards_percentage IS NOT NULL) AS attendance_percent") . "
            WHERE $whereSql
            ORDER BY $sortCol $dir
            LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = attendance_session_row_to_array($row);
        }
    }
    mysqli_stmt_close($listStmt);

    return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => (int) ceil($total / $perPage),
    ];
}

function build_daily_register_where(array $filters): array
{
    $where = ['ses.is_deleted = 0'];
    $params = [];
    $types = '';

    $dateFrom = (string) ($filters['date_from'] ?? date('Y-m-d'));
    $dateTo = (string) ($filters['date_to'] ?? date('Y-m-d'));
    if (is_valid_date($dateFrom) && is_valid_date($dateTo)) {
        $where[] = 'ses.session_date BETWEEN ? AND ?';
        $params[] = $dateFrom;
        $params[] = $dateTo;
        $types .= 'ss';
    }

    $academicYearId = (int) ($filters['academic_year_id'] ?? 0);
    if ($academicYearId > 0) {
        $where[] = 'ses.academic_year_id = ?';
        $params[] = $academicYearId;
        $types .= 'i';
    }

    $termId = (int) ($filters['term_id'] ?? 0);
    if ($termId > 0) {
        $where[] = 'ses.term_id = ?';
        $params[] = $termId;
        $types .= 'i';
    }

    $classId = (int) ($filters['class_id'] ?? 0);
    if ($classId > 0) {
        $where[] = 'ses.class_id = ?';
        $params[] = $classId;
        $types .= 'i';
    }

    $streamId = (int) ($filters['stream_id'] ?? 0);
    if ($streamId > 0) {
        $where[] = 'ses.stream_id = ?';
        $params[] = $streamId;
        $types .= 'i';
    }

    $sessionType = (string) ($filters['session_type'] ?? '');
    if (in_array($sessionType, ATTENDANCE_SESSION_TYPES, true)) {
        $where[] = 'ses.session_type = ?';
        $params[] = $sessionType;
        $types .= 's';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, ATTENDANCE_SESSION_STATUSES, true)) {
        $where[] = 'ses.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    return [implode(' AND ', $where), $params, $types];
}

function export_attendance_register_rows(mysqli $conn, array $filters): array
{
    [$whereSql, $params, $types] = build_daily_register_where($filters);

    $sql = attendance_session_select_sql(",
                (SELECT COUNT(*) FROM student_attendance sa JOIN attendance_statuses st ON st.id = sa.status_id WHERE sa.session_id = ses.id AND sa.is_deleted = 0 AND st.short_code = 'P') AS present_count,
                (SELECT COUNT(*) FROM student_attendance sa JOIN attendance_statuses st ON st.id = sa.status_id WHERE sa.session_id = ses.id AND sa.is_deleted = 0 AND st.short_code = 'A') AS absent_count,
                (SELECT COUNT(*) FROM student_attendance sa JOIN attendance_statuses st ON st.id = sa.status_id WHERE sa.session_id = ses.id AND sa.is_deleted = 0 AND st.short_code = 'L') AS late_count,
                (SELECT COUNT(*) FROM student_attendance sa WHERE sa.session_id = ses.id AND sa.is_deleted = 0) AS total_marked,
                (SELECT ROUND(AVG(st.counts_towards_percentage), 2) FROM student_attendance sa JOIN attendance_statuses st ON st.id = sa.status_id WHERE sa.session_id = ses.id AND sa.is_deleted = 0 AND st.counts_towards_percentage IS NOT NULL) AS attendance_percent") . "
            WHERE $whereSql
            ORDER BY ses.session_date DESC";
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = attendance_session_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// ============================================================
// Student history / percentages
// ============================================================

function get_student_attendance_history(mysqli $conn, int $studentId, string $dateFrom, string $dateTo): array
{
    $sql = "SELECT sa.*, st.name AS status_name, st.short_code AS status_short_code, st.color AS status_color,
                ses.session_date, ses.session_type, u.full_name AS marked_by_name
            FROM student_attendance sa
            JOIN attendance_sessions ses ON ses.id = sa.session_id AND ses.is_deleted = 0
            JOIN attendance_statuses st ON st.id = sa.status_id
            LEFT JOIN users u ON u.id = sa.marked_by
            WHERE sa.student_id = ? AND sa.is_deleted = 0 AND ses.session_date BETWEEN ? AND ?
            ORDER BY ses.session_date ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iss', $studentId, $dateFrom, $dateTo);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $byDate = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $byDate[$row['session_date']] = [
                'date' => $row['session_date'],
                'status_name' => $row['status_name'],
                'status_short_code' => $row['status_short_code'],
                'status_color' => $row['status_color'],
                'remarks' => $row['remarks'],
                'marked_by_name' => $row['marked_by_name'],
                'has_record' => true,
            ];
        }
    }
    mysqli_stmt_close($stmt);

    // Fill gaps so the timeline reads as a continuous calendar, not just the
    // days someone happened to mark.
    $timeline = [];
    $cursor = strtotime($dateFrom);
    $end = strtotime($dateTo);
    while ($cursor <= $end) {
        $date = date('Y-m-d', $cursor);
        if (isset($byDate[$date])) {
            $timeline[] = $byDate[$date];
        } elseif (is_holiday_date($conn, $date)) {
            $timeline[] = ['date' => $date, 'status_name' => 'Holiday', 'status_short_code' => 'H', 'status_color' => 'slate', 'remarks' => null, 'marked_by_name' => null, 'has_record' => false];
        } elseif (!is_school_day($conn, $date)) {
            $timeline[] = ['date' => $date, 'status_name' => 'Weekend', 'status_short_code' => 'WE', 'status_color' => 'slate', 'remarks' => null, 'marked_by_name' => null, 'has_record' => false];
        } else {
            $timeline[] = ['date' => $date, 'status_name' => 'No record', 'status_short_code' => 'U', 'status_color' => 'slate', 'remarks' => null, 'marked_by_name' => null, 'has_record' => false];
        }
        $cursor = strtotime('+1 day', $cursor);
    }

    return $timeline;
}

function get_student_attendance_summary(mysqli $conn, int $studentId, int $termId): array
{
    $sql = "SELECT
                COUNT(*) AS total_marked,
                SUM(st.short_code = 'P') AS present_days,
                SUM(st.short_code = 'A') AS absent_days,
                SUM(st.short_code = 'L') AS late_days,
                SUM(st.short_code = 'EX') AS excused_days,
                SUM(st.short_code = 'ML') AS medical_leave_days,
                ROUND(AVG(CASE WHEN st.counts_towards_percentage IS NOT NULL THEN st.counts_towards_percentage END), 2) AS attendance_percent
            FROM student_attendance sa
            JOIN attendance_sessions ses ON ses.id = sa.session_id AND ses.is_deleted = 0 AND ses.term_id = ?
            JOIN attendance_statuses st ON st.id = sa.status_id
            WHERE sa.student_id = ? AND sa.is_deleted = 0";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $termId, $studentId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return [
        'total_marked' => (int) ($row['total_marked'] ?? 0),
        'present_days' => (int) ($row['present_days'] ?? 0),
        'absent_days' => (int) ($row['absent_days'] ?? 0),
        'late_days' => (int) ($row['late_days'] ?? 0),
        'excused_days' => (int) ($row['excused_days'] ?? 0),
        'medical_leave_days' => (int) ($row['medical_leave_days'] ?? 0),
        'attendance_percent' => isset($row['attendance_percent']) && $row['attendance_percent'] !== null ? (float) $row['attendance_percent'] : null,
    ];
}

function get_student_attendance_monthly_summary(mysqli $conn, int $studentId, int $year): array
{
    $sql = "SELECT MONTH(ses.session_date) AS m,
                SUM(st.short_code = 'P') AS present_days,
                SUM(st.short_code = 'A') AS absent_days,
                SUM(st.short_code = 'L') AS late_days,
                ROUND(AVG(CASE WHEN st.counts_towards_percentage IS NOT NULL THEN st.counts_towards_percentage END), 2) AS attendance_percent
            FROM student_attendance sa
            JOIN attendance_sessions ses ON ses.id = sa.session_id AND ses.is_deleted = 0
            JOIN attendance_statuses st ON st.id = sa.status_id
            WHERE sa.student_id = ? AND sa.is_deleted = 0 AND YEAR(ses.session_date) = ?
            GROUP BY MONTH(ses.session_date)";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $studentId, $year);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $byMonth = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $byMonth[(int) $row['m']] = $row;
        }
    }
    mysqli_stmt_close($stmt);

    $months = [];
    for ($m = 1; $m <= 12; $m++) {
        $row = $byMonth[$m] ?? null;
        $months[] = [
            'month' => $m,
            'label' => date('M', mktime(0, 0, 0, $m, 1)),
            'present_days' => $row ? (int) $row['present_days'] : 0,
            'absent_days' => $row ? (int) $row['absent_days'] : 0,
            'late_days' => $row ? (int) $row['late_days'] : 0,
            'attendance_percent' => $row && $row['attendance_percent'] !== null ? (float) $row['attendance_percent'] : null,
        ];
    }

    return $months;
}

function get_todays_attendance_percent(mysqli $conn): array
{
    $today = date('Y-m-d');
    $sql = "SELECT
                COUNT(DISTINCT ses.id) AS sessions_marked,
                ROUND(AVG(CASE WHEN st.counts_towards_percentage IS NOT NULL THEN st.counts_towards_percentage END), 2) AS attendance_percent
            FROM attendance_sessions ses
            JOIN student_attendance sa ON sa.session_id = ses.id AND sa.is_deleted = 0
            JOIN attendance_statuses st ON st.id = sa.status_id
            WHERE ses.session_date = ? AND ses.is_deleted = 0 AND ses.status IN ('submitted','locked')";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $today);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return [
        'percent' => isset($row['attendance_percent']) && $row['attendance_percent'] !== null ? (float) $row['attendance_percent'] : null,
        'sessions_marked' => (int) ($row['sessions_marked'] ?? 0),
    ];
}

// ============================================================
// Notifications (in-app log only -- no email/SMS/WhatsApp transport exists
// anywhere in this codebase yet; this is reviewable in-app and ready to wire
// up once one does).
// ============================================================

function queue_attendance_notifications_for_session(mysqli $conn, int $sessionId): void
{
    if (!get_notification_settings($conn)['attendance_notifications_enabled']) {
        return;
    }

    $sql = "SELECT sa.id AS student_attendance_id, sa.student_id, st.short_code, st.name AS status_name, ses.session_date
            FROM student_attendance sa
            JOIN attendance_statuses st ON st.id = sa.status_id AND st.send_notification = 1
            JOIN attendance_sessions ses ON ses.id = sa.session_id
            WHERE sa.session_id = ? AND sa.is_deleted = 0
              AND NOT EXISTS (
                  SELECT 1 FROM attendance_notifications n
                  WHERE n.student_attendance_id = sa.id
              )";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $sessionId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $insSql = 'INSERT INTO attendance_notifications (student_attendance_id, student_id, event_type, message) VALUES (?, ?, ?, ?)';
    $insStmt = mysqli_prepare($conn, $insSql);

    $eventTypeMap = ['A' => 'absent', 'L' => 'late'];

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $eventType = $eventTypeMap[$row['short_code']] ?? 'absent';
            $message = 'Marked ' . $row['status_name'] . ' on ' . $row['session_date'] . '.';
            $studentAttendanceId = (int) $row['student_attendance_id'];
            $studentId = (int) $row['student_id'];
            mysqli_stmt_bind_param($insStmt, 'iiss', $studentAttendanceId, $studentId, $eventType, $message);
            mysqli_stmt_execute($insStmt);

            check_and_queue_absence_warning($conn, $studentId, (string) $row['session_date']);
        }
    }
    mysqli_stmt_close($stmt);
    mysqli_stmt_close($insStmt);
}

function check_and_queue_absence_warning(mysqli $conn, int $studentId, string $asOfDate): void
{
    $settings = get_attendance_settings($conn);
    $threshold = $settings['warning_absence_threshold'];

    $sql = "SELECT st.short_code, ses.session_date
            FROM student_attendance sa
            JOIN attendance_sessions ses ON ses.id = sa.session_id AND ses.is_deleted = 0
            JOIN attendance_statuses st ON st.id = sa.status_id
            WHERE sa.student_id = ? AND sa.is_deleted = 0 AND ses.session_date <= ? AND ses.session_type = 'full_day'
            ORDER BY ses.session_date DESC
            LIMIT ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'isi', $studentId, $asOfDate, $threshold);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $recent = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $recent[] = $row['short_code'];
        }
    }
    mysqli_stmt_close($stmt);

    if (count($recent) < $threshold || count(array_unique($recent)) !== 1 || $recent[0] !== 'A') {
        return; // not a full consecutive-absence streak of the threshold length
    }

    // Avoid re-flagging the same streak on every subsequent absence -- only
    // queue once per calendar day this check runs.
    $dupStmt = mysqli_prepare($conn, "SELECT id FROM attendance_notifications WHERE student_id = ? AND event_type = 'warning_threshold' AND DATE(created_at) = CURDATE() LIMIT 1");
    mysqli_stmt_bind_param($dupStmt, 'i', $studentId);
    mysqli_stmt_execute($dupStmt);
    $dup = mysqli_fetch_assoc(mysqli_stmt_get_result($dupStmt));
    mysqli_stmt_close($dupStmt);
    if ($dup) {
        return;
    }

    $message = $threshold . ' consecutive absences as of ' . $asOfDate . '.';
    $insStmt = mysqli_prepare($conn, "INSERT INTO attendance_notifications (student_attendance_id, student_id, event_type, message) VALUES (NULL, ?, 'warning_threshold', ?)");
    mysqli_stmt_bind_param($insStmt, 'is', $studentId, $message);
    mysqli_stmt_execute($insStmt);
    mysqli_stmt_close($insStmt);
}

function get_attendance_notifications(mysqli $conn, array $filters, int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['n.is_deleted = 0'];
    $params = [];
    $types = '';

    if (!empty($filters['unread_only'])) {
        $where[] = 'n.is_read = 0';
    }

    $whereSql = implode(' AND ', $where);

    $countSql = "SELECT COUNT(*) AS cnt FROM attendance_notifications n WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT n.*, CONCAT_WS(' ', s.first_name, NULLIF(s.middle_name, ''), s.last_name) AS student_name, s.admission_number
                FROM attendance_notifications n
                JOIN students s ON s.id = n.student_id
                WHERE $whereSql
                ORDER BY n.created_at DESC
                LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = [
                'id' => (int) $row['id'],
                'student_id' => (int) $row['student_id'],
                'student_name' => (string) $row['student_name'],
                'admission_number' => $row['admission_number'],
                'event_type' => (string) $row['event_type'],
                'message' => (string) $row['message'],
                'is_read' => ((int) $row['is_read']) === 1,
                'created_at' => (string) $row['created_at'],
            ];
        }
    }
    mysqli_stmt_close($listStmt);

    return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => (int) ceil($total / $perPage),
    ];
}

function mark_attendance_notification_read(mysqli $conn, int $id): bool
{
    $stmt = mysqli_prepare($conn, 'UPDATE attendance_notifications SET is_read = 1 WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}
