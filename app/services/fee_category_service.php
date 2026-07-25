<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

const FEE_CATEGORY_STATUSES = ['active', 'inactive'];

function fee_category_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'description' => $row['description'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}

function get_fee_categories(mysqli $conn, bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM fee_categories WHERE is_deleted = 0'
        . ($activeOnly ? " AND status = 'active'" : '')
        . ' ORDER BY name ASC';
    $result = mysqli_query($conn, $sql);
    $items = [];

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = fee_category_row_to_array($row);
        }
    }

    return $items;
}

function get_fee_category(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT * FROM fee_categories WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Get fee category prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? fee_category_row_to_array($row) : null;
}

function validate_fee_category_input(mysqli $conn, array $input, ?int $excludeId = null): array
{
    $errors = [];
    $name = normalize_string($input['name'] ?? '', 100);

    if ($name === '') {
        $errors['name'] = 'Category name is required.';
    }

    if ($name !== '') {
        $sql = 'SELECT id FROM fee_categories WHERE name = ? AND is_deleted = 0' . ($excludeId !== null ? ' AND id != ?' : '') . ' LIMIT 1';
        $stmt = mysqli_prepare($conn, $sql);
        if ($excludeId !== null) {
            mysqli_stmt_bind_param($stmt, 'si', $name, $excludeId);
        } else {
            mysqli_stmt_bind_param($stmt, 's', $name);
        }
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if ($exists) {
            $errors['name'] = 'A fee category with that name already exists.';
        }
    }

    return $errors;
}

function create_fee_category(mysqli $conn, int $actorUserId, array $input): array
{
    $errors = validate_fee_category_input($conn, $input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $name = normalize_string($input['name'], 100);
    $description = normalize_string((string) ($input['description'] ?? ''), 255) ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO fee_categories (name, description, created_by) VALUES (?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Create fee category prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create fee category.'];
    }

    mysqli_stmt_bind_param($stmt, 'ssi', $name, $description, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create fee category failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create fee category.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'FEE_CATEGORY_CREATE', 'fee_categories', $newId, null, ['name' => $name]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create fee category.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Fee category created.', 'data' => ['id' => $newId]];
}

function update_fee_category(mysqli $conn, int $actorUserId, int $id, array $input): array
{
    $before = get_fee_category($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Fee category not found.'];
    }

    $errors = validate_fee_category_input($conn, $input, $id);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $name = normalize_string($input['name'], 100);
    $description = normalize_string((string) ($input['description'] ?? ''), 255) ?: null;

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE fee_categories SET name = ?, description = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssi', $name, $description, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update fee category failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update fee category.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'FEE_CATEGORY_UPDATE', 'fee_categories', $id, $before, ['name' => $name, 'description' => $description]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update fee category.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Fee category updated.'];
}

function set_fee_category_status(mysqli $conn, int $actorUserId, int $id, string $status): array
{
    if (!in_array($status, FEE_CATEGORY_STATUSES, true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }

    $before = get_fee_category($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Fee category not found.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE fee_categories SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'si', $status, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'FEE_CATEGORY_STATUS_CHANGE', 'fee_categories', $id, ['status' => $before['status']], ['status' => $status]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update status.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Status updated to ' . $status . '.'];
}

function delete_fee_category(mysqli $conn, int $actorUserId, int $id): array
{
    $before = get_fee_category($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Fee category not found.'];
    }

    $checkSql = 'SELECT
            (SELECT COUNT(*) FROM fee_structures WHERE fee_category_id = ? AND is_deleted = 0) +
            (SELECT COUNT(*) FROM student_fees WHERE fee_category_id = ? AND is_deleted = 0) AS cnt';
    $checkStmt = mysqli_prepare($conn, $checkSql);
    mysqli_stmt_bind_param($checkStmt, 'ii', $id, $id);
    mysqli_stmt_execute($checkStmt);
    $inUse = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt))['cnt'] ?? 0);
    mysqli_stmt_close($checkStmt);

    if ($inUse > 0) {
        return ['success' => false, 'message' => 'This category is used by existing fee structures or student fees. Deactivate it instead of deleting.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE fee_categories SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete fee category.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'FEE_CATEGORY_DELETE', 'fee_categories', $id, $before, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete fee category.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Fee category deleted.'];
}
