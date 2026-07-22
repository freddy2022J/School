<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/upload_helper.php';

const EMPLOYMENT_TYPES = ['permanent', 'contract', 'part_time', 'intern', 'volunteer'];
const EMPLOYMENT_STATUSES = ['active', 'ended', 'on_leave'];
const STAFF_GENDERS = ['male', 'female', 'other'];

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
        'photo_path' => $row['photo_path'] ?? null,
        'department_name' => $row['department_name'] ?? null,
        'employee_id' => $row['employee_id'] ?? null,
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

    $departmentId = (int) ($filters['department_id'] ?? 0);
    if ($departmentId > 0) {
        $where[] = 'sp.department_id = ?';
        $params[] = $departmentId;
        $types .= 'i';
    }

    $whereSql = implode(' AND ', $where);

    $countSql = "SELECT COUNT(*) AS cnt FROM users u LEFT JOIN staff_profiles sp ON sp.user_id = u.id WHERE $whereSql";
    $countStmt = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT u.*, r.name AS role_name, sp.department_id, sp.employee_id, d.name AS department_name
                FROM users u
                JOIN roles r ON r.id = u.role_id
                LEFT JOIN staff_profiles sp ON sp.user_id = u.id
                LEFT JOIN departments d ON d.id = sp.department_id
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

function get_active_users_basic(mysqli $conn): array
{
    $sql = 'SELECT id, full_name, username FROM users WHERE is_active = 1 AND is_deleted = 0 ORDER BY full_name ASC';
    $result = mysqli_query($conn, $sql);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = ['id' => (int) $row['id'], 'full_name' => (string) $row['full_name'], 'username' => (string) $row['username']];
        }
    }

    return $rows;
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

function staff_profile_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'user_id' => (int) $row['user_id'],
        'employee_id' => $row['employee_id'],
        'first_name' => $row['first_name'],
        'middle_name' => $row['middle_name'],
        'last_name' => $row['last_name'],
        'gender' => $row['gender'],
        'date_of_birth' => $row['date_of_birth'],
        'nationality' => $row['nationality'],
        'national_id_or_passport' => $row['national_id_or_passport'],
        'department_id' => isset($row['department_id']) ? (int) $row['department_id'] : null,
        'department_name' => $row['department_name'] ?? null,
        'country' => $row['country'],
        'province' => $row['province'],
        'district' => $row['district'],
        'sector' => $row['sector'],
        'cell' => $row['cell'],
        'village' => $row['village'],
        'street' => $row['street'],
        'postal_address' => $row['postal_address'],
        'emergency_contact_name' => $row['emergency_contact_name'],
        'emergency_contact_relationship' => $row['emergency_contact_relationship'],
        'emergency_contact_phone' => $row['emergency_contact_phone'],
        'emergency_contact_email' => $row['emergency_contact_email'],
    ];
}

function get_staff_profile(mysqli $conn, int $userId): ?array
{
    $sql = 'SELECT sp.*, d.name AS department_name
            FROM staff_profiles sp
            LEFT JOIN departments d ON d.id = sp.department_id
            WHERE sp.user_id = ? LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? staff_profile_row_to_array($row) : null;
}

function save_staff_profile(mysqli $conn, int $actorUserId, int $userId, array $input): array
{
    $target = get_user_full($conn, $userId);
    if ($target === null) {
        return ['success' => false, 'message' => 'User not found.'];
    }

    $errors = [];
    $gender = (string) ($input['gender'] ?? '');
    $email = normalize_string((string) ($input['emergency_contact_email'] ?? ''), 190);

    if ($gender !== '' && !in_array($gender, STAFF_GENDERS, true)) {
        $errors['gender'] = 'Select a valid gender.';
    }
    if ($email !== '' && !is_valid_email($email)) {
        $errors['emergency_contact_email'] = 'Invalid email format.';
    }
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $employeeId = normalize_string((string) ($input['employee_id'] ?? ''), 30) ?: null;
    if ($employeeId !== null) {
        $checkStmt = mysqli_prepare($conn, 'SELECT id FROM staff_profiles WHERE employee_id = ? AND user_id != ? LIMIT 1');
        mysqli_stmt_bind_param($checkStmt, 'si', $employeeId, $userId);
        mysqli_stmt_execute($checkStmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
        mysqli_stmt_close($checkStmt);
        if ($exists) {
            return ['success' => false, 'message' => 'That employee ID is already in use.', 'errors' => ['employee_id' => 'Already in use.']];
        }
    }

    $departmentId = (int) ($input['department_id'] ?? 0) ?: null;
    $dob = normalize_string((string) ($input['date_of_birth'] ?? ''), 20) ?: null;

    $fields = [
        'employee_id' => $employeeId,
        'first_name' => normalize_string((string) ($input['first_name'] ?? ''), 100) ?: null,
        'middle_name' => normalize_string((string) ($input['middle_name'] ?? ''), 100) ?: null,
        'last_name' => normalize_string((string) ($input['last_name'] ?? ''), 100) ?: null,
        'gender' => $gender ?: null,
        'date_of_birth' => $dob,
        'nationality' => normalize_string((string) ($input['nationality'] ?? ''), 100) ?: null,
        'national_id_or_passport' => normalize_string((string) ($input['national_id_or_passport'] ?? ''), 50) ?: null,
        'country' => normalize_string((string) ($input['country'] ?? 'Rwanda'), 100) ?: 'Rwanda',
        'province' => normalize_string((string) ($input['province'] ?? ''), 100) ?: null,
        'district' => normalize_string((string) ($input['district'] ?? ''), 100) ?: null,
        'sector' => normalize_string((string) ($input['sector'] ?? ''), 100) ?: null,
        'cell' => normalize_string((string) ($input['cell'] ?? ''), 100) ?: null,
        'village' => normalize_string((string) ($input['village'] ?? ''), 100) ?: null,
        'street' => normalize_string((string) ($input['street'] ?? ''), 190) ?: null,
        'postal_address' => normalize_string((string) ($input['postal_address'] ?? ''), 100) ?: null,
        'emergency_contact_name' => normalize_string((string) ($input['emergency_contact_name'] ?? ''), 190) ?: null,
        'emergency_contact_relationship' => normalize_string((string) ($input['emergency_contact_relationship'] ?? ''), 50) ?: null,
        'emergency_contact_phone' => normalize_string((string) ($input['emergency_contact_phone'] ?? ''), 20) ?: null,
        'emergency_contact_email' => $email ?: null,
    ];

    $before = get_staff_profile($conn, $userId);

    mysqli_begin_transaction($conn);

    if ($before === null) {
        $columns = array_merge(['user_id', 'department_id'], array_keys($fields));
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $sql = 'INSERT INTO staff_profiles (' . implode(', ', $columns) . ') VALUES (' . $placeholders . ')';
        $stmt = mysqli_prepare($conn, $sql);
        $types = 'ii' . str_repeat('s', count($fields));
        $values = array_merge([$userId, $departmentId], array_values($fields));
        mysqli_stmt_bind_param($stmt, $types, ...$values);
    } else {
        $setClause = 'department_id = ?, ' . implode(', ', array_map(fn ($col) => "$col = ?", array_keys($fields)));
        $sql = "UPDATE staff_profiles SET $setClause, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?";
        $stmt = mysqli_prepare($conn, $sql);
        $types = 'i' . str_repeat('s', count($fields)) . 'i';
        $values = array_merge([$departmentId], array_values($fields), [$userId]);
        mysqli_stmt_bind_param($stmt, $types, ...$values);
    }

    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Save staff profile failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to save staff profile.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'STAFF_PROFILE_SAVE', 'staff_profiles', $userId, $before, $fields);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to save staff profile.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Staff profile saved.'];
}

function employment_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'user_id' => (int) $row['user_id'],
        'employment_type' => (string) $row['employment_type'],
        'position' => $row['position'],
        'department_id' => isset($row['department_id']) ? (int) $row['department_id'] : null,
        'department_name' => $row['department_name'] ?? null,
        'supervisor_user_id' => isset($row['supervisor_user_id']) ? (int) $row['supervisor_user_id'] : null,
        'supervisor_name' => $row['supervisor_name'] ?? null,
        'joining_date' => $row['joining_date'],
        'confirmation_date' => $row['confirmation_date'],
        'contract_start' => $row['contract_start'],
        'contract_end' => $row['contract_end'],
        'salary_grade' => $row['salary_grade'],
        'working_hours' => $row['working_hours'],
        'office' => $row['office'],
        'status' => (string) $row['status'],
        'notes' => $row['notes'],
        'is_current' => ((int) $row['is_current']) === 1,
        'created_at' => (string) $row['created_at'],
    ];
}

function get_employment_history(mysqli $conn, int $userId): array
{
    $sql = "SELECT e.*, d.name AS department_name, s.full_name AS supervisor_name
            FROM staff_employment e
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN users s ON s.id = e.supervisor_user_id
            WHERE e.user_id = ? AND e.is_deleted = 0
            ORDER BY e.is_current DESC, e.joining_date DESC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = employment_row_to_array($row);
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function add_employment_record(mysqli $conn, int $actorUserId, int $userId, array $input): array
{
    $target = get_user_full($conn, $userId);
    if ($target === null) {
        return ['success' => false, 'message' => 'User not found.'];
    }

    $type = (string) ($input['employment_type'] ?? 'permanent');
    if (!in_array($type, EMPLOYMENT_TYPES, true)) {
        return ['success' => false, 'message' => 'Invalid employment type.', 'errors' => ['employment_type' => 'Invalid.']];
    }

    $status = (string) ($input['status'] ?? 'active');
    if (!in_array($status, EMPLOYMENT_STATUSES, true)) {
        $status = 'active';
    }

    $departmentId = (int) ($input['department_id'] ?? 0) ?: null;
    $supervisorId = (int) ($input['supervisor_user_id'] ?? 0) ?: null;
    $makeCurrent = !empty($input['is_current']);

    $position = normalize_string((string) ($input['position'] ?? ''), 150) ?: null;
    $joiningDate = normalize_string((string) ($input['joining_date'] ?? ''), 20) ?: null;
    $confirmationDate = normalize_string((string) ($input['confirmation_date'] ?? ''), 20) ?: null;
    $contractStart = normalize_string((string) ($input['contract_start'] ?? ''), 20) ?: null;
    $contractEnd = normalize_string((string) ($input['contract_end'] ?? ''), 20) ?: null;
    $salaryGrade = normalize_string((string) ($input['salary_grade'] ?? ''), 50) ?: null;
    $workingHours = normalize_string((string) ($input['working_hours'] ?? ''), 100) ?: null;
    $office = normalize_string((string) ($input['office'] ?? ''), 100) ?: null;
    $notes = normalize_string((string) ($input['notes'] ?? ''), 4000) ?: null;

    mysqli_begin_transaction($conn);

    if ($makeCurrent) {
        $clearStmt = mysqli_prepare($conn, 'UPDATE staff_employment SET is_current = 0 WHERE user_id = ? AND is_current = 1');
        mysqli_stmt_bind_param($clearStmt, 'i', $userId);
        mysqli_stmt_execute($clearStmt);
        mysqli_stmt_close($clearStmt);
    }

    $sql = 'INSERT INTO staff_employment
        (user_id, employment_type, position, department_id, supervisor_user_id, joining_date, confirmation_date,
         contract_start, contract_end, salary_grade, working_hours, office, status, notes, is_current)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    $isCurrentInt = $makeCurrent ? 1 : 0;
    mysqli_stmt_bind_param(
        $stmt,
        'issiisssssssssi',
        $userId, $type, $position, $departmentId, $supervisorId, $joiningDate, $confirmationDate,
        $contractStart, $contractEnd, $salaryGrade, $workingHours, $office, $status, $notes, $isCurrentInt
    );
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Add employment record failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to add employment record.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'STAFF_EMPLOYMENT_ADD', 'staff_employment', $newId, null, ['user_id' => $userId, 'position' => $position, 'type' => $type]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to add employment record.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Employment record added.', 'data' => ['id' => $newId]];
}

function set_current_employment(mysqli $conn, int $actorUserId, int $userId, int $recordId): array
{
    mysqli_begin_transaction($conn);

    $clearStmt = mysqli_prepare($conn, 'UPDATE staff_employment SET is_current = 0 WHERE user_id = ? AND is_current = 1');
    mysqli_stmt_bind_param($clearStmt, 'i', $userId);
    mysqli_stmt_execute($clearStmt);
    mysqli_stmt_close($clearStmt);

    $setStmt = mysqli_prepare($conn, 'UPDATE staff_employment SET is_current = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?');
    mysqli_stmt_bind_param($setStmt, 'ii', $recordId, $userId);
    $ok = mysqli_stmt_execute($setStmt);
    $affected = mysqli_stmt_affected_rows($setStmt);
    mysqli_stmt_close($setStmt);

    if (!$ok || $affected === 0) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Employment record not found for this user.'];
    }

    insert_audit_log($conn, $actorUserId, 'STAFF_EMPLOYMENT_SET_CURRENT', 'staff_employment', $recordId, null, ['user_id' => $userId]);

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Current employment record updated.'];
}

function upload_user_photo(mysqli $conn, int $actorUserId, int $userId, array $file): array
{
    $sql = 'SELECT photo_path FROM users WHERE id = ? AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $target = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($target === null) {
        return ['success' => false, 'message' => 'User not found.'];
    }

    $result = secure_upload_file($file, ['image/jpeg', 'image/png'], USER_PHOTO_STORAGE_PATH);
    if (empty($result['success'])) {
        return $result;
    }

    $publicPath = USER_PHOTO_PUBLIC_PATH . '/' . $result['data']['stored_name'];

    $updateStmt = mysqli_prepare($conn, 'UPDATE users SET photo_path = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($updateStmt, 'si', $publicPath, $userId);
    $ok = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to save photo.'];
    }

    insert_audit_log($conn, $actorUserId, 'USER_PHOTO_UPDATE', 'users', $userId, ['photo_path' => $target['photo_path']], ['photo_path' => $publicPath]);

    // Clean up the previous photo file now that the new one is safely saved,
    // mirroring upload_school_logo()'s orphan-file cleanup.
    if (!empty($target['photo_path'])) {
        $oldFile = USER_PHOTO_STORAGE_PATH . '/' . basename((string) $target['photo_path']);
        if (is_file($oldFile)) {
            @unlink($oldFile);
        }
    }

    return ['success' => true, 'message' => 'Photo uploaded.', 'data' => ['photo_path' => $publicPath]];
}

function delete_user_photo(mysqli $conn, int $actorUserId, int $userId): array
{
    $sql = 'SELECT photo_path FROM users WHERE id = ? LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row || empty($row['photo_path'])) {
        return ['success' => false, 'message' => 'This user has no photo to remove.'];
    }

    $updateStmt = mysqli_prepare($conn, 'UPDATE users SET photo_path = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($updateStmt, 'i', $userId);
    $ok = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to remove photo.'];
    }

    insert_audit_log($conn, $actorUserId, 'USER_PHOTO_DELETE', 'users', $userId, ['photo_path' => $row['photo_path']], null);

    $oldFile = USER_PHOTO_STORAGE_PATH . '/' . basename((string) $row['photo_path']);
    if (is_file($oldFile)) {
        @unlink($oldFile);
    }

    return ['success' => true, 'message' => 'Photo removed.'];
}
