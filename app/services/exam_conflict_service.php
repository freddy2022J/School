<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/exam_service.php';
require_once __DIR__ . '/exam_timetable_service.php';
require_once __DIR__ . '/attendance_service.php'; // is_holiday_date()

const EXAM_CONFLICT_STATUSES = ['open', 'resolved', 'ignored'];

function exam_conflict_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'exam_id' => (int) $row['exam_id'],
        'conflict_type' => (string) $row['conflict_type'],
        'severity' => (string) $row['severity'],
        'description' => (string) $row['description'],
        'related_entry_id_1' => isset($row['related_entry_id_1']) ? (int) $row['related_entry_id_1'] : null,
        'related_entry_id_2' => isset($row['related_entry_id_2']) ? (int) $row['related_entry_id_2'] : null,
        'related_exam_subject_id' => isset($row['related_exam_subject_id']) ? (int) $row['related_exam_subject_id'] : null,
        'status' => (string) $row['status'],
        'resolution_notes' => $row['resolution_notes'],
        'resolved_by' => isset($row['resolved_by']) ? (int) $row['resolved_by'] : null,
        'resolved_by_name' => $row['resolved_by_name'] ?? null,
        'resolved_at' => $row['resolved_at'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_exam_conflicts(mysqli $conn, int $examId, array $filters = []): array
{
    $where = ['ec.exam_id = ?'];
    $params = [$examId];
    $types = 'i';

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, EXAM_CONFLICT_STATUSES, true)) {
        $where[] = 'ec.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $severity = (string) ($filters['severity'] ?? '');
    if (in_array($severity, ['critical', 'warning'], true)) {
        $where[] = 'ec.severity = ?';
        $params[] = $severity;
        $types .= 's';
    }

    $whereSql = implode(' AND ', $where);
    $sql = "SELECT ec.*, u.full_name AS resolved_by_name
            FROM exam_conflicts ec
            LEFT JOIN users u ON u.id = ec.resolved_by
            WHERE $whereSql
            ORDER BY FIELD(ec.status, 'open', 'resolved', 'ignored'), FIELD(ec.severity, 'critical', 'warning'), ec.created_at DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = exam_conflict_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_exam_conflict(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT ec.*, u.full_name AS resolved_by_name FROM exam_conflicts ec LEFT JOIN users u ON u.id = ec.resolved_by WHERE ec.id = ? LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? exam_conflict_row_to_array($row) : null;
}

// Finds an existing row (any status) with the same identity so a rescan
// never inserts a duplicate. Uses NULL-safe equality (<=>) since the
// entry/subject columns are nullable and differ by conflict_type.
function find_existing_exam_conflict(mysqli $conn, int $examId, string $type, ?int $entry1, ?int $entry2, ?int $examSubjectId): ?array
{
    $sql = 'SELECT id, status FROM exam_conflicts
            WHERE exam_id = ? AND conflict_type = ?
              AND related_entry_id_1 <=> ? AND related_entry_id_2 <=> ? AND related_exam_subject_id <=> ?
            LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'isiii', $examId, $type, $entry1, $entry2, $examSubjectId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row;
}

function insert_exam_conflict(mysqli $conn, int $examId, string $type, string $severity, string $description, ?int $entry1, ?int $entry2, ?int $examSubjectId): void
{
    $stmt = mysqli_prepare($conn, 'INSERT INTO exam_conflicts (exam_id, conflict_type, severity, description, related_entry_id_1, related_entry_id_2, related_exam_subject_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'isssiii', $examId, $type, $severity, $description, $entry1, $entry2, $examSubjectId);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function auto_resolve_stale_open_conflicts(mysqli $conn, int $examId, array $currentSignatures): void
{
    $openStmt = mysqli_prepare($conn, "SELECT id, conflict_type, related_entry_id_1, related_entry_id_2, related_exam_subject_id FROM exam_conflicts WHERE exam_id = ? AND status = 'open'");
    mysqli_stmt_bind_param($openStmt, 'i', $examId);
    mysqli_stmt_execute($openStmt);
    $result = mysqli_stmt_get_result($openStmt);
    $openRows = $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
    mysqli_stmt_close($openStmt);

    foreach ($openRows as $row) {
        $signature = $row['conflict_type'] . '|' . ($row['related_entry_id_1'] ?? '') . '|' . ($row['related_entry_id_2'] ?? '') . '|' . ($row['related_exam_subject_id'] ?? '');
        if (!isset($currentSignatures[$signature])) {
            $updateStmt = mysqli_prepare($conn, "UPDATE exam_conflicts SET status = 'resolved', resolution_notes = 'Auto-resolved: condition no longer present.', updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            mysqli_stmt_bind_param($updateStmt, 'i', $row['id']);
            mysqli_stmt_execute($updateStmt);
            mysqli_stmt_close($updateStmt);
        }
    }
}

// Recomputes the true current conflict set for this exam and reconciles it
// against persisted rows: inserts genuinely new conflicts, auto-resolves
// any OPEN row whose condition has disappeared, and leaves manually
// resolved/ignored rows untouched (a recurrence of an already-handled
// signature is not re-flagged -- a deliberate simplification to avoid
// conflict-log oscillation for identical repeat occurrences).
function sync_exam_conflicts(mysqli $conn, int $examId): array
{
    $exam = get_exam($conn, $examId);
    if ($exam === null) {
        return ['success' => false, 'message' => 'Exam not found.'];
    }

    $currentSignatures = [];
    $newCount = 0;

    $record = function (string $type, string $severity, string $description, ?int $entry1 = null, ?int $entry2 = null, ?int $examSubjectId = null) use ($conn, $examId, &$currentSignatures, &$newCount): void {
        $signature = $type . '|' . ($entry1 ?? '') . '|' . ($entry2 ?? '') . '|' . ($examSubjectId ?? '');
        $currentSignatures[$signature] = true;
        if (find_existing_exam_conflict($conn, $examId, $type, $entry1, $entry2, $examSubjectId) === null) {
            insert_exam_conflict($conn, $examId, $type, $severity, $description, $entry1, $entry2, $examSubjectId);
            $newCount++;
        }
    };

    $entries = get_exam_timetable_entries($conn, $examId);

    // 1. duplicate_class_session -- defensive; UNIQUE(class_id, exam_date,
    // exam_period_id) already prevents this at insert time.
    $byClassSlot = [];
    foreach ($entries as $e) {
        $key = $e['class_id'] . '|' . $e['exam_date'] . '|' . $e['exam_period_id'];
        $byClassSlot[$key][] = $e;
    }
    foreach ($byClassSlot as $group) {
        if (count($group) > 1) {
            $record(
                'duplicate_class_session', 'critical',
                'Class "' . $group[0]['class_name'] . '" has more than one exam scheduled on ' . $group[0]['exam_date'] . ' during ' . $group[0]['period_name'] . '.',
                $group[0]['id'], $group[1]['id']
            );
        }
    }

    // 2. teacher_double_booked -- across ANY exam, the cross-exam check
    // generation itself does not perform.
    $teacherSql = 'SELECT e1.id AS entry1, e2.id AS entry2, u.full_name AS teacher_name, e1.exam_date, ep.name AS period_name
        FROM exam_timetable_entries e1
        JOIN exam_timetable_entries e2 ON e1.teacher_user_id = e2.teacher_user_id
            AND e1.exam_date = e2.exam_date AND e1.exam_period_id = e2.exam_period_id AND e1.id < e2.id
        JOIN users u ON u.id = e1.teacher_user_id
        JOIN exam_periods ep ON ep.id = e1.exam_period_id
        WHERE e1.is_deleted = 0 AND e2.is_deleted = 0 AND e1.teacher_user_id IS NOT NULL
          AND (e1.exam_id = ? OR e2.exam_id = ?)';
    $stmt = mysqli_prepare($conn, $teacherSql);
    mysqli_stmt_bind_param($stmt, 'ii', $examId, $examId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $record(
            'teacher_double_booked', 'critical',
            $row['teacher_name'] . ' is scheduled for two exams on ' . $row['exam_date'] . ' during ' . $row['period_name'] . '.',
            (int) $row['entry1'], (int) $row['entry2']
        );
    }
    mysqli_stmt_close($stmt);

    // 3. invigilator_double_booked -- same logic against exam_invigilators.
    $invigilatorSql = "SELECT ei1.exam_timetable_entry_id AS entry1, ei2.exam_timetable_entry_id AS entry2, u.full_name AS teacher_name, e1.exam_date, ep.name AS period_name
        FROM exam_invigilators ei1
        JOIN exam_invigilators ei2 ON ei1.teacher_user_id = ei2.teacher_user_id AND ei1.exam_timetable_entry_id < ei2.exam_timetable_entry_id
        JOIN exam_timetable_entries e1 ON e1.id = ei1.exam_timetable_entry_id
        JOIN exam_timetable_entries e2 ON e2.id = ei2.exam_timetable_entry_id AND e1.exam_date = e2.exam_date AND e1.exam_period_id = e2.exam_period_id
        JOIN users u ON u.id = ei1.teacher_user_id
        JOIN exam_periods ep ON ep.id = e1.exam_period_id
        WHERE ei1.is_deleted = 0 AND ei2.is_deleted = 0 AND e1.is_deleted = 0 AND e2.is_deleted = 0
          AND (e1.exam_id = ? OR e2.exam_id = ?)";
    $stmt = mysqli_prepare($conn, $invigilatorSql);
    mysqli_stmt_bind_param($stmt, 'ii', $examId, $examId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $record(
            'invigilator_double_booked', 'critical',
            $row['teacher_name'] . ' is assigned to invigilate two exams on ' . $row['exam_date'] . ' during ' . $row['period_name'] . '.',
            (int) $row['entry1'], (int) $row['entry2']
        );
    }
    mysqli_stmt_close($stmt);

    // 4. exceeded_daily_limit
    $settings = get_exam_settings($conn);
    $byClassDate = [];
    foreach ($entries as $e) {
        $key = $e['class_id'] . '|' . $e['exam_date'];
        $byClassDate[$key][] = $e;
    }
    foreach ($byClassDate as $group) {
        if (count($group) > $settings['max_exams_per_day_per_class']) {
            $record(
                'exceeded_daily_limit', 'warning',
                'Class "' . $group[0]['class_name'] . '" has ' . count($group) . ' exams on ' . $group[0]['exam_date'] . ', exceeding the limit of ' . $settings['max_exams_per_day_per_class'] . ' per day.',
                $group[0]['id']
            );
        }
    }

    // 5. invalid_date -- outside the exam range, a non-working day, or a holiday.
    foreach ($entries as $e) {
        $isOutsideRange = $e['exam_date'] < $exam['start_date'] || $e['exam_date'] > $exam['end_date'];
        $dow = (int) date('N', strtotime($e['exam_date']));
        $isSunday = $dow === 7;
        $isSaturday = $dow === 6;
        $isDisallowedSaturday = $isSaturday && !$exam['include_saturdays'];
        $isHoliday = is_holiday_date($conn, $e['exam_date']);

        if ($isOutsideRange || $isSunday || $isDisallowedSaturday || $isHoliday) {
            $reason = $isOutsideRange ? 'falls outside the exam date range' : ($isSunday ? 'falls on a Sunday' : ($isDisallowedSaturday ? 'falls on a Saturday (not enabled for this exam)' : 'falls on a holiday'));
            $record(
                'invalid_date', 'critical',
                'The sitting for "' . $e['subject_name'] . '" (' . $e['class_name'] . ') on ' . $e['exam_date'] . ' ' . $reason . '.',
                $e['id']
            );
        }
    }

    // 6. missing_teacher
    $missingTeacherSql = 'SELECT es.id FROM exam_subjects es
        JOIN class_subjects cs ON cs.id = es.class_subject_id
        WHERE es.exam_id = ? AND es.is_deleted = 0 AND cs.teacher_user_id IS NULL';
    $stmt = mysqli_prepare($conn, $missingTeacherSql);
    mysqli_stmt_bind_param($stmt, 'i', $examId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $record('missing_teacher', 'critical', 'No teacher is assigned for one of this exam\'s subjects.', null, null, (int) $row['id']);
    }
    mysqli_stmt_close($stmt);

    // 7. unscheduled_subject
    $unscheduledSql = 'SELECT es.id, sub.name AS subject_name, c.name AS class_name
        FROM exam_subjects es
        JOIN class_subjects cs ON cs.id = es.class_subject_id
        JOIN classes c ON c.id = cs.class_id
        JOIN subjects sub ON sub.id = cs.subject_id
        LEFT JOIN exam_timetable_entries ete ON ete.exam_subject_id = es.id AND ete.is_deleted = 0
        WHERE es.exam_id = ? AND es.is_deleted = 0 AND ete.id IS NULL';
    $stmt = mysqli_prepare($conn, $unscheduledSql);
    mysqli_stmt_bind_param($stmt, 'i', $examId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $record(
            'unscheduled_subject', 'warning',
            '"' . $row['subject_name'] . '" (' . $row['class_name'] . ') has not been scheduled yet.',
            null, null, (int) $row['id']
        );
    }
    mysqli_stmt_close($stmt);

    auto_resolve_stale_open_conflicts($conn, $examId, $currentSignatures);

    return ['success' => true, 'message' => 'Conflict scan complete.', 'data' => ['new_conflicts' => $newCount, 'total_current' => count($currentSignatures)]];
}

function set_exam_conflict_status(mysqli $conn, int $actorUserId, int $conflictId, string $newStatus, string $notes): array
{
    if (!in_array($newStatus, ['resolved', 'ignored'], true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_exam_conflict($conn, $conflictId);
    if ($before === null) {
        return ['success' => false, 'message' => 'Conflict not found.'];
    }

    $cleanNotes = normalize_string($notes, 500) ?: null;

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE exam_conflicts SET status = ?, resolution_notes = ?, resolved_by = ?, resolved_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'ssii', $newStatus, $cleanNotes, $actorUserId, $conflictId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update conflict.'];
    }

    $auditOk = insert_audit_log(
        $conn, $actorUserId,
        $newStatus === 'resolved' ? 'EXAM_CONFLICT_RESOLVE' : 'EXAM_CONFLICT_IGNORE',
        'exam_conflicts', $conflictId,
        ['status' => $before['status']], ['status' => $newStatus, 'notes' => $cleanNotes]
    );
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update conflict.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => $newStatus === 'resolved' ? 'Conflict marked resolved.' : 'Conflict ignored.'];
}

function resolve_exam_conflict(mysqli $conn, int $actorUserId, int $conflictId, string $notes): array
{
    return set_exam_conflict_status($conn, $actorUserId, $conflictId, 'resolved', $notes);
}

function ignore_exam_conflict(mysqli $conn, int $actorUserId, int $conflictId, string $notes): array
{
    return set_exam_conflict_status($conn, $actorUserId, $conflictId, 'ignored', $notes);
}
