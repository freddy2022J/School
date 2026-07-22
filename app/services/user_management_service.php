<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/auth_helper.php';

function user_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'role_id' => (int) $row['role_id'],
        'role_name' => $row['role_name'] ?? null,
        'username' => (string) $row['username'],
        'email' => (string) $row['email'],
        'full_name' => (string) $row['full_name'],
        'phone' => $row['phone'],
        'is_active' => ((int) $row['is_active']) === 1,
        'force_password_change' => ((int) $row['force_password_change']) === 1,
        'last_login_at' => $row['last_login_at'],
        'created_at' => (string) $row['created_at'],
    ];
}

function get_users(mysqli $conn, array $filters, int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['u.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(u.full_name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'sss';
    }

    $roleId = (int) ($filters['role_id'] ?? 0);
    if ($roleId > 0) {
        $where[] = 'u.role_id = ?';
        $params[] = $roleId;
        $types .= 'i';
    }

    $status = (string) ($filters['status'] ?? '');
    if ($status === 'active') {
        $where[] = 'u.is_active = 1';
    } elseif ($status === 'inactive') {
        $where[] = 'u.is_active = 0';
    }

    $whereSql = implode(' AND ', $where);

    $countSql = "SELECT COUNT(*) AS cnt FROM users u WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT u.*, r.name AS role_name
                FROM users u
                JOIN roles r ON r.id = u.role_id
                WHERE $whereSql
                ORDER BY u.created_at DESC
                LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = user_row_to_array($row);
        }
    }
    mysqli_stmt_close($listStmt);

    return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => (int) ceil($total / $perPage),
    ];
}

function get_user_full(mysqli $conn, int $userId): ?array
{
    $sql = 'SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND u.is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Get user prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? user_row_to_array($row) : null;
}

function admin_update_user(mysqli $conn, int $actorUserId, int $targetUserId, array $input): array
{
    $before = get_user_full($conn, $targetUserId);
    if ($before === null) {
        return ['success' => false, 'message' => 'User not found.'];
    }

    $errors = [];
    $fullName = normalize_string((string) ($input['full_name'] ?? ''), 190);
    $email = normalize_string((string) ($input['email'] ?? ''), 190);
    $phone = normalize_string((string) ($input['phone'] ?? ''), 30);
    $roleId = (int) ($input['role_id'] ?? 0);

    if ($fullName === '') {
        $errors['full_name'] = 'Full name is required.';
    }
    if (!is_valid_email($email)) {
        $errors['email'] = 'Invalid email format.';
    }
    if (!validate_role_id($roleId)) {
        $errors['role_id'] = 'Invalid role selected.';
    }

    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    if ($targetUserId === $actorUserId && $roleId !== $before['role_id']) {
        return ['success' => false, 'message' => 'You cannot change your own role.'];
    }

    $checkSql = 'SELECT id FROM users WHERE email = ? AND id != ? AND is_deleted = 0 LIMIT 1';
    $checkStmt = mysqli_prepare($conn, $checkSql);
    mysqli_stmt_bind_param($checkStmt, 'si', $email, $targetUserId);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);

    if ($exists) {
        return ['success' => false, 'message' => 'That email is already in use.', 'errors' => ['email' => 'Already in use.']];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE users SET full_name = ?, email = ?, phone = ?, role_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'sssii', $fullName, $email, $phone, $roleId, $targetUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Admin update user failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update user.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'USER_UPDATE', 'users', $targetUserId, $before, [
        'full_name' => $fullName, 'email' => $email, 'phone' => $phone, 'role_id' => $roleId,
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update user.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'User updated.'];
}

function set_user_active(mysqli $conn, int $actorUserId, int $targetUserId, bool $active): array
{
    if ($targetUserId === $actorUserId && !$active) {
        return ['success' => false, 'message' => 'You cannot deactivate your own account.'];
    }

    $before = get_user_full($conn, $targetUserId);
    if ($before === null) {
        return ['success' => false, 'message' => 'User not found.'];
    }

    mysqli_begin_transaction($conn);

    $activeInt = $active ? 1 : 0;
    $sql = 'UPDATE users SET is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $activeInt, $targetUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update user status.'];
    }

    $action = $active ? 'USER_ACTIVATE' : 'USER_DEACTIVATE';
    $auditOk = insert_audit_log($conn, $actorUserId, $action, 'users', $targetUserId, ['is_active' => $before['is_active']], ['is_active' => $active]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update user status.'];
    }

    mysqli_commit($conn);

    if (!$active) {
        revoke_all_remember_tokens_for_user($conn, $targetUserId);
    }

    return ['success' => true, 'message' => $active ? 'User activated.' : 'User deactivated.'];
}

function admin_delete_user(mysqli $conn, int $actorUserId, int $targetUserId): array
{
    if ($targetUserId === $actorUserId) {
        return ['success' => false, 'message' => 'You cannot delete your own account.'];
    }

    $before = get_user_full($conn, $targetUserId);
    if ($before === null) {
        return ['success' => false, 'message' => 'User not found.'];
    }

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE users SET is_deleted = 1, is_active = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $targetUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete user.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'USER_DELETE', 'users', $targetUserId, $before, null);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to delete user.'];
    }

    mysqli_commit($conn);
    revoke_all_remember_tokens_for_user($conn, $targetUserId);

    return ['success' => true, 'message' => 'User deleted.'];
}

function admin_reset_password(mysqli $conn, int $actorUserId, int $targetUserId): array
{
    $target = get_user_full($conn, $targetUserId);
    if ($target === null) {
        return ['success' => false, 'message' => 'User not found.'];
    }

    // 4 random words from a fixed, pronounceable set + a random number:
    // easy for an admin to read aloud/type, still well over the strength floor.
    $tempPassword = ucfirst(strtolower(bin2hex(random_bytes(3)))) . '-' . random_int(1000, 9999) . '-Reset';

    $hashAlgo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $newHash = password_hash($tempPassword, $hashAlgo);

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE users SET password_hash = ?, force_password_change = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'si', $newHash, $targetUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to reset password.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'USER_CREDENTIALS_RESET', 'users', $targetUserId, null, ['reset_by_admin' => true]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to reset password.'];
    }

    mysqli_commit($conn);
    revoke_all_remember_tokens_for_user($conn, $targetUserId);

    return ['success' => true, 'message' => 'Password reset. Share this temporary password with the user securely.', 'data' => ['temp_password' => $tempPassword]];
}

function admin_unlock_account(mysqli $conn, int $actorUserId, int $targetUserId): array
{
    $target = get_user_full($conn, $targetUserId);
    if ($target === null) {
        return ['success' => false, 'message' => 'User not found.'];
    }

    $sql = 'DELETE FROM login_attempts WHERE username = ? OR username = ?';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ss', $target['username'], $target['email']);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to unlock account.'];
    }

    insert_audit_log($conn, $actorUserId, 'USER_UNLOCK', 'users', $targetUserId, null, ['unlocked_by_admin' => true]);

    return ['success' => true, 'message' => 'Account unlocked.'];
}

function get_user_activity(mysqli $conn, int $userId, int $limit = 30): array
{
    $limit = max(1, min(100, $limit));

    $sql = "(SELECT 'audit' AS source, action AS label, created_at, ip_address FROM audit_logs WHERE user_id = ?)
            UNION ALL
            (SELECT 'login' AS source, CONCAT('LOGIN_', IF(success = 1, 'SUCCESS', UPPER(COALESCE(failure_reason, 'FAILED')))) AS label, created_at, ip_address FROM login_logs WHERE user_id = ?)
            ORDER BY created_at DESC
            LIMIT $limit";
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Get user activity prepare failed: ' . mysqli_error($conn));
        return [];
    }

    mysqli_stmt_bind_param($stmt, 'ii', $userId, $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'source' => (string) $row['source'],
                'label' => (string) $row['label'],
                'created_at' => (string) $row['created_at'],
                'ip_address' => $row['ip_address'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}
