<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

const TIMETABLE_DAY_NAMES = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

function period_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'start_time' => (string) $row['start_time'],
        'end_time' => (string) $row['end_time'],
        'period_order' => (int) $row['period_order'],
        'is_teaching_period' => ((int) $row['is_teaching_period']) === 1,
    ];
}

function get_timetable_periods(mysqli $conn): array
{
    $sql = 'SELECT * FROM timetable_periods WHERE is_deleted = 0 ORDER BY period_order ASC';
    $result = mysqli_query($conn, $sql);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = period_row_to_array($row);
        }
    }

    return $rows;
}

function get_teaching_periods(mysqli $conn): array
{
    return array_values(array_filter(get_timetable_periods($conn), fn ($p) => $p['is_teaching_period']));
}

function get_timetable_period(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT * FROM timetable_periods WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? period_row_to_array($row) : null;
}

function create_period(mysqli $conn, int $actorUserId, array $input): array
{
    $name = normalize_string((string) ($input['name'] ?? ''), 50);
    $startTime = normalize_string((string) ($input['start_time'] ?? ''), 10);
    $endTime = normalize_string((string) ($input['end_time'] ?? ''), 10);
    $order = (int) ($input['period_order'] ?? 0);
    $isTeaching = !empty($input['is_teaching_period']) ? 1 : 0;

    if ($name === '' || $startTime === '' || $endTime === '') {
        return ['success' => false, 'message' => 'Name, start time and end time are required.'];
    }
    if ($endTime <= $startTime) {
        return ['success' => false, 'message' => 'End time must be after start time.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO timetable_periods (name, start_time, end_time, period_order, is_teaching_period) VALUES (?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sssii', $name, $startTime, $endTime, $order, $isTeaching);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create period failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create period. The period order may already be in use.'];
    }

    insert_audit_log($conn, $actorUserId, 'TIMETABLE_PERIOD_CREATE', 'timetable_periods', $newId, null, ['name' => $name]);

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Period created.', 'data' => ['id' => $newId]];
}

function update_period(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_timetable_period($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Period not found.'];
    }

    $name = normalize_string((string) ($input['name'] ?? ''), 50);
    $startTime = normalize_string((string) ($input['start_time'] ?? ''), 10);
    $endTime = normalize_string((string) ($input['end_time'] ?? ''), 10);
    $order = (int) ($input['period_order'] ?? 0);
    $isTeaching = !empty($input['is_teaching_period']) ? 1 : 0;

    if ($name === '' || $startTime === '' || $endTime === '') {
        return ['success' => false, 'message' => 'Name, start time and end time are required.'];
    }
    if ($endTime <= $startTime) {
        return ['success' => false, 'message' => 'End time must be after start time.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE timetable_periods SET name = ?, start_time = ?, end_time = ?, period_order = ?, is_teaching_period = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sssiii', $name, $startTime, $endTime, $order, $isTeaching, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update period. The period order may already be in use.'];
    }

    insert_audit_log($conn, $actorUserId, 'TIMETABLE_PERIOD_UPDATE', 'timetable_periods', $id, $before, ['name' => $name]);

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Period updated.'];
}

function delete_period(mysqli $conn, int $actorUserId, int $id): array
{
    $period = get_timetable_period($conn, $id);
    if ($period === null) {
        return ['success' => false, 'message' => 'Period not found.'];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS cnt FROM timetable_entries WHERE period_id = ?');
    mysqli_stmt_bind_param($checkStmt, 'i', $id);
    mysqli_stmt_execute($checkStmt);
    $usage = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt))['cnt'] ?? 0);
    mysqli_stmt_close($checkStmt);

    if ($usage > 0) {
        return ['success' => false, 'message' => 'This period is used by ' . $usage . ' timetable entr' . ($usage === 1 ? 'y' : 'ies') . '; remove those first.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE timetable_periods SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete period.'];
    }

    insert_audit_log($conn, $actorUserId, 'TIMETABLE_PERIOD_DELETE', 'timetable_periods', $id, $period, null);

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Period deleted.'];
}

function get_timetable_settings(mysqli $conn): array
{
    $sql = 'SELECT * FROM timetable_settings WHERE id = 1 LIMIT 1';
    $result = mysqli_query($conn, $sql);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    if ($row === null) {
        return [
            'working_days' => [1, 2, 3, 4, 5],
            'school_open_time' => '07:30:00',
            'school_close_time' => '16:00:00',
            'lesson_duration_minutes' => 40,
            'max_lessons_per_teacher_per_day' => 6,
            'max_lessons_per_teacher_per_week' => 30,
            'max_lessons_per_student_per_day' => 8,
            'max_double_lessons_per_week' => 4,
        ];
    }

    return [
        'working_days' => array_map('intval', array_filter(explode(',', (string) $row['working_days']), fn ($d) => $d !== '')),
        'school_open_time' => (string) $row['school_open_time'],
        'school_close_time' => (string) $row['school_close_time'],
        'lesson_duration_minutes' => (int) $row['lesson_duration_minutes'],
        'max_lessons_per_teacher_per_day' => (int) $row['max_lessons_per_teacher_per_day'],
        'max_lessons_per_teacher_per_week' => (int) $row['max_lessons_per_teacher_per_week'],
        'max_lessons_per_student_per_day' => (int) $row['max_lessons_per_student_per_day'],
        'max_double_lessons_per_week' => (int) $row['max_double_lessons_per_week'],
    ];
}

function update_timetable_settings(mysqli $conn, int $actorUserId, array $input): array
{
    $before = get_timetable_settings($conn);

    $workingDays = array_map('intval', array_filter((array) ($input['working_days'] ?? []), fn ($d) => $d !== ''));
    $workingDays = array_values(array_intersect($workingDays, [1, 2, 3, 4, 5, 6, 7]));
    if (empty($workingDays)) {
        return ['success' => false, 'message' => 'Select at least one working day.'];
    }
    sort($workingDays);
    $workingDaysStr = implode(',', $workingDays);

    $openTime = normalize_string((string) ($input['school_open_time'] ?? ''), 10) ?: '07:30:00';
    $closeTime = normalize_string((string) ($input['school_close_time'] ?? ''), 10) ?: '16:00:00';
    $lessonDuration = (int) ($input['lesson_duration_minutes'] ?? 40);
    $maxTeacherDay = (int) ($input['max_lessons_per_teacher_per_day'] ?? 6);
    $maxTeacherWeek = (int) ($input['max_lessons_per_teacher_per_week'] ?? 30);
    $maxStudentDay = (int) ($input['max_lessons_per_student_per_day'] ?? 8);
    $maxDoubleWeek = (int) ($input['max_double_lessons_per_week'] ?? 4);

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE timetable_settings SET working_days = ?, school_open_time = ?, school_close_time = ?, lesson_duration_minutes = ?,
                max_lessons_per_teacher_per_day = ?, max_lessons_per_teacher_per_week = ?, max_lessons_per_student_per_day = ?,
                max_double_lessons_per_week = ?, updated_by = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        'sssiiiiii',
        $workingDaysStr, $openTime, $closeTime, $lessonDuration,
        $maxTeacherDay, $maxTeacherWeek, $maxStudentDay, $maxDoubleWeek, $actorUserId
    );
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update timetable settings failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update settings.'];
    }

    insert_audit_log($conn, $actorUserId, 'TIMETABLE_SETTINGS_UPDATE', 'timetable_settings', 1, $before, ['working_days' => $workingDaysStr]);

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Settings updated.'];
}
