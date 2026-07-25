<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/timetable_period_service.php';
require_once __DIR__ . '/subject_service.php';

const TIMETABLE_STATUSES = ['draft', 'published', 'archived'];

function timetable_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'academic_year_id' => (int) $row['academic_year_id'],
        'academic_year_name' => $row['academic_year_name'] ?? null,
        'term_id' => (int) $row['term_id'],
        'term_name' => $row['term_name'] ?? null,
        'class_id' => (int) $row['class_id'],
        'class_name' => $row['class_name'] ?? null,
        'stream_id' => isset($row['stream_id']) ? (int) $row['stream_id'] : null,
        'stream_name' => $row['stream_name'] ?? null,
        'status' => (string) $row['status'],
        'version' => (int) $row['version'],
        'is_current' => ((int) $row['is_current']) === 1,
        'entry_count' => isset($row['entry_count']) ? (int) $row['entry_count'] : null,
        'created_by_name' => $row['created_by_name'] ?? null,
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}

function get_timetables(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['t.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = 't.name LIKE ?';
        $params[] = '%' . $search . '%';
        $types .= 's';
    }
    $academicYearId = (int) ($filters['academic_year_id'] ?? 0);
    if ($academicYearId > 0) {
        $where[] = 't.academic_year_id = ?';
        $params[] = $academicYearId;
        $types .= 'i';
    }
    $termId = (int) ($filters['term_id'] ?? 0);
    if ($termId > 0) {
        $where[] = 't.term_id = ?';
        $params[] = $termId;
        $types .= 'i';
    }
    $classId = (int) ($filters['class_id'] ?? 0);
    if ($classId > 0) {
        $where[] = 't.class_id = ?';
        $params[] = $classId;
        $types .= 'i';
    }
    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, TIMETABLE_STATUSES, true)) {
        $where[] = 't.status = ?';
        $params[] = $status;
        $types .= 's';
    }
    if (!empty($filters['current_only'])) {
        $where[] = 't.is_current = 1';
    }

    $whereSql = implode(' AND ', $where);

    $countSql = "SELECT COUNT(*) AS cnt FROM timetables t WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT t.*, y.name AS academic_year_name, tm.name AS term_name, c.name AS class_name, s.name AS stream_name, u.full_name AS created_by_name,
                    (SELECT COUNT(*) FROM timetable_entries e WHERE e.timetable_id = t.id) AS entry_count
                FROM timetables t
                JOIN academic_years y ON y.id = t.academic_year_id
                JOIN terms tm ON tm.id = t.term_id
                JOIN classes c ON c.id = t.class_id
                LEFT JOIN class_streams s ON s.id = t.stream_id
                LEFT JOIN users u ON u.id = t.created_by
                WHERE $whereSql
                ORDER BY t.created_at DESC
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
            $items[] = timetable_row_to_array($row);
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

function get_timetable(mysqli $conn, int $id): ?array
{
    $sql = "SELECT t.*, y.name AS academic_year_name, tm.name AS term_name, c.name AS class_name, s.name AS stream_name, u.full_name AS created_by_name
            FROM timetables t
            JOIN academic_years y ON y.id = t.academic_year_id
            JOIN terms tm ON tm.id = t.term_id
            JOIN classes c ON c.id = t.class_id
            LEFT JOIN class_streams s ON s.id = t.stream_id
            LEFT JOIN users u ON u.id = t.created_by
            WHERE t.id = ? AND t.is_deleted = 0 LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? timetable_row_to_array($row) : null;
}

function get_current_timetable_for_class(mysqli $conn, int $classId, int $termId): ?array
{
    $sql = 'SELECT id FROM timetables WHERE class_id = ? AND term_id = ? AND is_current = 1 AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $classId, $termId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? get_timetable($conn, (int) $row['id']) : null;
}

function create_timetable(mysqli $conn, int $actorUserId, array $input): array
{
    $name = normalize_string((string) ($input['name'] ?? ''), 150);
    $academicYearId = (int) ($input['academic_year_id'] ?? 0);
    $termId = (int) ($input['term_id'] ?? 0);
    $classId = (int) ($input['class_id'] ?? 0);
    $streamId = (int) ($input['stream_id'] ?? 0) ?: null;

    if ($academicYearId <= 0 || $termId <= 0 || $classId <= 0) {
        return ['success' => false, 'message' => 'Academic year, term and class are required.'];
    }
    if ($name === '') {
        $name = 'Timetable';
    }

    $versionStmt = mysqli_prepare($conn, 'SELECT COALESCE(MAX(version), 0) AS max_version FROM timetables WHERE class_id = ? AND term_id = ? AND (stream_id <=> ?)');
    mysqli_stmt_bind_param($versionStmt, 'iii', $classId, $termId, $streamId);
    mysqli_stmt_execute($versionStmt);
    $maxVersion = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($versionStmt))['max_version'] ?? 0);
    mysqli_stmt_close($versionStmt);
    $newVersion = $maxVersion + 1;

    mysqli_begin_transaction($conn);

    if ($maxVersion > 0) {
        $clearStmt = mysqli_prepare($conn, 'UPDATE timetables SET is_current = 0 WHERE class_id = ? AND term_id = ? AND (stream_id <=> ?) AND is_current = 1');
        mysqli_stmt_bind_param($clearStmt, 'iii', $classId, $termId, $streamId);
        mysqli_stmt_execute($clearStmt);
        mysqli_stmt_close($clearStmt);
    }

    $sql = 'INSERT INTO timetables (name, academic_year_id, term_id, class_id, stream_id, version, is_current, created_by) VALUES (?, ?, ?, ?, ?, ?, 1, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'siiiiii', $name, $academicYearId, $termId, $classId, $streamId, $newVersion, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create timetable failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create timetable.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'TIMETABLE_CREATE', 'timetables', $newId, null, ['class_id' => $classId, 'term_id' => $termId, 'version' => $newVersion]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create timetable.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Timetable created.', 'data' => ['id' => $newId, 'version' => $newVersion]];
}

function duplicate_timetable(mysqli $conn, int $actorUserId, int $sourceId): array
{
    $source = get_timetable($conn, $sourceId);
    if ($source === null) {
        return ['success' => false, 'message' => 'Source timetable not found.'];
    }

    $result = create_timetable($conn, $actorUserId, [
        'name' => $source['name'] . ' (copy)',
        'academic_year_id' => $source['academic_year_id'],
        'term_id' => $source['term_id'],
        'class_id' => $source['class_id'],
        'stream_id' => $source['stream_id'],
    ]);
    if (empty($result['success'])) {
        return $result;
    }
    $newId = (int) $result['data']['id'];

    $entries = get_timetable_entries($conn, $sourceId);
    foreach ($entries as $entry) {
        $addResult = add_entry($conn, $actorUserId, $newId, $entry['day_of_week'], $entry['period_id'], $entry['class_subject_id'], $entry['notes'], true);
        if (empty($addResult['success'])) {
            log_app_error('Duplicate timetable: failed to copy entry - ' . $addResult['message']);
        } elseif ($entry['is_locked']) {
            lock_entry($conn, $actorUserId, (int) $addResult['data']['id']);
        }
    }

    insert_audit_log($conn, $actorUserId, 'TIMETABLE_DUPLICATE', 'timetables', $newId, ['source_id' => $sourceId], null);

    return ['success' => true, 'message' => 'Timetable duplicated.', 'data' => ['id' => $newId]];
}

function set_timetable_status(mysqli $conn, int $actorUserId, int $id, string $newStatus): array
{
    if (!in_array($newStatus, TIMETABLE_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_timetable($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Timetable not found.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE timetables SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'si', $newStatus, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update timetable status.'];
    }

    insert_audit_log($conn, $actorUserId, 'TIMETABLE_STATUS_CHANGE', 'timetables', $id, ['status' => $before['status']], ['status' => $newStatus]);

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Timetable ' . $newStatus . '.'];
}

function delete_timetable(mysqli $conn, int $actorUserId, int $id): array
{
    $timetable = get_timetable($conn, $id);
    if ($timetable === null) {
        return ['success' => false, 'message' => 'Timetable not found.'];
    }

    $sql = 'UPDATE timetables SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to delete timetable.'];
    }

    insert_audit_log($conn, $actorUserId, 'TIMETABLE_DELETE', 'timetables', $id, $timetable, null);

    return ['success' => true, 'message' => 'Timetable deleted.'];
}

function entry_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'timetable_id' => (int) $row['timetable_id'],
        'day_of_week' => (int) $row['day_of_week'],
        'day_name' => TIMETABLE_DAY_NAMES[(int) $row['day_of_week']] ?? '?',
        'period_id' => (int) $row['period_id'],
        'period_name' => $row['period_name'] ?? null,
        'period_order' => isset($row['period_order']) ? (int) $row['period_order'] : null,
        'class_subject_id' => (int) $row['class_subject_id'],
        'subject_name' => $row['subject_name'] ?? null,
        'subject_code' => $row['subject_code'] ?? null,
        'is_double_lesson' => isset($row['is_double_lesson']) ? ((int) $row['is_double_lesson']) === 1 : false,
        'has_practical' => isset($row['has_practical']) ? ((int) $row['has_practical']) === 1 : false,
        'has_lab' => isset($row['has_lab']) ? ((int) $row['has_lab']) === 1 : false,
        'teacher_user_id' => isset($row['teacher_user_id']) ? (int) $row['teacher_user_id'] : null,
        'teacher_name' => $row['teacher_name'] ?? null,
        'is_locked' => ((int) $row['is_locked']) === 1,
        'notes' => $row['notes'],
    ];
}

function get_timetable_entries(mysqli $conn, int $timetableId): array
{
    $sql = "SELECT en.*, p.name AS period_name, p.period_order,
                s.name AS subject_name, s.code AS subject_code,
                cs.is_double_lesson, cs.has_practical, cs.has_lab,
                u.full_name AS teacher_name
            FROM timetable_entries en
            JOIN timetable_periods p ON p.id = en.period_id
            JOIN class_subjects cs ON cs.id = en.class_subject_id
            JOIN subjects s ON s.id = cs.subject_id
            LEFT JOIN users u ON u.id = en.teacher_user_id
            WHERE en.timetable_id = ?
            ORDER BY p.period_order ASC, en.day_of_week ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $timetableId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = entry_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_entry(mysqli $conn, int $id): ?array
{
    $sql = "SELECT en.*, p.name AS period_name, p.period_order,
                s.name AS subject_name, s.code AS subject_code,
                cs.is_double_lesson, cs.has_practical, cs.has_lab,
                u.full_name AS teacher_name
            FROM timetable_entries en
            JOIN timetable_periods p ON p.id = en.period_id
            JOIN class_subjects cs ON cs.id = en.class_subject_id
            JOIN subjects s ON s.id = cs.subject_id
            LEFT JOIN users u ON u.id = en.teacher_user_id
            WHERE en.id = ? LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? entry_row_to_array($row) : null;
}

function teacher_slot_conflict(mysqli $conn, int $teacherUserId, int $dayOfWeek, int $periodId, int $termId, array $excludeEntryIds = []): bool
{
    $sql = 'SELECT en.id FROM timetable_entries en
            JOIN timetables t ON t.id = en.timetable_id
            WHERE en.teacher_user_id = ? AND en.day_of_week = ? AND en.period_id = ?
              AND t.term_id = ? AND t.is_current = 1 AND t.is_deleted = 0';
    $types = 'iiii';
    $params = [$teacherUserId, $dayOfWeek, $periodId, $termId];
    $excludeEntryIds = array_filter($excludeEntryIds, fn ($id) => $id !== null);
    if (!empty($excludeEntryIds)) {
        $placeholders = implode(', ', array_fill(0, count($excludeEntryIds), '?'));
        $sql .= " AND en.id NOT IN ($placeholders)";
        $types .= str_repeat('i', count($excludeEntryIds));
        $params = array_merge($params, array_values($excludeEntryIds));
    }
    $sql .= ' LIMIT 1';

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row !== null;
}

function add_entry(mysqli $conn, int $actorUserId, int $timetableId, int $dayOfWeek, int $periodId, int $classSubjectId, ?string $notes = null, bool $skipTeacherConflictCheck = false): array
{
    $timetable = get_timetable($conn, $timetableId);
    if ($timetable === null) {
        return ['success' => false, 'message' => 'Timetable not found.'];
    }

    $period = get_timetable_period($conn, $periodId);
    if ($period === null) {
        return ['success' => false, 'message' => 'Period not found.'];
    }
    if (!$period['is_teaching_period']) {
        return ['success' => false, 'message' => 'Cannot schedule a lesson during a break/lunch period.'];
    }

    $classSubject = get_class_subject($conn, $classSubjectId);
    if ($classSubject === null) {
        return ['success' => false, 'message' => 'Subject assignment not found.'];
    }
    if ($classSubject['class_id'] !== $timetable['class_id']) {
        return ['success' => false, 'message' => 'This subject is not assigned to this timetable\'s class.'];
    }

    $slotStmt = mysqli_prepare($conn, 'SELECT id FROM timetable_entries WHERE timetable_id = ? AND day_of_week = ? AND period_id = ? LIMIT 1');
    mysqli_stmt_bind_param($slotStmt, 'iii', $timetableId, $dayOfWeek, $periodId);
    mysqli_stmt_execute($slotStmt);
    if (mysqli_fetch_assoc(mysqli_stmt_get_result($slotStmt))) {
        mysqli_stmt_close($slotStmt);
        return ['success' => false, 'message' => 'That day/period is already occupied on this timetable.'];
    }
    mysqli_stmt_close($slotStmt);

    $teacherUserId = $classSubject['teacher_user_id'];
    if ($teacherUserId !== null && !$skipTeacherConflictCheck && teacher_slot_conflict($conn, $teacherUserId, $dayOfWeek, $periodId, $timetable['term_id'])) {
        return ['success' => false, 'message' => 'The teacher for this subject is already teaching another class at that day/period.'];
    }

    $notes = normalize_string((string) $notes, 255) ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO timetable_entries (timetable_id, day_of_week, period_id, class_subject_id, teacher_user_id, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iiiiisi', $timetableId, $dayOfWeek, $periodId, $classSubjectId, $teacherUserId, $notes, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Add timetable entry failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to add lesson.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'TIMETABLE_ENTRY_ADD', 'timetable_entries', $newId, null, ['timetable_id' => $timetableId, 'day' => $dayOfWeek, 'period_id' => $periodId]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to add lesson.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Lesson added.', 'data' => ['id' => $newId]];
}

function move_entry(mysqli $conn, int $actorUserId, int $entryId, int $newDay, int $newPeriodId): array
{
    $entry = get_entry($conn, $entryId);
    if ($entry === null) {
        return ['success' => false, 'message' => 'Lesson not found.'];
    }
    if ($entry['is_locked']) {
        return ['success' => false, 'message' => 'This lesson is locked. Unlock it before moving.'];
    }

    $timetable = get_timetable($conn, $entry['timetable_id']);
    $period = get_timetable_period($conn, $newPeriodId);
    if ($period === null || !$period['is_teaching_period']) {
        return ['success' => false, 'message' => 'Invalid target period.'];
    }

    $slotStmt = mysqli_prepare($conn, 'SELECT id FROM timetable_entries WHERE timetable_id = ? AND day_of_week = ? AND period_id = ? AND id != ? LIMIT 1');
    mysqli_stmt_bind_param($slotStmt, 'iiii', $entry['timetable_id'], $newDay, $newPeriodId, $entryId);
    mysqli_stmt_execute($slotStmt);
    if (mysqli_fetch_assoc(mysqli_stmt_get_result($slotStmt))) {
        mysqli_stmt_close($slotStmt);
        return ['success' => false, 'message' => 'That day/period is already occupied on this timetable.'];
    }
    mysqli_stmt_close($slotStmt);

    if ($entry['teacher_user_id'] !== null && teacher_slot_conflict($conn, $entry['teacher_user_id'], $newDay, $newPeriodId, $timetable['term_id'], [$entryId])) {
        return ['success' => false, 'message' => 'The teacher is already teaching another class at that day/period.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE timetable_entries SET day_of_week = ?, period_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iii', $newDay, $newPeriodId, $entryId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to move lesson.'];
    }

    insert_audit_log($conn, $actorUserId, 'TIMETABLE_ENTRY_MOVE', 'timetable_entries', $entryId, ['day' => $entry['day_of_week'], 'period_id' => $entry['period_id']], ['day' => $newDay, 'period_id' => $newPeriodId]);

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Lesson moved.'];
}

function swap_entries(mysqli $conn, int $actorUserId, int $entryId1, int $entryId2): array
{
    $e1 = get_entry($conn, $entryId1);
    $e2 = get_entry($conn, $entryId2);
    if ($e1 === null || $e2 === null) {
        return ['success' => false, 'message' => 'One or both lessons were not found.'];
    }
    if ($e1['is_locked'] || $e2['is_locked']) {
        return ['success' => false, 'message' => 'Locked lessons cannot be swapped. Unlock them first.'];
    }
    if ($e1['timetable_id'] !== $e2['timetable_id']) {
        return ['success' => false, 'message' => 'Both lessons must belong to the same timetable.'];
    }

    $timetable = get_timetable($conn, $e1['timetable_id']);

    if ($e1['teacher_user_id'] !== null && teacher_slot_conflict($conn, $e1['teacher_user_id'], $e2['day_of_week'], $e2['period_id'], $timetable['term_id'], [$entryId1, $entryId2])) {
        return ['success' => false, 'message' => 'Swapping would double-book the first lesson\'s teacher.'];
    }
    if ($e2['teacher_user_id'] !== null && teacher_slot_conflict($conn, $e2['teacher_user_id'], $e1['day_of_week'], $e1['period_id'], $timetable['term_id'], [$entryId1, $entryId2])) {
        return ['success' => false, 'message' => 'Swapping would double-book the second lesson\'s teacher.'];
    }

    mysqli_begin_transaction($conn);

    // Move e1 to a temporary out-of-range slot first so the unique (timetable,day,period) key never
    // collides mid-swap, then move e2 into e1's now-vacated original slot BEFORE moving e1 into e2's
    // original slot -- e2 must vacate its slot before e1 can claim it, so the order here is load-bearing.
    $tempStmt = mysqli_prepare($conn, 'UPDATE timetable_entries SET day_of_week = 0 WHERE id = ?');
    mysqli_stmt_bind_param($tempStmt, 'i', $entryId1);
    mysqli_stmt_execute($tempStmt);
    mysqli_stmt_close($tempStmt);

    $stmt2 = mysqli_prepare($conn, 'UPDATE timetable_entries SET day_of_week = ?, period_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt2, 'iii', $e1['day_of_week'], $e1['period_id'], $entryId2);
    $ok2 = mysqli_stmt_execute($stmt2);
    mysqli_stmt_close($stmt2);

    $stmt1 = mysqli_prepare($conn, 'UPDATE timetable_entries SET day_of_week = ?, period_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt1, 'iii', $e2['day_of_week'], $e2['period_id'], $entryId1);
    $ok1 = mysqli_stmt_execute($stmt1);
    mysqli_stmt_close($stmt1);

    if (!$ok1 || !$ok2) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to swap lessons.'];
    }

    insert_audit_log($conn, $actorUserId, 'TIMETABLE_ENTRY_SWAP', 'timetable_entries', $entryId1, ['entry_id_2' => $entryId2], null);

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Lessons swapped.'];
}

function replace_entry_subject(mysqli $conn, int $actorUserId, int $entryId, int $newClassSubjectId): array
{
    $entry = get_entry($conn, $entryId);
    if ($entry === null) {
        return ['success' => false, 'message' => 'Lesson not found.'];
    }
    if ($entry['is_locked']) {
        return ['success' => false, 'message' => 'This lesson is locked. Unlock it before replacing its subject.'];
    }

    $timetable = get_timetable($conn, $entry['timetable_id']);
    $newClassSubject = get_class_subject($conn, $newClassSubjectId);
    if ($newClassSubject === null || $newClassSubject['class_id'] !== $timetable['class_id']) {
        return ['success' => false, 'message' => 'That subject is not assigned to this timetable\'s class.'];
    }

    $newTeacherId = $newClassSubject['teacher_user_id'];
    if ($newTeacherId !== null && teacher_slot_conflict($conn, $newTeacherId, $entry['day_of_week'], $entry['period_id'], $timetable['term_id'], [$entryId])) {
        return ['success' => false, 'message' => 'That subject\'s teacher is already teaching another class at this day/period.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE timetable_entries SET class_subject_id = ?, teacher_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'iii', $newClassSubjectId, $newTeacherId, $entryId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to replace subject.'];
    }

    insert_audit_log($conn, $actorUserId, 'TIMETABLE_ENTRY_REPLACE_SUBJECT', 'timetable_entries', $entryId, ['class_subject_id' => $entry['class_subject_id']], ['class_subject_id' => $newClassSubjectId]);

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Subject replaced.'];
}

function remove_entry(mysqli $conn, int $actorUserId, int $entryId): array
{
    $entry = get_entry($conn, $entryId);
    if ($entry === null) {
        return ['success' => false, 'message' => 'Lesson not found.'];
    }
    if ($entry['is_locked']) {
        return ['success' => false, 'message' => 'This lesson is locked. Unlock it before removing.'];
    }

    $sql = 'DELETE FROM timetable_entries WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $entryId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to remove lesson.'];
    }

    insert_audit_log($conn, $actorUserId, 'TIMETABLE_ENTRY_REMOVE', 'timetable_entries', $entryId, $entry, null);

    return ['success' => true, 'message' => 'Lesson removed.'];
}

function lock_entry(mysqli $conn, int $actorUserId, int $entryId): array
{
    $stmt = mysqli_prepare($conn, 'UPDATE timetable_entries SET is_locked = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $entryId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to lock lesson.'];
    }
    insert_audit_log($conn, $actorUserId, 'TIMETABLE_ENTRY_LOCK', 'timetable_entries', $entryId, null, ['is_locked' => true]);

    return ['success' => true, 'message' => 'Lesson locked.'];
}

function unlock_entry(mysqli $conn, int $actorUserId, int $entryId): array
{
    $stmt = mysqli_prepare($conn, 'UPDATE timetable_entries SET is_locked = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $entryId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to unlock lesson.'];
    }
    insert_audit_log($conn, $actorUserId, 'TIMETABLE_ENTRY_UNLOCK', 'timetable_entries', $entryId, null, ['is_locked' => false]);

    return ['success' => true, 'message' => 'Lesson unlocked.'];
}

function detect_conflicts(mysqli $conn, int $termId): array
{
    $conflicts = [];
    $settings = get_timetable_settings($conn);

    // Teacher double-booked: same teacher, same day+period, across different current timetables.
    $sql = "SELECT en.teacher_user_id, en.day_of_week, en.period_id, u.full_name AS teacher_name, p.name AS period_name,
                GROUP_CONCAT(DISTINCT c.name ORDER BY c.name SEPARATOR ', ') AS class_names,
                COUNT(*) AS cnt
            FROM timetable_entries en
            JOIN timetables t ON t.id = en.timetable_id
            JOIN classes c ON c.id = t.class_id
            JOIN users u ON u.id = en.teacher_user_id
            JOIN timetable_periods p ON p.id = en.period_id
            WHERE t.term_id = ? AND t.is_current = 1 AND t.is_deleted = 0 AND en.teacher_user_id IS NOT NULL
            GROUP BY en.teacher_user_id, en.day_of_week, en.period_id
            HAVING cnt > 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $conflicts[] = [
                'type' => 'teacher_conflict',
                'severity' => 'critical',
                'description' => $row['teacher_name'] . ' is scheduled in ' . $row['class_names'] . ' at the same time (' . TIMETABLE_DAY_NAMES[(int) $row['day_of_week']] . ', ' . $row['period_name'] . ').',
                'suggested_solution' => 'Move or swap one of the conflicting lessons to a free period.',
            ];
        }
    }
    mysqli_stmt_close($stmt);

    // Exceeded teacher weekly workload.
    $sql2 = "SELECT en.teacher_user_id, u.full_name AS teacher_name, COUNT(*) AS lesson_count
            FROM timetable_entries en
            JOIN timetables t ON t.id = en.timetable_id
            JOIN users u ON u.id = en.teacher_user_id
            WHERE t.term_id = ? AND t.is_current = 1 AND t.is_deleted = 0 AND en.teacher_user_id IS NOT NULL
            GROUP BY en.teacher_user_id
            HAVING lesson_count > " . (int) $settings['max_lessons_per_teacher_per_week'];
    $stmt2 = mysqli_prepare($conn, $sql2);
    mysqli_stmt_bind_param($stmt2, 'i', $termId);
    mysqli_stmt_execute($stmt2);
    $result2 = mysqli_stmt_get_result($stmt2);
    if ($result2) {
        while ($row = mysqli_fetch_assoc($result2)) {
            $conflicts[] = [
                'type' => 'exceeded_weekly_hours',
                'severity' => 'warning',
                'description' => $row['teacher_name'] . ' has ' . $row['lesson_count'] . ' lessons this week, above the configured maximum of ' . $settings['max_lessons_per_teacher_per_week'] . '.',
                'suggested_solution' => 'Reassign some lessons to another teacher or raise the weekly maximum in Timetable Settings.',
            ];
        }
    }
    mysqli_stmt_close($stmt2);

    // Exceeded teacher daily lessons.
    $sql3 = "SELECT en.teacher_user_id, u.full_name AS teacher_name, en.day_of_week, COUNT(*) AS lesson_count
            FROM timetable_entries en
            JOIN timetables t ON t.id = en.timetable_id
            JOIN users u ON u.id = en.teacher_user_id
            WHERE t.term_id = ? AND t.is_current = 1 AND t.is_deleted = 0 AND en.teacher_user_id IS NOT NULL
            GROUP BY en.teacher_user_id, en.day_of_week
            HAVING lesson_count > " . (int) $settings['max_lessons_per_teacher_per_day'];
    $stmt3 = mysqli_prepare($conn, $sql3);
    mysqli_stmt_bind_param($stmt3, 'i', $termId);
    mysqli_stmt_execute($stmt3);
    $result3 = mysqli_stmt_get_result($stmt3);
    if ($result3) {
        while ($row = mysqli_fetch_assoc($result3)) {
            $conflicts[] = [
                'type' => 'exceeded_daily_hours',
                'severity' => 'warning',
                'description' => $row['teacher_name'] . ' has ' . $row['lesson_count'] . ' lessons on ' . TIMETABLE_DAY_NAMES[(int) $row['day_of_week']] . ', above the configured daily maximum of ' . $settings['max_lessons_per_teacher_per_day'] . '.',
                'suggested_solution' => 'Move a lesson to a different day.',
            ];
        }
    }
    mysqli_stmt_close($stmt3);

    // Missing subject hours: class_subjects requiring more lessons/week than currently scheduled.
    $sql4 = "SELECT cs.id, s.name AS subject_name, c.name AS class_name, cs.lessons_per_week,
                (SELECT COUNT(*) FROM timetable_entries en
                 JOIN timetables t2 ON t2.id = en.timetable_id
                 WHERE en.class_subject_id = cs.id AND t2.is_current = 1 AND t2.is_deleted = 0) AS scheduled_count
            FROM class_subjects cs
            JOIN subjects s ON s.id = cs.subject_id
            JOIN classes c ON c.id = cs.class_id
            WHERE cs.academic_year_id = (SELECT academic_year_id FROM terms WHERE id = ?)
              AND cs.is_deleted = 0 AND cs.status = 'active' AND cs.lessons_per_week IS NOT NULL
            HAVING scheduled_count < cs.lessons_per_week";
    $stmt4 = mysqli_prepare($conn, $sql4);
    mysqli_stmt_bind_param($stmt4, 'i', $termId);
    mysqli_stmt_execute($stmt4);
    $result4 = mysqli_stmt_get_result($stmt4);
    if ($result4) {
        while ($row = mysqli_fetch_assoc($result4)) {
            $conflicts[] = [
                'type' => 'missing_subject_hours',
                'severity' => 'warning',
                'description' => $row['class_name'] . ' — ' . $row['subject_name'] . ' has ' . (int) $row['scheduled_count'] . ' of ' . (int) $row['lessons_per_week'] . ' required weekly lessons scheduled.',
                'suggested_solution' => 'Add the missing lessons manually or re-run the automatic generator for this class.',
            ];
        }
    }
    mysqli_stmt_close($stmt4);

    // Missing teacher: a class_subject that needs lessons scheduled but has
    // no teacher assigned at all -- the generator silently skips these
    // rather than erroring, so without this check an unstaffed subject just
    // never appears on any timetable with no visible signal why.
    $sql5 = "SELECT s.name AS subject_name, c.name AS class_name
            FROM class_subjects cs
            JOIN subjects s ON s.id = cs.subject_id
            JOIN classes c ON c.id = cs.class_id
            WHERE cs.academic_year_id = (SELECT academic_year_id FROM terms WHERE id = ?)
              AND cs.is_deleted = 0 AND cs.status = 'active'
              AND cs.teacher_user_id IS NULL
              AND cs.lessons_per_week IS NOT NULL AND cs.lessons_per_week > 0";
    $stmt5 = mysqli_prepare($conn, $sql5);
    mysqli_stmt_bind_param($stmt5, 'i', $termId);
    mysqli_stmt_execute($stmt5);
    $result5 = mysqli_stmt_get_result($stmt5);
    if ($result5) {
        while ($row = mysqli_fetch_assoc($result5)) {
            $conflicts[] = [
                'type' => 'missing_teacher',
                'severity' => 'critical',
                'description' => $row['class_name'] . ' — ' . $row['subject_name'] . ' has no teacher assigned, so it cannot be scheduled.',
                'suggested_solution' => 'Allocate a teacher to this class/subject in Teacher Allocation, then re-run the generator.',
            ];
        }
    }
    mysqli_stmt_close($stmt5);

    return $conflicts;
}

function get_teacher_timetable(mysqli $conn, int $teacherUserId, int $termId): array
{
    $sql = "SELECT en.*, p.name AS period_name, p.period_order,
                s.name AS subject_name, s.code AS subject_code,
                cs.is_double_lesson, cs.has_practical, cs.has_lab,
                c.name AS class_name, str.name AS stream_name
            FROM timetable_entries en
            JOIN timetables t ON t.id = en.timetable_id
            JOIN timetable_periods p ON p.id = en.period_id
            JOIN class_subjects cs ON cs.id = en.class_subject_id
            JOIN subjects s ON s.id = cs.subject_id
            JOIN classes c ON c.id = t.class_id
            LEFT JOIN class_streams str ON str.id = t.stream_id
            WHERE en.teacher_user_id = ? AND t.term_id = ? AND t.is_current = 1 AND t.is_deleted = 0
            ORDER BY p.period_order ASC, en.day_of_week ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $teacherUserId, $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $entry = entry_row_to_array($row);
            $entry['class_name'] = $row['class_name'];
            $entry['stream_name'] = $row['stream_name'];
            $rows[] = $entry;
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_department_timetable(mysqli $conn, int $departmentId, int $termId): array
{
    $sql = "SELECT en.*, p.name AS period_name, p.period_order,
                s.name AS subject_name, s.code AS subject_code,
                cs.is_double_lesson, cs.has_practical, cs.has_lab,
                c.name AS class_name, u.full_name AS teacher_name
            FROM timetable_entries en
            JOIN timetables t ON t.id = en.timetable_id
            JOIN timetable_periods p ON p.id = en.period_id
            JOIN class_subjects cs ON cs.id = en.class_subject_id
            JOIN subjects s ON s.id = cs.subject_id
            JOIN classes c ON c.id = t.class_id
            LEFT JOIN users u ON u.id = en.teacher_user_id
            WHERE s.department_id = ? AND t.term_id = ? AND t.is_current = 1 AND t.is_deleted = 0
            ORDER BY c.display_order ASC, p.period_order ASC, en.day_of_week ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $departmentId, $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $entry = entry_row_to_array($row);
            $entry['class_name'] = $row['class_name'];
            $rows[] = $entry;
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_subject_timetable_entries(mysqli $conn, int $subjectId, int $termId): array
{
    $sql = "SELECT en.*, p.name AS period_name, p.period_order,
                s.name AS subject_name, s.code AS subject_code,
                cs.is_double_lesson, cs.has_practical, cs.has_lab,
                c.name AS class_name, u.full_name AS teacher_name
            FROM timetable_entries en
            JOIN timetables t ON t.id = en.timetable_id
            JOIN timetable_periods p ON p.id = en.period_id
            JOIN class_subjects cs ON cs.id = en.class_subject_id
            JOIN subjects s ON s.id = cs.subject_id
            JOIN classes c ON c.id = t.class_id
            LEFT JOIN users u ON u.id = en.teacher_user_id
            WHERE cs.subject_id = ? AND t.term_id = ? AND t.is_current = 1 AND t.is_deleted = 0
            ORDER BY c.display_order ASC, p.period_order ASC, en.day_of_week ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $subjectId, $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $entry = entry_row_to_array($row);
            $entry['class_name'] = $row['class_name'];
            $rows[] = $entry;
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_school_timetable_summary(mysqli $conn, int $termId): array
{
    $sql = "SELECT t.id, t.name, t.status, t.version, c.name AS class_name, str.name AS stream_name,
                (SELECT COUNT(*) FROM timetable_entries e WHERE e.timetable_id = t.id) AS entry_count
            FROM timetables t
            JOIN classes c ON c.id = t.class_id
            LEFT JOIN class_streams str ON str.id = t.stream_id
            WHERE t.term_id = ? AND t.is_current = 1 AND t.is_deleted = 0
            ORDER BY c.display_order ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $termId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    return $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
}

// Feature 8.3 "Daily Timetable" -- every existing view in this module is a
// full week; this is the only one scoped to a single day, with optional
// department/class/teacher/subject/period filters layered on top.
function get_daily_timetable(mysqli $conn, int $termId, int $dayOfWeek, array $filters = []): array
{
    $where = ['t.term_id = ?', 't.is_current = 1', 't.is_deleted = 0', 'en.day_of_week = ?'];
    $params = [$termId, $dayOfWeek];
    $types = 'ii';

    if (!empty($filters['department_id'])) {
        $where[] = 's.department_id = ?';
        $params[] = (int) $filters['department_id'];
        $types .= 'i';
    }
    if (!empty($filters['class_id'])) {
        $where[] = 't.class_id = ?';
        $params[] = (int) $filters['class_id'];
        $types .= 'i';
    }
    if (!empty($filters['teacher_user_id'])) {
        $where[] = 'en.teacher_user_id = ?';
        $params[] = (int) $filters['teacher_user_id'];
        $types .= 'i';
    }
    if (!empty($filters['subject_id'])) {
        $where[] = 'cs.subject_id = ?';
        $params[] = (int) $filters['subject_id'];
        $types .= 'i';
    }
    if (!empty($filters['period_id'])) {
        $where[] = 'en.period_id = ?';
        $params[] = (int) $filters['period_id'];
        $types .= 'i';
    }

    $whereSql = implode(' AND ', $where);
    $sql = "SELECT en.*, p.name AS period_name, p.period_order,
                s.name AS subject_name, s.code AS subject_code,
                cs.is_double_lesson, cs.has_practical, cs.has_lab,
                c.name AS class_name, u.full_name AS teacher_name
            FROM timetable_entries en
            JOIN timetables t ON t.id = en.timetable_id
            JOIN timetable_periods p ON p.id = en.period_id
            JOIN class_subjects cs ON cs.id = en.class_subject_id
            JOIN subjects s ON s.id = cs.subject_id
            JOIN classes c ON c.id = t.class_id
            LEFT JOIN users u ON u.id = en.teacher_user_id
            WHERE $whereSql
            ORDER BY p.period_order ASC, c.display_order ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $entry = entry_row_to_array($row);
            $entry['class_name'] = $row['class_name'];
            $rows[] = $entry;
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// Deterministic per-subject color for lesson cards in the grid views. There
// is no color column on `subjects` (and adding one is out of scope for a
// display-only concern) -- hashing the subject code into a fixed palette
// gives every subject a consistent color across every view/session without
// a schema change. Amber is deliberately excluded: view.php already uses
// amber/lock-icon to mean "locked lesson", and a subject landing on the same
// hue would read as locked when it isn't.
function timetable_subject_color(string $subjectCode): array
{
    $palette = [
        ['border' => 'border-blue-200', 'bg' => 'bg-blue-50', 'text' => 'text-blue-800'],
        ['border' => 'border-emerald-200', 'bg' => 'bg-emerald-50', 'text' => 'text-emerald-800'],
        ['border' => 'border-violet-200', 'bg' => 'bg-violet-50', 'text' => 'text-violet-800'],
        ['border' => 'border-rose-200', 'bg' => 'bg-rose-50', 'text' => 'text-rose-800'],
        ['border' => 'border-cyan-200', 'bg' => 'bg-cyan-50', 'text' => 'text-cyan-800'],
        ['border' => 'border-indigo-200', 'bg' => 'bg-indigo-50', 'text' => 'text-indigo-800'],
        ['border' => 'border-fuchsia-200', 'bg' => 'bg-fuchsia-50', 'text' => 'text-fuchsia-800'],
        ['border' => 'border-orange-200', 'bg' => 'bg-orange-50', 'text' => 'text-orange-800'],
    ];

    return $palette[crc32($subjectCode) % count($palette)];
}
