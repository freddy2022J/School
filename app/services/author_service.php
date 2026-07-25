<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

const AUTHOR_STATUSES = ['active', 'inactive'];

function author_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'bio' => $row['bio'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_authors(mysqli $conn, bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM authors WHERE is_deleted = 0' . ($activeOnly ? " AND status = 'active'" : '') . ' ORDER BY name ASC';
    $result = mysqli_query($conn, $sql);
    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = author_row_to_array($row);
        }
    }
    return $items;
}

function get_author(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT * FROM authors WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row ? author_row_to_array($row) : null;
}

function create_author(mysqli $conn, int $actorUserId, array $input): array
{
    $name = normalize_string($input['name'] ?? '', 190);
    if ($name === '') {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => ['name' => 'Author name is required.']];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM authors WHERE name = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 's', $name);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);
    if ($exists) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => ['name' => 'An author with that name already exists.']];
    }

    $bio = normalize_string((string) ($input['bio'] ?? ''), 500) ?: null;

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'INSERT INTO authors (name, bio, created_by) VALUES (?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'ssi', $name, $bio, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'AUTHOR_CREATE', 'authors', $newId, null, ['name' => $name])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create author.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Author created.', 'data' => ['id' => $newId]];
}

function set_author_status(mysqli $conn, int $actorUserId, int $id, string $status): array
{
    if (!in_array($status, AUTHOR_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }
    $before = get_author($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Author not found.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE authors SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'AUTHOR_STATUS_CHANGE', 'authors', $id, ['status' => $before['status']], ['status' => $status])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status updated.'];
}
