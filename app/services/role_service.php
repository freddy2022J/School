<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

const ROLE_COLORS = ['slate', 'blue', 'teal', 'amber', 'red', 'green', 'violet'];

const ROLE_ICONS = [
    'shield' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 4.5 6.5V11c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6.5L12 3.5Z"/>',
    'star' => '<path stroke-linecap="round" stroke-linejoin="round" d="m12 3 2.6 5.6 6 .7-4.5 4.1 1.2 6-5.3-3-5.3 3 1.2-6-4.5-4.1 6-.7L12 3Z"/>',
    'briefcase' => '<rect x="3.5" y="7.5" width="17" height="11.5" rx="1.5"/><path stroke-linecap="round" d="M8.5 7.5V6a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v1.5"/>',
    'book' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4.5 5.5a2 2 0 0 1 2-1.5H12v15H6.5a2 2 0 0 0-2 1.5V5.5Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 5.5a2 2 0 0 0-2-1.5H12v15h5.5a2 2 0 0 1 2 1.5V5.5Z"/>',
    'currency' => '<circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M12 7.5v9M14.5 9.7c0-1-1-1.7-2.5-1.7s-2.5.8-2.5 1.9c0 2.6 5 1.3 5 3.9 0 1.1-1.1 1.9-2.5 1.9s-2.5-.7-2.5-1.7"/>',
    'wrench' => '<path stroke-linecap="round" stroke-linejoin="round" d="M14.7 6.3a4 4 0 0 0-5.4 4.9L4 16.5 7.5 20l5.3-5.3a4 4 0 0 0 4.9-5.4l-2.8 2.8-2-2 2.8-2.8Z"/>',
    'building' => '<rect x="5" y="3.5" width="10" height="17" rx="1"/><path stroke-linecap="round" d="M8 7h.01M12 7h.01M8 10.5h.01M12 10.5h.01M8 14h.01M12 14h.01"/><path stroke-linecap="round" d="M15 20v-5h4v5"/>',
    'graduation' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3 1 9l11 6 9-4.9V17h2V9L12 3Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M5 10.5V16c0 1.7 3.13 3 7 3s7-1.3 7-3v-5.5"/>',
];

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
        'color' => (string) ($row['color'] ?? 'slate'),
        'icon' => $row['icon'] ?? null,
        'priority' => (int) ($row['priority'] ?? 0),
        'notes' => $row['notes'] ?? null,
        'is_active' => ((int) $row['is_active']) === 1,
        'is_system' => ((int) $row['is_system']) === 1,
        'user_count' => isset($row['user_count']) ? (int) $row['user_count'] : null,
        'permission_count' => isset($row['permission_count']) ? (int) $row['permission_count'] : null,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_role_permission_stats(mysqli $conn): array
{
    $stats = [
        'total_roles' => 0,
        'system_roles' => 0,
        'custom_roles' => 0,
        'active_permissions' => 0,
        'users_with_overrides' => 0,
        'most_used_role' => null,
    ];

    $rolesResult = mysqli_query($conn, 'SELECT SUM(is_system = 1) AS sys, SUM(is_system = 0) AS custom FROM roles WHERE is_deleted = 0');
    if ($rolesResult) {
        $row = mysqli_fetch_assoc($rolesResult);
        $stats['system_roles'] = (int) ($row['sys'] ?? 0);
        $stats['custom_roles'] = (int) ($row['custom'] ?? 0);
        $stats['total_roles'] = $stats['system_roles'] + $stats['custom_roles'];
    }

    $permsResult = mysqli_query($conn, 'SELECT COUNT(*) AS cnt FROM permissions WHERE is_deleted = 0');
    if ($permsResult) {
        $stats['active_permissions'] = (int) (mysqli_fetch_assoc($permsResult)['cnt'] ?? 0);
    }

    $overridesResult = mysqli_query($conn, "SELECT COUNT(DISTINCT user_id) AS cnt FROM user_permissions WHERE is_deleted = 0 AND (expires_at IS NULL OR expires_at > NOW())");
    if ($overridesResult) {
        $stats['users_with_overrides'] = (int) (mysqli_fetch_assoc($overridesResult)['cnt'] ?? 0);
    }

    $mostUsedResult = mysqli_query($conn, "SELECT r.name, COUNT(u.id) AS cnt
        FROM roles r JOIN users u ON u.role_id = r.id AND u.is_deleted = 0
        WHERE r.is_deleted = 0 GROUP BY r.id, r.name ORDER BY cnt DESC LIMIT 1");
    if ($mostUsedResult) {
        $row = mysqli_fetch_assoc($mostUsedResult);
        if ($row) {
            $stats['most_used_role'] = ['name' => (string) $row['name'], 'count' => (int) $row['cnt']];
        }
    }

    return $stats;
}

function get_recent_permission_changes(mysqli $conn, int $limit = 10): array
{
    $limit = max(1, min(50, $limit));
    $actions = "'ROLE_CREATE','ROLE_UPDATE','ROLE_DELETE','ROLE_DUPLICATE','PERMISSION_CREATE','PERMISSION_UPDATE','PERMISSION_DELETE','ROLE_PERMISSION_GRANT','ROLE_PERMISSION_REVOKE','USER_PERMISSION_OVERRIDE_SET','USER_PERMISSION_OVERRIDE_REMOVE'";

    $sql = "SELECT al.action, al.created_at, u.full_name
            FROM audit_logs al
            LEFT JOIN users u ON u.id = al.user_id
            WHERE al.action IN ($actions)
            ORDER BY al.id DESC
            LIMIT $limit";
    $result = mysqli_query($conn, $sql);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'actor' => $row['full_name'] ?? 'System',
                'action' => (string) $row['action'],
                'created_at' => (string) $row['created_at'],
            ];
        }
    }

    return $rows;
}

function get_roles(mysqli $conn): array
{
    $sql = "SELECT r.*,
                (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id AND u.is_deleted = 0) AS user_count,
                (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id AND rp.is_deleted = 0 AND rp.is_allowed = 1) AS permission_count
            FROM roles r
            WHERE r.is_deleted = 0
            ORDER BY r.priority DESC, r.name ASC";
    $result = mysqli_query($conn, $sql);
    $rows = [];

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = role_row_to_array($row);
        }
    }

    return $rows;
}

function get_role_assigned_users(mysqli $conn, int $roleId): array
{
    $sql = 'SELECT id, full_name, username, email, is_active FROM users WHERE role_id = ? AND is_deleted = 0 ORDER BY full_name ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $roleId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'id' => (int) $row['id'],
                'full_name' => (string) $row['full_name'],
                'username' => (string) $row['username'],
                'email' => (string) $row['email'],
                'is_active' => ((int) $row['is_active']) === 1,
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_role_activity(mysqli $conn, int $roleId, int $limit = 20): array
{
    $limit = max(1, min(100, $limit));

    $sql = "SELECT al.action, al.old_value, al.new_value, al.created_at, u.full_name
            FROM audit_logs al
            LEFT JOIN users u ON u.id = al.user_id
            WHERE (al.table_affected = 'roles' AND al.record_id = ?)
               OR (al.table_affected = 'role_permissions' AND al.record_id = ?)
            ORDER BY al.id DESC
            LIMIT $limit";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $roleId, $roleId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'actor' => $row['full_name'] ?? 'System',
                'action' => (string) $row['action'],
                'created_at' => (string) $row['created_at'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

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

function create_role(mysqli $conn, int $actorUserId, string $name, ?string $description, string $color = 'slate', ?string $icon = null, int $priority = 0, ?string $notes = null): array
{
    $name = normalize_string($name, 100);
    $description = normalize_string((string) $description, 255);
    $icon = normalize_string((string) $icon, 50);
    $notes = normalize_string((string) $notes, 2000);

    if ($name === '') {
        return ['success' => false, 'message' => 'Role name is required.', 'errors' => ['name' => 'Required.']];
    }
    if (!in_array($color, ROLE_COLORS, true)) {
        $color = 'slate';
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
    $iconValue = $icon === '' ? null : $icon;
    $notesValue = $notes === '' ? null : $notes;

    mysqli_begin_transaction($conn);

    $sql = 'INSERT INTO roles (name, code, description, color, icon, priority, notes, is_system) VALUES (?, ?, ?, ?, ?, ?, ?, 0)';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sssssis', $name, $code, $descValue, $color, $iconValue, $priority, $notesValue);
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

function update_role(mysqli $conn, int $actorUserId, int $roleId, string $name, ?string $description, string $color = 'slate', ?string $icon = null, int $priority = 0, ?string $notes = null): array
{
    $before = get_role($conn, $roleId);
    if ($before === null) {
        return ['success' => false, 'message' => 'Role not found.'];
    }

    $name = normalize_string($name, 100);
    $description = normalize_string((string) $description, 255);
    $icon = normalize_string((string) $icon, 50);
    $notes = normalize_string((string) $notes, 2000);

    if ($name === '') {
        return ['success' => false, 'message' => 'Role name is required.', 'errors' => ['name' => 'Required.']];
    }
    if (!in_array($color, ROLE_COLORS, true)) {
        $color = 'slate';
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
    $iconValue = $icon === '' ? null : $icon;
    $notesValue = $notes === '' ? null : $notes;

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE roles SET name = ?, description = ?, color = ?, icon = ?, priority = ?, notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssssisi', $name, $descValue, $color, $iconValue, $priority, $notesValue, $roleId);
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

    $created = create_role($conn, $actorUserId, $newName, $source['description'], $source['color'], $source['icon'], 0, $source['notes']);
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
