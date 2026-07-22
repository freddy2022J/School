<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/permission_helper.php';

function permission_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'module' => (string) $row['module'],
        'group_id' => isset($row['group_id']) ? (int) $row['group_id'] : null,
        'group_name' => $row['group_name'] ?? null,
        'group_color' => (string) ($row['group_color'] ?? 'slate'),
        'display_order' => (int) ($row['display_order'] ?? 0),
        'code' => (string) $row['code'],
        'name' => (string) $row['name'],
        'description' => $row['description'],
        'is_system' => ((int) $row['is_system']) === 1,
    ];
}

function get_permission_groups(mysqli $conn): array
{
    $sql = 'SELECT * FROM permission_groups WHERE is_deleted = 0 ORDER BY display_order ASC, name ASC';
    $result = mysqli_query($conn, $sql);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'code' => (string) $row['code'],
                'color' => (string) $row['color'],
                'icon' => $row['icon'],
                'display_order' => (int) $row['display_order'],
            ];
        }
    }

    return $rows;
}

function get_permissions_grouped(mysqli $conn): array
{
    $sql = "SELECT p.*, g.name AS group_name, g.color AS group_color, g.display_order AS group_order
            FROM permissions p
            LEFT JOIN permission_groups g ON g.id = p.group_id
            WHERE p.is_deleted = 0
            ORDER BY COALESCE(g.display_order, 999) ASC, p.module ASC, p.display_order ASC, p.code ASC";
    $result = mysqli_query($conn, $sql);

    $groups = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $label = $row['group_name'] ?? ucfirst((string) $row['module']);
            $groups[$label][] = permission_row_to_array($row);
        }
    }

    return $groups;
}

function get_permission(mysqli $conn, int $id): ?array
{
    $sql = 'SELECT p.*, g.name AS group_name, g.color AS group_color
            FROM permissions p
            LEFT JOIN permission_groups g ON g.id = p.group_id
            WHERE p.id = ? AND p.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? permission_row_to_array($row) : null;
}

function get_permission_group(mysqli $conn, int $groupId): ?array
{
    $sql = 'SELECT * FROM permission_groups WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $groupId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ?: null;
}

function create_permission(mysqli $conn, int $actorUserId, int $groupId, string $action, string $name, ?string $description, int $displayOrder = 0): array
{
    $group = get_permission_group($conn, $groupId);
    $action = strtolower(normalize_string($action, 50));
    $name = normalize_string($name, 150);
    $description = normalize_string((string) $description, 255);

    $errors = [];
    if ($group === null) {
        $errors['group_id'] = 'Select a valid permission group.';
    }
    if ($action === '' || !preg_match('/^[a-z0-9_]+$/', $action)) {
        $errors['action'] = 'Action must be lowercase letters, numbers, underscore (e.g. manage, view, create).';
    }
    if ($name === '') {
        $errors['name'] = 'Display name is required.';
    }

    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $module = $group['code'];
    $code = $module . '.' . $action;

    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM permissions WHERE code = ? LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 's', $code);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);

    if ($exists) {
        return ['success' => false, 'message' => 'That permission code already exists.', 'errors' => ['action' => 'Already exists for this group.']];
    }

    $descValue = $description === '' ? null : $description;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO permissions (module, group_id, display_order, code, name, description, is_system) VALUES (?, ?, ?, ?, ?, ?, 0)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'siisss', $module, $groupId, $displayOrder, $code, $name, $descValue);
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

function update_permission(mysqli $conn, int $actorUserId, int $id, string $name, ?string $description, ?int $groupId = null, int $displayOrder = 0): array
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

    if ($groupId !== null && get_permission_group($conn, $groupId) === null) {
        return ['success' => false, 'message' => 'Select a valid permission group.', 'errors' => ['group_id' => 'Invalid group.']];
    }

    $descValue = $description === '' ? null : $description;
    $groupIdValue = $groupId ?? $before['group_id'];

    mysqli_begin_transaction($conn);

    // Module and code are load-bearing identifiers referenced directly in
    // application code (require_permission('schools.view', ...)) and never
    // change; group_id is purely organizational and can be reassigned freely.
    $sql = 'UPDATE permissions SET name = ?, description = ?, group_id = ?, display_order = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssiii', $name, $descValue, $groupIdValue, $displayOrder, $id);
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

// Not wrapped in one outer transaction: set_role_permission() commits its
// own transaction per call, and MySQL has no real nested transactions (a
// BEGIN while one is already open just commits it), so an outer wrapper
// here would be cosmetic, not atomic. Each toggle is independently valid;
// this reports exactly how many succeeded rather than a false all-or-nothing.
function set_role_permissions_bulk(mysqli $conn, int $actorUserId, int $roleId, array $permissionIds, bool $grant): array
{
    $permissionIds = array_values(array_unique(array_map('intval', $permissionIds)));
    if (empty($permissionIds)) {
        return ['success' => false, 'message' => 'No permissions selected.'];
    }

    $succeeded = 0;
    foreach ($permissionIds as $permissionId) {
        $result = set_role_permission($conn, $actorUserId, $roleId, $permissionId, $grant);
        if (!empty($result['success'])) {
            $succeeded++;
        }
    }

    if ($succeeded === 0) {
        return ['success' => false, 'message' => 'Unable to update any of the selected permissions.'];
    }

    $verb = $grant ? 'granted' : 'removed';
    if ($succeeded < count($permissionIds)) {
        return ['success' => true, 'message' => "$succeeded of " . count($permissionIds) . " permission(s) $verb; the rest failed."];
    }

    return ['success' => true, 'message' => "$succeeded permission(s) $verb."];
}

function get_user_permission_overrides(mysqli $conn, int $userId): array
{
    $sql = "SELECT up.id, up.permission_id, up.is_allowed, up.reason, up.expires_at, up.approval_notes, up.created_at,
                   p.code, p.name, p.module, creator.full_name AS created_by_name
            FROM user_permissions up
            JOIN permissions p ON p.id = up.permission_id
            LEFT JOIN users creator ON creator.id = up.created_by
            WHERE up.user_id = ? AND up.is_deleted = 0
            ORDER BY p.module ASC, p.code ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $expiresAt = $row['expires_at'];
            $rows[] = [
                'id' => (int) $row['id'],
                'permission_id' => (int) $row['permission_id'],
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'module' => (string) $row['module'],
                'type' => ((int) $row['is_allowed']) === 1 ? 'grant' : 'deny',
                'reason' => $row['reason'],
                'expires_at' => $expiresAt,
                'is_expired' => $expiresAt !== null && strtotime((string) $expiresAt) <= time(),
                'approval_notes' => $row['approval_notes'],
                'created_by_name' => $row['created_by_name'],
                'created_at' => (string) $row['created_at'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function set_user_permission_override(mysqli $conn, int $actorUserId, int $targetUserId, int $permissionId, bool $allow, ?string $reason, ?string $expiresAt = null, ?string $approvalNotes = null): array
{
    $reason = normalize_string((string) $reason, 255);
    $reasonValue = $reason === '' ? null : $reason;
    $approvalNotes = normalize_string((string) $approvalNotes, 255);
    $approvalNotesValue = $approvalNotes === '' ? null : $approvalNotes;

    $expiresAtValue = null;
    if ($expiresAt !== null && trim($expiresAt) !== '') {
        $timestamp = strtotime($expiresAt);
        if ($timestamp === false) {
            return ['success' => false, 'message' => 'Invalid expiry date.', 'errors' => ['expires_at' => 'Invalid date.']];
        }
        if ($timestamp <= time()) {
            return ['success' => false, 'message' => 'Expiry date must be in the future.', 'errors' => ['expires_at' => 'Must be in the future.']];
        }
        $expiresAtValue = date('Y-m-d H:i:s', $timestamp);
    }

    $existsStmt = mysqli_prepare($conn, 'SELECT id FROM user_permissions WHERE user_id = ? AND permission_id = ? LIMIT 1');
    mysqli_stmt_bind_param($existsStmt, 'ii', $targetUserId, $permissionId);
    mysqli_stmt_execute($existsStmt);
    $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($existsStmt));
    mysqli_stmt_close($existsStmt);

    $allowInt = $allow ? 1 : 0;

    mysqli_begin_transaction($conn);

    if ($existing) {
        $rowId = (int) $existing['id'];
        $sql = 'UPDATE user_permissions SET is_allowed = ?, reason = ?, expires_at = ?, approval_notes = ?, is_deleted = 0, created_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'isssii', $allowInt, $reasonValue, $expiresAtValue, $approvalNotesValue, $actorUserId, $rowId);
    } else {
        $sql = 'INSERT INTO user_permissions (user_id, permission_id, is_allowed, reason, expires_at, approval_notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)';
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, 'iiisssi', $targetUserId, $permissionId, $allowInt, $reasonValue, $expiresAtValue, $approvalNotesValue, $actorUserId);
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
        ['permission_id' => $permissionId, 'type' => $allow ? 'grant' : 'deny', 'reason' => $reasonValue, 'expires_at' => $expiresAtValue]
    );
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to set permission override.'];
    }

    mysqli_commit($conn);
    $expiryNote = $expiresAtValue !== null ? ' (expires ' . $expiresAtValue . ')' : '';
    return ['success' => true, 'message' => 'Override saved: ' . ($allow ? 'grant' : 'deny') . $expiryNote . '.'];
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

// Resolves, permission by permission, exactly how the live engine
// (fetch_user_permissions) will decide access -- built for debugging "why
// can/can't this user do X" without re-deriving the logic by hand.
function get_effective_permissions(mysqli $conn, int $userId): array
{
    $roleId = get_user_role_id($conn, $userId);

    $sql = "SELECT p.id, p.code, p.name, p.module,
                   rp.is_allowed AS role_allowed,
                   up.is_allowed AS override_allowed, up.expires_at AS override_expires, up.reason AS override_reason
            FROM permissions p
            LEFT JOIN role_permissions rp ON rp.permission_id = p.id AND rp.role_id = ? AND rp.is_deleted = 0
            LEFT JOIN user_permissions up ON up.permission_id = p.id AND up.user_id = ? AND up.is_deleted = 0
            WHERE p.is_deleted = 0
            ORDER BY p.module ASC, p.code ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $roleId, $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $roleGranted = ((int) ($row['role_allowed'] ?? 0)) === 1;
            $hasOverride = $row['override_allowed'] !== null;
            $overrideExpired = $hasOverride && $row['override_expires'] !== null && strtotime((string) $row['override_expires']) <= time();
            $overrideGrants = $hasOverride && ((int) $row['override_allowed']) === 1;

            if ($hasOverride && !$overrideExpired) {
                $status = $overrideGrants ? 'granted_override' : 'denied_override';
                $effective = $overrideGrants;
            } else {
                $status = $roleGranted ? 'granted_role' : 'not_granted';
                $effective = $roleGranted;
            }

            $rows[] = [
                'id' => (int) $row['id'],
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'module' => (string) $row['module'],
                'effective' => $effective,
                'status' => $status,
                'role_granted' => $roleGranted,
                'has_expired_override' => $overrideExpired,
                'override_reason' => $row['override_reason'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function compare_roles(mysqli $conn, int $roleIdA, int $roleIdB): array
{
    $mapA = get_role_permission_map($conn, $roleIdA);
    $mapB = get_role_permission_map($conn, $roleIdB);

    $allPermissions = [];
    $result = mysqli_query($conn, 'SELECT id, code, name, module FROM permissions WHERE is_deleted = 0 ORDER BY module ASC, code ASC');
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $allPermissions[(int) $row['id']] = $row;
        }
    }

    $common = [];
    $onlyA = [];
    $onlyB = [];

    foreach ($allPermissions as $id => $perm) {
        $inA = isset($mapA[$id]);
        $inB = isset($mapB[$id]);

        if ($inA && $inB) {
            $common[] = $perm;
        } elseif ($inA) {
            $onlyA[] = $perm;
        } elseif ($inB) {
            $onlyB[] = $perm;
        }
    }

    return ['common' => $common, 'only_a' => $onlyA, 'only_b' => $onlyB];
}
