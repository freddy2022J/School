<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/school_service.php';

function class_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'education_level' => (string) $row['education_level'],
        'capacity' => isset($row['capacity']) ? (int) $row['capacity'] : null,
        'display_order' => (int) $row['display_order'],
        'stream_count' => isset($row['stream_count']) ? (int) $row['stream_count'] : null,
        'student_count' => isset($row['student_count']) ? (int) $row['student_count'] : null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_classes(mysqli $conn): array
{
    $sql = "SELECT c.*,
                (SELECT COUNT(*) FROM class_streams s WHERE s.class_id = c.id AND s.is_deleted = 0) AS stream_count,
                (SELECT COUNT(*) FROM student_enrollments e WHERE e.class_id = c.id AND e.is_current = 1 AND e.is_deleted = 0) AS student_count
            FROM classes c
            WHERE c.is_deleted = 0
            ORDER BY c.display_order ASC, c.name ASC";
    $result = mysqli_query($conn, $sql);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = class_row_to_array($row);
        }
    }

    return $rows;
}

function get_school_class(mysqli $conn, int $id): ?array
{
    $sql = "SELECT c.*,
                (SELECT COUNT(*) FROM student_enrollments e WHERE e.class_id = c.id AND e.is_current = 1 AND e.is_deleted = 0) AS student_count
            FROM classes c WHERE c.id = ? AND c.is_deleted = 0 LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? class_row_to_array($row) : null;
}

function get_streams_for_class(mysqli $conn, int $classId): array
{
    $sql = "SELECT s.*,
                (SELECT COUNT(*) FROM student_enrollments e WHERE e.stream_id = s.id AND e.is_current = 1 AND e.is_deleted = 0) AS student_count
            FROM class_streams s
            WHERE s.class_id = ? AND s.is_deleted = 0
            ORDER BY s.name ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $classId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'id' => (int) $row['id'],
                'class_id' => (int) $row['class_id'],
                'name' => (string) $row['name'],
                'capacity' => isset($row['capacity']) ? (int) $row['capacity'] : null,
                'student_count' => (int) $row['student_count'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function create_class(mysqli $conn, int $actorUserId, string $name, string $educationLevel, ?int $capacity, int $displayOrder): array
{
    $name = normalize_string($name, 50);
    if ($name === '') {
        return ['success' => false, 'message' => 'Class name is required.', 'errors' => ['name' => 'Required.']];
    }
    if (!in_array($educationLevel, EDUCATION_LEVELS, true)) {
        return ['success' => false, 'message' => 'Select a valid education level.', 'errors' => ['education_level' => 'Invalid.']];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM classes WHERE name = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 's', $name);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);
    if ($exists) {
        return ['success' => false, 'message' => 'A class with that name already exists.', 'errors' => ['name' => 'Already exists.']];
    }

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO classes (name, education_level, capacity, display_order) VALUES (?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssii', $name, $educationLevel, $capacity, $displayOrder);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create class failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create class.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'CLASS_CREATE', 'classes', $newId, null, ['name' => $name, 'education_level' => $educationLevel]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create class.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Class created.', 'data' => ['id' => $newId]];
}

function update_class(mysqli $conn, int $actorUserId, int $id, string $name, string $educationLevel, ?int $capacity, int $displayOrder): array
{
    $before = get_school_class($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Class not found.'];
    }

    $name = normalize_string($name, 50);
    if ($name === '') {
        return ['success' => false, 'message' => 'Class name is required.', 'errors' => ['name' => 'Required.']];
    }
    if (!in_array($educationLevel, EDUCATION_LEVELS, true)) {
        return ['success' => false, 'message' => 'Select a valid education level.', 'errors' => ['education_level' => 'Invalid.']];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM classes WHERE name = ? AND id != ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 'si', $name, $id);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);
    if ($exists) {
        return ['success' => false, 'message' => 'A class with that name already exists.', 'errors' => ['name' => 'Already exists.']];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE classes SET name = ?, education_level = ?, capacity = ?, display_order = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssiii', $name, $educationLevel, $capacity, $displayOrder, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update class.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'CLASS_UPDATE', 'classes', $id, $before, ['name' => $name]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update class.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Class updated.'];
}

function delete_class(mysqli $conn, int $actorUserId, int $id): array
{
    $class = get_school_class($conn, $id);
    if ($class === null) {
        return ['success' => false, 'message' => 'Class not found.'];
    }
    if (($class['student_count'] ?? 0) > 0) {
        return ['success' => false, 'message' => 'Move the ' . $class['student_count'] . ' currently enrolled student(s) out of this class before deleting it.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE classes SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete class.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'CLASS_DELETE', 'classes', $id, $class, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete class.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Class deleted.'];
}

function create_stream(mysqli $conn, int $actorUserId, int $classId, string $name, ?int $capacity): array
{
    if (get_school_class($conn, $classId) === null) {
        return ['success' => false, 'message' => 'Class not found.'];
    }

    $name = normalize_string($name, 50);
    if ($name === '') {
        return ['success' => false, 'message' => 'Stream name is required.', 'errors' => ['name' => 'Required.']];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM class_streams WHERE class_id = ? AND name = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 'is', $classId, $name);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);
    if ($exists) {
        return ['success' => false, 'message' => 'That stream already exists for this class.', 'errors' => ['name' => 'Already exists.']];
    }

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO class_streams (class_id, name, capacity) VALUES (?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'isi', $classId, $name, $capacity);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create stream failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create stream.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'CLASS_STREAM_CREATE', 'class_streams', $newId, null, ['class_id' => $classId, 'name' => $name]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create stream.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Stream created.', 'data' => ['id' => $newId]];
}

function delete_stream(mysqli $conn, int $actorUserId, int $id): array
{
    $stmt = mysqli_prepare($conn, 'SELECT s.*, (SELECT COUNT(*) FROM student_enrollments e WHERE e.stream_id = s.id AND e.is_current = 1 AND e.is_deleted = 0) AS student_count FROM class_streams s WHERE s.id = ? AND s.is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $stream = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($stream === null) {
        return ['success' => false, 'message' => 'Stream not found.'];
    }
    if ((int) $stream['student_count'] > 0) {
        return ['success' => false, 'message' => 'Move the ' . (int) $stream['student_count'] . ' currently enrolled student(s) out of this stream before deleting it.'];
    }

    mysqli_begin_transaction($conn);

    $delStmt = mysqli_prepare($conn, 'UPDATE class_streams SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($delStmt, 'i', $id);
    $ok = mysqli_stmt_execute($delStmt);
    mysqli_stmt_close($delStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete stream.'];
    }

    insert_audit_log($conn, $actorUserId, 'CLASS_STREAM_DELETE', 'class_streams', $id, ['name' => $stream['name']], null);

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Stream deleted.'];
}
