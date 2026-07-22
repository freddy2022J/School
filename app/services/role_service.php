<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

function slugify_role_code(string $name): string
{
    $code = strtolower(trim($name));
    $code = preg_replace('/[^a-z0-9]+/', '_', $code);
    $code = trim((string) $code, '_');

    return $code === '' ? 'role' : substr($code, 0, 45);
}

function generate_unique_role_code(mysqli $conn, string $name): string
{
    $base = slugify_role_code($name);
    $code = $base;
    $suffix = 1;

    while (true) {
        $stmt = mysqli_prepare($conn, 'SELECT id FROM roles WHERE code = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $code);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$exists) {
            return $code;
        }

        $suffix++;
        $code = substr($base, 0, 45) . '_' . $suffix;
    }
}

function role_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'code' => (string) $row['code'],
        'description' => $row['description'],
        'is_active' => ((int) $row['is_active']) === 1,
        'is_system' => ((int) $row['is_system']) === 1,
        'user_count' => isset($row['user_count']) ? (int) $row['user_count'] : null,
        'permission_count' => isset($row['permission_count']) ? (int) $row['permission_count'] : null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_roles(mysqli $conn): array
{
    $sql = "SELECT r.*,
                (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id AND u.is_deleted = 0) AS user_count,
                (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id AND rp.is_deleted = 0 AND rp.is_allowed = 1) AS permission_count
            FROM roles r
            WHERE r.is_deleted = 0
            ORDER BY r.is_system DESC, r.name ASC";
    $result = mysqli_query($conn, $sql);
    $rows = [];

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = role_row_to_array($row);
        }
    }

    return $rows;
}

function get_role(mysqli $conn, int $roleId): ?array
{
    $sql = 'SELECT * FROM roles WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $roleId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? role_row_to_array($row) : null;
}

function create_role(mysqli $conn, int $actorUserId, string $name, ?string $description): array
{
    $name = normalize_string($name, 100);
    $description = normalize_string((string) $description, 255);

    if ($name === '') {
        return ['success' => false, 'message' => 'Role name is required.', 'errors' => ['name' => 'Required.']];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM roles WHERE name = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 's', $name);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);

    if ($exists) {
        return ['success' => false, 'message' => 'A role with that name already exists.', 'errors' => ['name' => 'Already exists.']];
    }

    $code = generate_unique_role_code($conn, $name);
    $descValue = $description === '' ? null : $description;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO roles (name, code, description, is_system) VALUES (?, ?, ?, 0)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sss', $name, $code, $descValue);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create role failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create role.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ROLE_CREATE', 'roles', $newId, null, ['name' => $name, 'code' => $code]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create role.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Role created.', 'data' => ['id' => $newId, 'code' => $code]];
}

function update_role(mysqli $conn, int $actorUserId, int $roleId, string $name, ?string $description): array
{
    $before = get_role($conn, $roleId);
    if ($before === null) {
        return ['success' => false, 'message' => 'Role not found.'];
    }

    $name = normalize_string($name, 100);
    $description = normalize_string((string) $description, 255);

    if ($name === '') {
        return ['success' => false, 'message' => 'Role name is required.', 'errors' => ['name' => 'Required.']];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM roles WHERE name = ? AND id != ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 'si', $name, $roleId);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);

    if ($exists) {
        return ['success' => false, 'message' => 'A role with that name already exists.', 'errors' => ['name' => 'Already exists.']];
    }

    $descValue = $description === '' ? null : $description;

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE roles SET name = ?, description = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssi', $name, $descValue, $roleId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update role.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ROLE_UPDATE', 'roles', $roleId, $before, ['name' => $name, 'description' => $descValue]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update role.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Role updated.'];
}

function delete_role(mysqli $conn, int $actorUserId, int $roleId): array
{
    $role = get_role($conn, $roleId);
    if ($role === null) {
        return ['success' => false, 'message' => 'Role not found.'];
    }

    if ($role['is_system']) {
        return ['success' => false, 'message' => 'Built-in roles cannot be deleted.'];
    }

    if (($role['user_count'] ?? 0) > 0) {
        return ['success' => false, 'message' => 'Reassign the ' . $role['user_count'] . ' user(s) on this role before deleting it.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE roles SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $roleId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete role.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ROLE_DELETE', 'roles', $roleId, $role, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete role.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Role deleted.'];
}

function duplicate_role(mysqli $conn, int $actorUserId, int $sourceRoleId, string $newName): array
{
    $source = get_role($conn, $sourceRoleId);
    if ($source === null) {
        return ['success' => false, 'message' => 'Source role not found.'];
    }

    $created = create_role($conn, $actorUserId, $newName, $source['description']);
    if (empty($created['success'])) {
        return $created;
    }

    $newRoleId = (int) $created['data']['id'];

    $sql = 'INSERT INTO role_permissions (role_id, permission_id, is_allowed)
            SELECT ?, permission_id, is_allowed FROM role_permissions WHERE role_id = ? AND is_deleted = 0';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $newRoleId, $sourceRoleId);
    $ok = mysqli_stmt_execute($stmt);
    $copied = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        log_app_error('Duplicate role permission copy failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Role created, but copying permissions failed. Assign them manually.'];
    }

    insert_audit_log($conn, $actorUserId, 'ROLE_DUPLICATE', 'roles', $newRoleId, ['source_role_id' => $sourceRoleId], ['permissions_copied' => $copied]);

    return ['success' => true, 'message' => "Role duplicated with $copied permission(s) copied.", 'data' => ['id' => $newRoleId]];
}
