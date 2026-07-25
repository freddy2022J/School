<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

const BEHAVIOR_CATEGORY_STATUSES = ['active', 'inactive'];

function behavior_category_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'description' => $row['description'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_behavior_categories(mysqli $conn, bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM behavior_categories WHERE is_deleted = 0' . ($activeOnly ? " AND status = 'active'" : '') . ' ORDER BY name ASC';
    $result = mysqli_query($conn, $sql);
    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = behavior_category_row_to_array($row);
        }
    }
    return $items;
}

function get_behavior_category(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT * FROM behavior_categories WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row ? behavior_category_row_to_array($row) : null;
}

function create_behavior_category(mysqli $conn, int $actorUserId, array $input): array
{
    $name = normalize_string($input['name'] ?? '', 100);
    if ($name === '') {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => ['name' => 'Category name is required.']];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM behavior_categories WHERE name = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 's', $name);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);
    if ($exists) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => ['name' => 'A behavior category with that name already exists.']];
    }

    $description = normalize_string((string) ($input['description'] ?? ''), 255) ?: null;

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'INSERT INTO behavior_categories (name, description, created_by) VALUES (?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'ssi', $name, $description, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'BEHAVIOR_CATEGORY_CREATE', 'behavior_categories', $newId, null, ['name' => $name])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create behavior category.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Behavior category created.', 'data' => ['id' => $newId]];
}

function set_behavior_category_status(mysqli $conn, int $actorUserId, int $id, string $status): array
{
    if (!in_array($status, BEHAVIOR_CATEGORY_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }
    $before = get_behavior_category($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Category not found.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE behavior_categories SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'BEHAVIOR_CATEGORY_STATUS_CHANGE', 'behavior_categories', $id, ['status' => $before['status']], ['status' => $status])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status updated.'];
}

// --- Behavior rewards (small recognition-type catalog, e.g. Certificate/Badge/Prize) ---

function behavior_reward_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'description' => $row['description'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_behavior_rewards(mysqli $conn, bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM behavior_rewards WHERE is_deleted = 0' . ($activeOnly ? " AND status = 'active'" : '') . ' ORDER BY name ASC';
    $result = mysqli_query($conn, $sql);
    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = behavior_reward_row_to_array($row);
        }
    }
    return $items;
}

function get_behavior_reward(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT * FROM behavior_rewards WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row ? behavior_reward_row_to_array($row) : null;
}

function create_behavior_reward(mysqli $conn, int $actorUserId, array $input): array
{
    $name = normalize_string($input['name'] ?? '', 100);
    if ($name === '') {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => ['name' => 'Reward name is required.']];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM behavior_rewards WHERE name = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 's', $name);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);
    if ($exists) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => ['name' => 'A reward with that name already exists.']];
    }

    $description = normalize_string((string) ($input['description'] ?? ''), 255) ?: null;

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'INSERT INTO behavior_rewards (name, description, created_by) VALUES (?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'ssi', $name, $description, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'BEHAVIOR_REWARD_CREATE', 'behavior_rewards', $newId, null, ['name' => $name])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create reward.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Reward created.', 'data' => ['id' => $newId]];
}

function set_behavior_reward_status(mysqli $conn, int $actorUserId, int $id, string $status): array
{
    if (!in_array($status, BEHAVIOR_CATEGORY_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }
    $before = get_behavior_reward($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Reward not found.'];
    }

    mysqli_begin_transaction($conn);
    $stmt = mysqli_prepare($conn, 'UPDATE behavior_rewards SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok || !insert_audit_log($conn, $actorUserId, 'BEHAVIOR_REWARD_STATUS_CHANGE', 'behavior_rewards', $id, ['status' => $before['status']], ['status' => $status])) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status updated.'];
}
