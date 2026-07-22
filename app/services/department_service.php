<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

function department_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'code' => (string) $row['code'],
        'head_user_id' => isset($row['head_user_id']) ? (int) $row['head_user_id'] : null,
        'head_name' => $row['head_name'] ?? null,
        'description' => $row['description'],
        'staff_count' => isset($row['staff_count']) ? (int) $row['staff_count'] : null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_departments(mysqli $conn): array
{
    $sql = "SELECT d.*, u.full_name AS head_name,
                (SELECT COUNT(*) FROM staff_profiles sp WHERE sp.department_id = d.id) AS staff_count
            FROM departments d
            LEFT JOIN users u ON u.id = d.head_user_id
            WHERE d.is_deleted = 0
            ORDER BY d.name ASC";
    $result = mysqli_query($conn, $sql);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = department_row_to_array($row);
        }
    }

    return $rows;
}

function get_department(mysqli $conn, int $id): ?array
{
    $sql = "SELECT d.*, u.full_name AS head_name,
                (SELECT COUNT(*) FROM staff_profiles sp WHERE sp.department_id = d.id) AS staff_count
            FROM departments d
            LEFT JOIN users u ON u.id = d.head_user_id
            WHERE d.id = ? AND d.is_deleted = 0 LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? department_row_to_array($row) : null;
}

function generate_unique_department_code(mysqli $conn, string $name): string
{
    $base = strtolower(trim($name));
    $base = preg_replace('/[^a-z0-9]+/', '_', $base);
    $base = trim((string) $base, '_') ?: 'dept';
    $base = substr($base, 0, 25);

    $code = $base;
    $suffix = 1;
    while (true) {
        $stmt = mysqli_prepare($conn, 'SELECT id FROM departments WHERE code = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $code);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$exists) {
            return $code;
        }
        $suffix++;
        $code = $base . '_' . $suffix;
    }
}

function create_department(mysqli $conn, int $actorUserId, string $name, ?string $description, ?int $headUserId): array
{
    $name = normalize_string($name, 100);
    $description = normalize_string((string) $description, 255);

    if ($name === '') {
        return ['success' => false, 'message' => 'Department name is required.', 'errors' => ['name' => 'Required.']];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM departments WHERE name = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 's', $name);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);

    if ($exists) {
        return ['success' => false, 'message' => 'A department with that name already exists.', 'errors' => ['name' => 'Already exists.']];
    }

    $code = generate_unique_department_code($conn, $name);
    $descValue = $description === '' ? null : $description;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO departments (name, code, description, head_user_id) VALUES (?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sssi', $name, $code, $descValue, $headUserId);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create department failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create department.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DEPARTMENT_CREATE', 'departments', $newId, null, ['name' => $name, 'code' => $code]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create department.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Department created.', 'data' => ['id' => $newId]];
}

function update_department(mysqli $conn, int $actorUserId, int $id, string $name, ?string $description, ?int $headUserId): array
{
    $before = get_department($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Department not found.'];
    }

    $name = normalize_string($name, 100);
    $description = normalize_string((string) $description, 255);
    if ($name === '') {
        return ['success' => false, 'message' => 'Department name is required.', 'errors' => ['name' => 'Required.']];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM departments WHERE name = ? AND id != ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 'si', $name, $id);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);

    if ($exists) {
        return ['success' => false, 'message' => 'A department with that name already exists.', 'errors' => ['name' => 'Already exists.']];
    }

    $descValue = $description === '' ? null : $description;

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE departments SET name = ?, description = ?, head_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssii', $name, $descValue, $headUserId, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update department.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DEPARTMENT_UPDATE', 'departments', $id, $before, ['name' => $name]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update department.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Department updated.'];
}

function delete_department(mysqli $conn, int $actorUserId, int $id): array
{
    $department = get_department($conn, $id);
    if ($department === null) {
        return ['success' => false, 'message' => 'Department not found.'];
    }

    if (($department['staff_count'] ?? 0) > 0) {
        return ['success' => false, 'message' => 'Reassign the ' . $department['staff_count'] . ' staff member(s) in this department before deleting it.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE departments SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete department.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'DEPARTMENT_DELETE', 'departments', $id, $department, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete department.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Department deleted.'];
}
