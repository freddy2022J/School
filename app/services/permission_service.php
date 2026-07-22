<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

function permission_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'module' => (string) $row['module'],
        'code' => (string) $row['code'],
        'name' => (string) $row['name'],
        'description' => $row['description'],
        'is_system' => ((int) $row['is_system']) === 1,
    ];
}

function get_permissions_grouped(mysqli $conn): array
{
    $sql = 'SELECT * FROM permissions WHERE is_deleted = 0 ORDER BY module ASC, code ASC';
    $result = mysqli_query($conn, $sql);

    $groups = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $groups[$row['module']][] = permission_row_to_array($row);
        }
    }

    return $groups;
}

function get_permission(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT * FROM permissions WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? permission_row_to_array($row) : null;
}

function create_permission(mysqli $conn, int $actorUserId, string $module, string $code, string $name, ?string $description): array
{
    $module = strtolower(normalize_string($module, 100));
    $code = strtolower(normalize_string($code, 100));
    $name = normalize_string($name, 150);
    $description = normalize_string((string) $description, 255);

    $errors = [];
    if ($module === '' || !preg_match('/^[a-z0-9_]+$/', $module)) {
        $errors['module'] = 'Module must be lowercase letters, numbers, underscore.';
    }
    if ($code === '' || !preg_match('/^[a-z0-9_]+\.[a-z0-9_]+$/', $code)) {
        $errors['code'] = 'Code must be in the form module.action (e.g. transport.manage).';
    }
    if ($name === '') {
        $errors['name'] = 'Display name is required.';
    }

    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM permissions WHERE code = ? LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 's', $code);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);

    if ($exists) {
        return ['success' => false, 'message' => 'That permission code already exists.', 'errors' => ['code' => 'Already exists.']];
    }

    $descValue = $description === '' ? null : $description;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO permissions (module, code, name, description, is_system) VALUES (?, ?, ?, ?, 0)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssss', $module, $code, $name, $descValue);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create permission failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create permission.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'PERMISSION_CREATE', 'permissions', $newId, null, ['code' => $code, 'module' => $module]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create permission.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Permission created.', 'data' => ['id' => $newId]];
}

function update_permission(mysqli $conn, int $actorUserId, int $id, string $name, ?string $description): array
{
    $before = get_permission($conn, $id);
    if ($before === null) {
        return ['success' => false, 'message' => 'Permission not found.'];
    }

    $name = normalize_string($name, 150);
    $description = normalize_string((string) $description, 255);
    if ($name === '') {
        return ['success' => false, 'message' => 'Display name is required.', 'errors' => ['name' => 'Required.']];
    }

    $descValue = $description === '' ? null : $description;

    mysqli_begin_transaction($conn);

    // Module and code are load-bearing identifiers referenced directly in
    // application code (require_permission('schools.view', ...)); only the
    // human-facing name/description are ever editable.
    $sql = 'UPDATE permissions SET name = ?, description = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssi', $name, $descValue, $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update permission.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'PERMISSION_UPDATE', 'permissions', $id, $before, ['name' => $name, 'description' => $descValue]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update permission.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Permission updated.'];
}

function delete_permission(mysqli $conn, int $actorUserId, int $id): array
{
    $permission = get_permission($conn, $id);
    if ($permission === null) {
        return ['success' => false, 'message' => 'Permission not found.'];
    }

    if ($permission['is_system']) {
        return ['success' => false, 'message' => 'Built-in permissions cannot be deleted.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE permissions SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete permission.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'PERMISSION_DELETE', 'permissions', $id, $permission, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete permission.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Permission deleted.'];
}

function get_role_permission_map(mysqli $conn, int $roleId): array
{
    $sql = 'SELECT permission_id FROM role_permissions WHERE role_id = ? AND is_deleted = 0 AND is_allowed = 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $roleId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $map = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $map[(int) $row['permission_id']] = true;
        }
    }
    mysqli_stmt_close($stmt);

    return $map;
}

function set_role_permission(mysqli $conn, int $actorUserId, int $roleId, int $permissionId, bool $grant): array
{
    $existsStmt = mysqli_prepare($conn, 'SELECT id, is_deleted FROM role_permissions WHERE role_id = ? AND permission_id = ? LIMIT 1');
    mysqli_stmt_bind_param($existsStmt, 'ii', $roleId, $permissionId);
    mysqli_stmt_execute($existsStmt);
    $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($existsStmt));
    mysqli_stmt_close($existsStmt);

    mysqli_begin_transaction($conn);

    if ($grant) {
        if ($existing) {
            $sql = 'UPDATE role_permissions SET is_allowed = 1, is_deleted = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
            $stmt = mysqli_prepare($conn, $sql);
            $rowId = (int) $existing['id'];
            mysqli_stmt_bind_param($stmt, 'i', $rowId);
        } else {
            $sql = 'INSERT INTO role_permissions (role_id, permission_id, is_allowed) VALUES (?, ?, 1)';
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, 'ii', $roleId, $permissionId);
        }
    } else {
        if (!$existing) {
            mysqli_rollback($conn);
            return ['success' => true, 'message' => 'Permission already not assigned.'];
        }
        $sql = 'UPDATE role_permissions SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
        $stmt = mysqli_prepare($conn, $sql);
        $rowId = (int) $existing['id'];
        mysqli_stmt_bind_param($stmt, 'i', $rowId);
    }

    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Set role permission failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update role permission.'];
    }

    $auditOk = insert_audit_log(
        $conn,
        $actorUserId,
        $grant ? 'ROLE_PERMISSION_GRANT' : 'ROLE_PERMISSION_REVOKE',
        'role_permissions',
        $roleId,
        null,
        ['permission_id' => $permissionId]
    );
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update role permission.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => $grant ? 'Permission granted to role.' : 'Permission removed from role.'];
}

function get_user_permission_overrides(mysqli $conn, int $userId): array
{
    $sql = "SELECT up.id, up.permission_id, up.is_allowed, up.reason, up.created_at, p.code, p.name, p.module
            FROM user_permissions up
            JOIN permissions p ON p.id = up.permission_id
            WHERE up.user_id = ? AND up.is_deleted = 0
            ORDER BY p.module ASC, p.code ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'id' => (int) $row['id'],
                'permission_id' => (int) $row['permission_id'],
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'module' => (string) $row['module'],
                'type' => ((int) $row['is_allowed']) === 1 ? 'grant' : 'deny',
                'reason' => $row['reason'],
                'created_at' => (string) $row['created_at'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function set_user_permission_override(mysqli $conn, int $actorUserId, int $targetUserId, int $permissionId, bool $allow, ?string $reason): array
{
    $reason = normalize_string((string) $reason, 255);
    $reasonValue = $reason === '' ? null : $reason;

    $existsStmt = mysqli_prepare($conn, 'SELECT id FROM user_permissions WHERE user_id = ? AND permission_id = ? LIMIT 1');
    mysqli_stmt_bind_param($existsStmt, 'ii', $targetUserId, $permissionId);
    mysqli_stmt_execute($existsStmt);
    $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($existsStmt));
    mysqli_stmt_close($existsStmt);

    $allowInt = $allow ? 1 : 0;

    mysqli_begin_transaction($conn);

    if ($existing) {
        $rowId = (int) $existing['id'];
        $sql = 'UPDATE user_permissions SET is_allowed = ?, reason = ?, is_deleted = 0, created_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'isii', $allowInt, $reasonValue, $actorUserId, $rowId);
    } else {
        $sql = 'INSERT INTO user_permissions (user_id, permission_id, is_allowed, reason, created_by) VALUES (?, ?, ?, ?, ?)';
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'iiisi', $targetUserId, $permissionId, $allowInt, $reasonValue, $actorUserId);
    }

    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Set user permission override failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to set permission override.'];
    }

    $auditOk = insert_audit_log(
        $conn,
        $actorUserId,
        'USER_PERMISSION_OVERRIDE_SET',
        'user_permissions',
        $targetUserId,
        null,
        ['permission_id' => $permissionId, 'type' => $allow ? 'grant' : 'deny', 'reason' => $reasonValue]
    );
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to set permission override.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Override saved: ' . ($allow ? 'grant' : 'deny') . '.'];
}

function remove_user_permission_override(mysqli $conn, int $actorUserId, int $targetUserId, int $permissionId): array
{
    $sql = 'UPDATE user_permissions SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE user_id = ? AND permission_id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $targetUserId, $permissionId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to remove override.'];
    }

    insert_audit_log($conn, $actorUserId, 'USER_PERMISSION_OVERRIDE_REMOVE', 'user_permissions', $targetUserId, null, ['permission_id' => $permissionId]);

    return ['success' => true, 'message' => 'Override removed.'];
}
