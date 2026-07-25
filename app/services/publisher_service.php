<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

const PUBLISHER_STATUSES = ['active', 'inactive'];

function publisher_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'address' => $row['address'],
        'contact' => $row['contact'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_publishers(mysqli $conn, bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM publishers WHERE is_deleted = 0' . ($activeOnly ? " AND status = 'active'" : '') . ' ORDER BY name ASC';
    $result = mysqli_query($conn, $sql);
    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = publisher_row_to_array($row);
        }
    }
    return $items;
}

function get_publisher(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT * FROM publishers WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row ? publisher_row_to_array($row) : null;
}

function create_publisher(mysqli $conn, int $actorUserId, array $input): array
{
    $name = normalize_string($input['name'] ?? '', 190);
    if ($name === '') {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => ['name' => 'Publisher name is required.']];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM publishers WHERE name = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 's', $name);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);
    if ($exists) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => ['name' => 'A publisher with that name already exists.']];
    }

    $address = normalize_string((string) ($input['address'] ?? ''), 255) ?: null;
    $contact = normalize_string((string) ($input['contact'] ?? ''), 100) ?: null;

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'INSERT INTO publishers (name, address, contact, created_by) VALUES (?, ?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'sssi', $name, $address, $contact, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'PUBLISHER_CREATE', 'publishers', $newId, null, ['name' => $name])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create publisher.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Publisher created.', 'data' => ['id' => $newId]];
}

function set_publisher_status(mysqli $conn, int $actorUserId, int $id, string $status): array
{
    if (!in_array($status, PUBLISHER_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }
    $before = get_publisher($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Publisher not found.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE publishers SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'PUBLISHER_STATUS_CHANGE', 'publishers', $id, ['status' => $before['status']], ['status' => $status])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status updated.'];
}
