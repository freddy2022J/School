<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/auth_helper.php';

// Student/Parent portal accounts reuse the existing login system
// (auth_helper.php's session login, password reset, remember-me, etc.)
// entirely -- a portal account is just a normal `users` row (role
// student/parent) linked back via students.user_id / parents.user_id.
// There is no separate authentication mechanism here.

function get_role_id_by_code(mysqli $conn, string $code): ?int
{
    $stmt = mysqli_prepare($conn, 'SELECT id FROM roles WHERE code = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 's', $code);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? (int) $row['id'] : null;
}

function generate_portal_username(mysqli $conn, string $base): string
{
    $base = strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $base));
    $base = $base !== '' ? $base : ('user' . random_token(3));
    $candidate = $base;
    $suffix = 0;

    while (true) {
        $stmt = mysqli_prepare($conn, 'SELECT id FROM users WHERE username = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 's', $candidate);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$exists) {
            return $candidate;
        }

        $suffix++;
        $candidate = $base . $suffix;
    }
}

// Human-typeable temp password that still satisfies
// validate_password_strength() (10+ chars, upper/lower/number) -- one char
// from each required category is seeded first, then shuffled, so strength
// is guaranteed rather than merely likely.
function generate_temp_password(): string
{
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower = 'abcdefghijkmnpqrstuvwxyz';
    $digits = '23456789';
    $all = $upper . $lower . $digits;

    $chars = [
        $upper[random_int(0, strlen($upper) - 1)],
        $lower[random_int(0, strlen($lower) - 1)],
        $digits[random_int(0, strlen($digits) - 1)],
    ];
    for ($i = count($chars); $i < 10; $i++) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }
    shuffle($chars);

    return implode('', $chars);
}

// Resolves the student record linked to a logged-in student's own account
// (students.user_id), so pages can never trust a request parameter for
// "which student am I" -- only ever the session's own user id.
function get_portal_student_id_for_user(mysqli $conn, int $userId): ?int
{
    $stmt = mysqli_prepare($conn, 'SELECT id FROM students WHERE user_id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? (int) $row['id'] : null;
}

// Every student linked to a logged-in parent's own account (parents.user_id
// -> student_parent_relationships), for the parent portal's child picker.
function get_portal_children_for_user(mysqli $conn, int $userId): array
{
    $stmt = mysqli_prepare($conn, "SELECT s.id AS student_id, CONCAT_WS(' ', s.first_name, s.last_name) AS full_name, s.admission_number, s.photo_path
            FROM parents p
            JOIN student_parent_relationships r ON r.parent_id = p.id AND r.is_deleted = 0
            JOIN students s ON s.id = r.student_id AND s.is_deleted = 0
            WHERE p.user_id = ? AND p.is_deleted = 0
            ORDER BY s.first_name ASC");
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'student_id' => (int) $row['student_id'],
                'full_name' => (string) $row['full_name'],
                'admission_number' => $row['admission_number'],
                'photo_path' => $row['photo_path'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

// Ownership gate for report card preview/print: true only if $userId's own
// portal account is this exact student, or is a parent with this exact
// student linked. Used so a portal account (marks.portal.view only, no
// staff report_cards.preview/print permission) can still open their own or
// their linked child's report card, and nothing else.
function portal_user_can_view_student(mysqli $conn, int $userId, int $studentId): bool
{
    if (get_portal_student_id_for_user($conn, $userId) === $studentId) {
        return true;
    }

    foreach (get_portal_children_for_user($conn, $userId) as $child) {
        if ($child['student_id'] === $studentId) {
            return true;
        }
    }

    return false;
}

function get_portal_account_for_user_id(mysqli $conn, ?int $userId): ?array
{
    if ($userId === null || $userId <= 0) {
        return null;
    }

    $stmt = mysqli_prepare($conn, 'SELECT id, username, is_active, last_login_at, force_password_change FROM users WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ?: null;
}

function create_or_get_student_portal_account(mysqli $conn, int $actorUserId, int $studentId): array
{
    $stmt = mysqli_prepare($conn, 'SELECT id, user_id, student_code, admission_number, first_name, last_name FROM students WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $studentId);
    mysqli_stmt_execute($stmt);
    $student = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$student) {
        return ['success' => false, 'message' => 'Student not found.'];
    }

    if (!empty($student['user_id'])) {
        return ['success' => false, 'message' => 'This student already has a portal login. Use reset instead.'];
    }

    $roleId = get_role_id_by_code($conn, 'student');
    if ($roleId === null) {
        return ['success' => false, 'message' => 'Student role is not configured.'];
    }

    $username = generate_portal_username($conn, (string) ($student['admission_number'] ?: $student['student_code']));
    $tempPassword = generate_temp_password();
    $fullName = trim($student['first_name'] . ' ' . $student['last_name']);
    // Students have no real email on file -- a unique placeholder keeps the
    // users.email UNIQUE constraint satisfied; it is never used to send mail.
    $email = $username . '.student@portal.local';

    $hashAlgo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $passwordHash = password_hash($tempPassword, $hashAlgo);

    mysqli_begin_transaction($conn);

    $insertStmt = mysqli_prepare($conn, 'INSERT INTO users (role_id, username, email, password_hash, full_name, is_active, force_password_change) VALUES (?, ?, ?, ?, ?, 1, 1)');
    mysqli_stmt_bind_param($insertStmt, 'issss', $roleId, $username, $email, $passwordHash, $fullName);
    $ok = mysqli_stmt_execute($insertStmt);
    $newUserId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($insertStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create student portal user failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create portal login.'];
    }

    $linkStmt = mysqli_prepare($conn, 'UPDATE students SET user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($linkStmt, 'ii', $newUserId, $studentId);
    $linkOk = mysqli_stmt_execute($linkStmt);
    mysqli_stmt_close($linkStmt);

    if (!$linkOk) {
        mysqli_rollback($conn);
        log_app_error('Link student portal user failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to link portal login.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'STUDENT_PORTAL_ACCOUNT_CREATE', 'students', $studentId, null, ['user_id' => $newUserId, 'username' => $username]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create portal login.'];
    }

    mysqli_commit($conn);

    return ['success' => true, 'message' => 'Portal login created.', 'data' => ['user_id' => $newUserId, 'username' => $username, 'temp_password' => $tempPassword]];
}

function create_or_get_parent_portal_account(mysqli $conn, int $actorUserId, int $parentId): array
{
    $stmt = mysqli_prepare($conn, 'SELECT id, user_id, full_name, phone, email FROM parents WHERE id = ? AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $parentId);
    mysqli_stmt_execute($stmt);
    $parent = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$parent) {
        return ['success' => false, 'message' => 'Parent not found.'];
    }

    if (!empty($parent['user_id'])) {
        return ['success' => false, 'message' => 'This parent already has a portal login. Use reset instead.'];
    }

    $roleId = get_role_id_by_code($conn, 'parent');
    if ($roleId === null) {
        return ['success' => false, 'message' => 'Parent role is not configured.'];
    }

    $usernameBase = trim((string) $parent['phone']) !== '' ? (string) $parent['phone'] : (string) $parent['full_name'];
    $username = generate_portal_username($conn, $usernameBase);
    $tempPassword = generate_temp_password();
    $fullName = (string) $parent['full_name'];
    $phone = $parent['phone'];

    $email = trim((string) $parent['email']) !== '' && is_valid_email((string) $parent['email'])
        ? (string) $parent['email']
        : $username . '.parent@portal.local';

    // The parent's real email may already belong to another users row (e.g.
    // they separately hold a staff account) -- fall back to a placeholder
    // rather than fail the whole action on a UNIQUE collision.
    $checkStmt = mysqli_prepare($conn, 'SELECT id FROM users WHERE email = ? LIMIT 1');
    mysqli_stmt_bind_param($checkStmt, 's', $email);
    mysqli_stmt_execute($checkStmt);
    $emailTaken = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);
    if ($emailTaken) {
        $email = $username . '.parent@portal.local';
    }

    $hashAlgo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $passwordHash = password_hash($tempPassword, $hashAlgo);

    mysqli_begin_transaction($conn);

    $insertStmt = mysqli_prepare($conn, 'INSERT INTO users (role_id, username, email, password_hash, full_name, phone, is_active, force_password_change) VALUES (?, ?, ?, ?, ?, ?, 1, 1)');
    mysqli_stmt_bind_param($insertStmt, 'isssss', $roleId, $username, $email, $passwordHash, $fullName, $phone);
    $ok = mysqli_stmt_execute($insertStmt);
    $newUserId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($insertStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create parent portal user failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create portal login.'];
    }

    $linkStmt = mysqli_prepare($conn, 'UPDATE parents SET user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($linkStmt, 'ii', $newUserId, $parentId);
    $linkOk = mysqli_stmt_execute($linkStmt);
    mysqli_stmt_close($linkStmt);

    if (!$linkOk) {
        mysqli_rollback($conn);
        log_app_error('Link parent portal user failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to link portal login.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'PARENT_PORTAL_ACCOUNT_CREATE', 'parents', $parentId, null, ['user_id' => $newUserId, 'username' => $username]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create portal login.'];
    }

    mysqli_commit($conn);

    return ['success' => true, 'message' => 'Portal login created.', 'data' => ['user_id' => $newUserId, 'username' => $username, 'temp_password' => $tempPassword]];
}

function reset_portal_account_password(mysqli $conn, int $actorUserId, int $userId): array
{
    $tempPassword = generate_temp_password();
    $hashAlgo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $passwordHash = password_hash($tempPassword, $hashAlgo);

    $stmt = mysqli_prepare($conn, 'UPDATE users SET password_hash = ?, force_password_change = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND is_deleted = 0');
    mysqli_stmt_bind_param($stmt, 'si', $passwordHash, $userId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to reset password.'];
    }

    revoke_all_remember_tokens_for_user($conn, $userId);
    insert_audit_log($conn, $actorUserId, 'PORTAL_ACCOUNT_PASSWORD_RESET', 'users', $userId, null, ['reset' => true]);

    return ['success' => true, 'message' => 'Password reset.', 'data' => ['temp_password' => $tempPassword]];
}

function set_portal_account_active(mysqli $conn, int $actorUserId, int $userId, bool $active): array
{
    $activeInt = $active ? 1 : 0;
    $stmt = mysqli_prepare($conn, 'UPDATE users SET is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'ii', $activeInt, $userId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to update portal login.'];
    }

    if (!$active) {
        revoke_all_remember_tokens_for_user($conn, $userId);
    }

    insert_audit_log($conn, $actorUserId, $active ? 'PORTAL_ACCOUNT_REACTIVATED' : 'PORTAL_ACCOUNT_REVOKED', 'users', $userId, null, ['is_active' => $active]);

    return ['success' => true, 'message' => $active ? 'Portal login reactivated.' : 'Portal login revoked.'];
}
