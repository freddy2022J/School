<?php
declare(strict_types=1);

require_once __DIR__ . '/security_helper.php';
require_once __DIR__ . '/validation_helper.php';
require_once __DIR__ . '/activity_helper.php';

function current_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

function get_current_user_basic(mysqli $conn, int $userId): ?array
{
    $sql = 'SELECT id, role_id, username, email, full_name, phone, last_login_at, force_password_change FROM users WHERE id = ? AND is_active = 1 AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Current user lookup prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    return $row ?: null;
}

function get_active_roles(mysqli $conn): array
{
    $sql = 'SELECT id, name, code FROM roles WHERE is_active = 1 AND is_deleted = 0 ORDER BY name ASC';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Roles prepare failed: ' . mysqli_error($conn));
        return [];
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $roles = [];

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $roles[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'code' => (string) $row['code'],
            ];
        }
    }

    mysqli_stmt_close($stmt);
    return $roles;
}

function has_any_user_account(mysqli $conn): bool
{
    $sql = 'SELECT id FROM users WHERE is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('User existence prepare failed: ' . mysqli_error($conn));
        return true;
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    return $row !== null;
}

function find_user_by_identifier(mysqli $conn, string $identifier): ?array
{
    $sql = 'SELECT id, role_id, username, email, password_hash, full_name, is_active, is_deleted, force_password_change FROM users WHERE (username = ? OR email = ?) LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Find user prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'ss', $identifier, $identifier);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    mysqli_stmt_close($stmt);
    return $row ?: null;
}

function get_login_attempt_row(mysqli $conn, string $username, string $ip): ?array
{
    $sql = 'SELECT id, attempt_count, locked_until FROM login_attempts WHERE username = ? AND ip_address = ? LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Login attempts prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'ss', $username, $ip);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    mysqli_stmt_close($stmt);
    return $row ?: null;
}

function is_login_locked(mysqli $conn, string $username, string $ip): bool
{
    $row = get_login_attempt_row($conn, $username, $ip);
    if (!$row || empty($row['locked_until'])) {
        return false;
    }

    return strtotime((string) $row['locked_until']) > time();
}

function register_failed_login_attempt(mysqli $conn, string $username, string $ip): void
{
    $existing = get_login_attempt_row($conn, $username, $ip);
    $now = date('Y-m-d H:i:s');

    if ($existing === null) {
        $count = 1;
        $lockedUntil = null;
        $sql = 'INSERT INTO login_attempts (username, ip_address, attempt_count, last_attempt_at, locked_until) VALUES (?, ?, ?, ?, ?)';
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            log_app_error('Insert login attempt prepare failed: ' . mysqli_error($conn));
            return;
        }

        mysqli_stmt_bind_param($stmt, 'ssiss', $username, $ip, $count, $now, $lockedUntil);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return;
    }

    $nextCount = ((int) $existing['attempt_count']) + 1;
    $lockedUntil = null;
    $security = get_security_settings($conn);

    if ($nextCount >= $security['login_max_attempts']) {
        $lockedUntil = date('Y-m-d H:i:s', time() + ($security['login_lockout_minutes'] * 60));
    }

    $sql = 'UPDATE login_attempts SET attempt_count = ?, last_attempt_at = ?, locked_until = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Update login attempt prepare failed: ' . mysqli_error($conn));
        return;
    }

    $id = (int) $existing['id'];
    mysqli_stmt_bind_param($stmt, 'issi', $nextCount, $now, $lockedUntil, $id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function clear_login_attempts(mysqli $conn, string $username, string $ip): void
{
    $sql = 'DELETE FROM login_attempts WHERE username = ? AND ip_address = ?';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Clear attempts prepare failed: ' . mysqli_error($conn));
        return;
    }

    mysqli_stmt_bind_param($stmt, 'ss', $username, $ip);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function create_api_token(mysqli $conn, int $userId, int $hours = API_TOKEN_EXPIRY_HOURS): ?string
{
    $plain = random_token(48);
    $hash = hash('sha256', $plain);
    $expires = date('Y-m-d H:i:s', time() + ($hours * 3600));

    $sql = 'INSERT INTO api_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Create token prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'iss', $userId, $hash, $expires);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return null;
    }

    return $plain;
}

function validate_api_bearer_token(mysqli $conn, string $token): ?int
{
    $hash = hash('sha256', $token);

    $sql = 'SELECT user_id FROM api_tokens WHERE token_hash = ? AND revoked_at IS NULL AND is_deleted = 0 AND expires_at > NOW() LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Validate token prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 's', $hash);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    if (!$row) {
        return null;
    }

    $touchSql = 'UPDATE api_tokens SET last_used_at = NOW(), updated_at = CURRENT_TIMESTAMP WHERE token_hash = ?';
    $touchStmt = mysqli_prepare($conn, $touchSql);
    if ($touchStmt) {
        mysqli_stmt_bind_param($touchStmt, 's', $hash);
        mysqli_stmt_execute($touchStmt);
        mysqli_stmt_close($touchStmt);
    }

    return (int) $row['user_id'];
}

function parse_bearer_token_from_header(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($header === '') {
        return null;
    }

    if (!preg_match('/Bearer\s+(.+)/i', $header, $matches)) {
        return null;
    }

    $token = trim($matches[1]);
    return $token === '' ? null : $token;
}

function require_bearer_auth_user_id(mysqli $conn): int
{
    $token = parse_bearer_token_from_header();
    if ($token === null) {
        json_response(false, null, 'Missing bearer token.', [], 401);
    }

    $userId = validate_api_bearer_token($conn, $token);
    if ($userId === null) {
        json_response(false, null, 'Invalid or expired bearer token.', [], 401);
    }

    return $userId;
}

// Never authenticates anything; exists purely so a nonexistent-user lookup
// spends the same CPU time as a real password_verify(), closing a timing
// side-channel that would otherwise let an attacker enumerate valid usernames.
const DUMMY_PASSWORD_HASH = '$2y$10$THvzur8Q6ls63KnL9fkG4ONSUuK8rAg29U40wiOb9l9rIAUjboFV.';

function get_login_lockout_info(mysqli $conn, string $username, string $ip): array
{
    $maxAttempts = get_security_settings($conn)['login_max_attempts'];

    $row = get_login_attempt_row($conn, $username, $ip);
    if (!$row) {
        return ['locked' => false, 'locked_until' => null, 'attempts_remaining' => $maxAttempts];
    }

    $lockedUntil = !empty($row['locked_until']) ? (string) $row['locked_until'] : null;
    $locked = $lockedUntil !== null && strtotime($lockedUntil) > time();
    $remaining = max(0, $maxAttempts - (int) $row['attempt_count']);

    return [
        'locked' => $locked,
        'locked_until' => $locked ? $lockedUntil : null,
        'attempts_remaining' => $remaining,
    ];
}

function get_dashboard_route_for_role(mysqli $conn, int $userId): string
{
    // Single source of truth for post-login routing. Every role falls back
    // to the shared dashboard today; give a role its own entry here once a
    // dedicated dashboard module actually ships for it. Student/Parent land
    // straight on their results portal -- the generic dashboard's tiles are
    // all staff-permission-gated and would render almost empty for them.
    $roleDashboards = [
        'student' => '/School/modules/marks/my_results.php',
        'parent' => '/School/modules/marks/child_results.php',
    ];

    $roleId = get_user_role_id($conn, $userId);
    $roleCode = null;

    if ($roleId !== null) {
        $stmt = mysqli_prepare($conn, 'SELECT code FROM roles WHERE id = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 'i', $roleId);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        $roleCode = $row ? (string) $row['code'] : null;
    }

    return $roleDashboards[$roleCode] ?? '/School/dashboard.php';
}

function record_login_log(mysqli $conn, ?int $userId, string $usernameAttempted, bool $success, ?string $failureReason): void
{
    $sql = 'INSERT INTO login_logs (user_id, username_attempted, ip_address, user_agent, success, failure_reason) VALUES (?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Login log prepare failed: ' . mysqli_error($conn));
        return;
    }

    $ip = get_client_ip();
    $ua = get_user_agent();
    $successInt = $success ? 1 : 0;

    mysqli_stmt_bind_param($stmt, 'isssis', $userId, $usernameAttempted, $ip, $ua, $successInt, $failureReason);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function auth_login(mysqli $conn, string $identifier, string $password, bool $issueApiToken = false): array
{
    $identifier = normalize_string($identifier, 100);
    $ip = get_client_ip();

    if ($identifier === '' || $password === '') {
        return ['success' => false, 'message' => 'Username/email and password are required.'];
    }

    if (is_login_locked($conn, $identifier, $ip)) {
        record_login_log($conn, null, $identifier, false, 'locked');
        return ['success' => false, 'message' => 'Account temporarily locked due to failed attempts. Try again later.'];
    }

    $user = find_user_by_identifier($conn, $identifier);
    if (!$user) {
        password_verify($password, DUMMY_PASSWORD_HASH);
        register_failed_login_attempt($conn, $identifier, $ip);
        record_login_log($conn, null, $identifier, false, 'not_found');
        return ['success' => false, 'message' => 'Invalid credentials.'];
    }

    if ((int) $user['is_deleted'] === 1 || (int) $user['is_active'] !== 1) {
        password_verify($password, DUMMY_PASSWORD_HASH);
        record_login_log($conn, (int) $user['id'], $identifier, false, 'inactive');
        return ['success' => false, 'message' => 'Account is inactive.'];
    }

    if (!password_verify($password, (string) $user['password_hash'])) {
        register_failed_login_attempt($conn, $identifier, $ip);
        record_login_log($conn, (int) $user['id'], $identifier, false, 'bad_password');
        return ['success' => false, 'message' => 'Invalid credentials.'];
    }

    clear_login_attempts($conn, $identifier, $ip);
    record_login_log($conn, (int) $user['id'], $identifier, true, null);

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['role_id'] = (int) $user['role_id'];
    $_SESSION['force_password_change'] = ((int) $user['force_password_change']) === 1;
    unset($_SESSION['permissions_cache']);

    $sql = 'UPDATE users SET last_login_at = NOW(), updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        $uid = (int) $user['id'];
        mysqli_stmt_bind_param($stmt, 'i', $uid);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    insert_audit_log($conn, (int) $user['id'], 'LOGIN_SUCCESS', 'users', (int) $user['id'], null, ['ip_address' => $ip]);

    $response = [
        'success' => true,
        'message' => 'Login successful.',
        'user' => [
            'id' => (int) $user['id'],
            'role_id' => (int) $user['role_id'],
            'username' => (string) $user['username'],
            'full_name' => (string) $user['full_name'],
        ],
        'redirect_to' => get_dashboard_route_for_role($conn, (int) $user['id']),
    ];

    if ($issueApiToken) {
        $token = create_api_token($conn, (int) $user['id']);
        if ($token !== null) {
            $response['api_token'] = $token;
        }
    }

    return $response;
}

function logout_user(mysqli $conn): void
{
    if (isset($_COOKIE[REMEMBER_COOKIE_NAME])) {
        forget_remember_me($conn, (string) $_COOKIE[REMEMBER_COOKIE_NAME]);
    }
    clear_remember_cookie();

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

function remember_cookie_options(int $expires): array
{
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
    );

    return [
        'expires' => $expires,
        'path' => '/School/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Strict',
    ];
}

function set_remember_cookie(string $value, int $days = REMEMBER_TOKEN_DAYS): void
{
    setcookie(REMEMBER_COOKIE_NAME, $value, remember_cookie_options(time() + ($days * 86400)));
}

function clear_remember_cookie(): void
{
    setcookie(REMEMBER_COOKIE_NAME, '', remember_cookie_options(time() - 42000));
    unset($_COOKIE[REMEMBER_COOKIE_NAME]);
}

function create_remember_me(mysqli $conn, int $userId): void
{
    $selector = bin2hex(random_bytes(12));
    $validator = random_token(32);
    $validatorHash = hash('sha256', $validator);
    $expires = date('Y-m-d H:i:s', time() + (REMEMBER_TOKEN_DAYS * 86400));

    $sql = 'INSERT INTO remember_tokens (user_id, selector, validator_hash, ip_address, user_agent, expires_at) VALUES (?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Create remember token prepare failed: ' . mysqli_error($conn));
        return;
    }

    $ip = get_client_ip();
    $ua = get_user_agent();
    mysqli_stmt_bind_param($stmt, 'isssss', $userId, $selector, $validatorHash, $ip, $ua, $expires);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if ($ok) {
        set_remember_cookie($selector . ':' . $validator);
    }
}

// Validates a "selector:validator" cookie and, if valid, logs the bearer in
// and rotates the token. If the selector is known but the validator doesn't
// match, every token for that user is revoked -- a mismatch on a known
// selector means the original cookie was likely copied/stolen and replayed.
function attempt_remember_me_login(mysqli $conn): bool
{
    if (current_user_id() > 0) {
        return true;
    }

    $cookie = (string) ($_COOKIE[REMEMBER_COOKIE_NAME] ?? '');
    if ($cookie === '' || !str_contains($cookie, ':')) {
        return false;
    }

    [$selector, $validator] = explode(':', $cookie, 2);

    // Deliberately does NOT filter out revoked/expired rows here: a selector
    // that's already been rotated away must still be found so its reuse can
    // be recognized as theft, rather than silently looking like "not found".
    $sql = 'SELECT id, user_id, validator_hash, revoked_at, expires_at FROM remember_tokens WHERE selector = ? LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Remember token lookup prepare failed: ' . mysqli_error($conn));
        return false;
    }

    mysqli_stmt_bind_param($stmt, 's', $selector);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        clear_remember_cookie();
        return false;
    }

    $userId = (int) $row['user_id'];

    if ($row['revoked_at'] !== null) {
        // This selector was already consumed and rotated away once before;
        // seeing it again means the old cookie value leaked and is being
        // replayed. Kill every token for the account as a precaution.
        revoke_all_remember_tokens_for_user($conn, $userId);
        clear_remember_cookie();
        insert_audit_log($conn, $userId, 'REMEMBER_TOKEN_REUSE_DETECTED', 'users', $userId, null, ['ip_address' => get_client_ip(), 'reason' => 'revoked_selector_replayed']);
        return false;
    }

    if (strtotime((string) $row['expires_at']) <= time()) {
        clear_remember_cookie();
        return false;
    }

    if (!hash_equals((string) $row['validator_hash'], hash('sha256', $validator))) {
        revoke_all_remember_tokens_for_user($conn, $userId);
        clear_remember_cookie();
        insert_audit_log($conn, $userId, 'REMEMBER_TOKEN_REUSE_DETECTED', 'users', $userId, null, ['ip_address' => get_client_ip()]);
        return false;
    }

    $revokeStmt = mysqli_prepare($conn, 'UPDATE remember_tokens SET revoked_at = NOW() WHERE id = ?');
    $tokenId = (int) $row['id'];
    mysqli_stmt_bind_param($revokeStmt, 'i', $tokenId);
    mysqli_stmt_execute($revokeStmt);
    mysqli_stmt_close($revokeStmt);

    $user = get_current_user_basic($conn, $userId);
    if ($user === null) {
        clear_remember_cookie();
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['role_id'] = (int) $user['role_id'];
    $_SESSION['force_password_change'] = ((int) $user['force_password_change']) === 1;
    unset($_SESSION['permissions_cache']);

    create_remember_me($conn, $userId);
    insert_audit_log($conn, $userId, 'LOGIN_VIA_REMEMBER_ME', 'users', $userId, null, ['ip_address' => get_client_ip()]);

    return true;
}

function forget_remember_me(mysqli $conn, string $cookie): void
{
    if (!str_contains($cookie, ':')) {
        return;
    }

    [$selector] = explode(':', $cookie, 2);

    $sql = 'UPDATE remember_tokens SET revoked_at = NOW() WHERE selector = ?';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return;
    }

    mysqli_stmt_bind_param($stmt, 's', $selector);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function revoke_all_remember_tokens_for_user(mysqli $conn, int $userId): void
{
    $sql = 'UPDATE remember_tokens SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return;
    }

    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function create_user_account(
    mysqli $conn,
    ?int $actorUserId,
    int $roleId,
    string $username,
    string $email,
    string $fullName,
    string $password,
    ?string $phone = null
): array {
    $errors = [];

    $username = normalize_string($username, 100);
    $email = normalize_string($email, 190);
    $fullName = normalize_string($fullName, 190);
    $phone = normalize_string((string) $phone, 30);

    if (!validate_role_id($roleId)) {
        $errors['role_id'] = 'Invalid role selected.';
    }
    if (!validate_username($username)) {
        $errors['username'] = 'Username must be 4-100 chars and only contain letters, numbers, dot, dash, underscore.';
    }
    if (!is_valid_email($email)) {
        $errors['email'] = 'Invalid email format.';
    }
    if ($fullName === '') {
        $errors['full_name'] = 'Full name is required.';
    }
    if (!validate_password_strength($password)) {
        $errors['password'] = 'Password must be at least 10 chars and include uppercase, lowercase, number.';
    }

    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $checkSql = 'SELECT id FROM users WHERE (username = ? OR email = ?) AND is_deleted = 0 LIMIT 1';
    $checkStmt = mysqli_prepare($conn, $checkSql);
    if (!$checkStmt) {
        log_app_error('User uniqueness prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create user now.'];
    }

    mysqli_stmt_bind_param($checkStmt, 'ss', $username, $email);
    mysqli_stmt_execute($checkStmt);
    $checkResult = mysqli_stmt_get_result($checkStmt);
    $exists = $checkResult ? mysqli_fetch_assoc($checkResult) : null;
    mysqli_stmt_close($checkStmt);

    if ($exists) {
        return ['success' => false, 'message' => 'A user with that username or email already exists.'];
    }

    $hashAlgo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $passwordHash = password_hash($password, $hashAlgo);

    mysqli_begin_transaction($conn);

    $insertSql = 'INSERT INTO users (role_id, username, email, password_hash, full_name, phone, is_active, force_password_change) VALUES (?, ?, ?, ?, ?, ?, 1, 0)';
    $insertStmt = mysqli_prepare($conn, $insertSql);
    if (!$insertStmt) {
        mysqli_rollback($conn);
        log_app_error('Create user prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create user now.'];
    }

    mysqli_stmt_bind_param($insertStmt, 'isssss', $roleId, $username, $email, $passwordHash, $fullName, $phone);
    $ok = mysqli_stmt_execute($insertStmt);
    if (!$ok) {
        mysqli_stmt_close($insertStmt);
        mysqli_rollback($conn);
        log_app_error('Create user execute failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create user now.'];
    }

    $newUserId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($insertStmt);

    $auditOk = insert_audit_log(
        $conn,
        $actorUserId,
        'USER_CREATE',
        'users',
        $newUserId,
        null,
        [
            'role_id' => $roleId,
            'username' => $username,
            'email' => $email,
            'full_name' => $fullName,
        ]
    );

    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create user now.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'User account created successfully.', 'data' => ['user_id' => $newUserId]];
}

function create_password_reset_token(mysqli $conn, string $identifier): ?string
{
    $identifier = normalize_string($identifier, 190);
    $user = find_user_by_identifier($conn, $identifier);
    if (!$user) {
        return null;
    }

    $token = random_token(32);
    $hash = hash('sha256', $token);
    $expires = date('Y-m-d H:i:s', time() + (PASSWORD_RESET_EXPIRY_MINUTES * 60));
    $uid = (int) $user['id'];

    $sql = 'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Password reset prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'iss', $uid, $hash, $expires);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return null;
    }

    return $token;
}

function reset_password_with_token(mysqli $conn, string $token, string $newPassword): array
{
    if (!validate_password_strength($newPassword)) {
        return ['success' => false, 'message' => 'Password does not meet strength requirements.'];
    }

    $hash = hash('sha256', $token);

    $findSql = 'SELECT id, user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND is_deleted = 0 AND expires_at > NOW() LIMIT 1';
    $findStmt = mysqli_prepare($conn, $findSql);
    if (!$findStmt) {
        log_app_error('Reset token lookup prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Invalid or expired reset token.'];
    }

    mysqli_stmt_bind_param($findStmt, 's', $hash);
    mysqli_stmt_execute($findStmt);
    $result = mysqli_stmt_get_result($findStmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($findStmt);

    if (!$row) {
        return ['success' => false, 'message' => 'Invalid or expired reset token.'];
    }

    $resetId = (int) $row['id'];
    $userId = (int) $row['user_id'];

    $hashAlgo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $newHash = password_hash($newPassword, $hashAlgo);

    mysqli_begin_transaction($conn);

    $updateUserSql = 'UPDATE users SET password_hash = ?, force_password_change = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $updateUserStmt = mysqli_prepare($conn, $updateUserSql);
    if (!$updateUserStmt) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to reset password.'];
    }

    mysqli_stmt_bind_param($updateUserStmt, 'si', $newHash, $userId);
    $updated = mysqli_stmt_execute($updateUserStmt);
    mysqli_stmt_close($updateUserStmt);

    if (!$updated) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to reset password.'];
    }

    $usedSql = 'UPDATE password_resets SET used_at = NOW(), updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $usedStmt = mysqli_prepare($conn, $usedSql);
    if (!$usedStmt) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to reset password.'];
    }

    mysqli_stmt_bind_param($usedStmt, 'i', $resetId);
    $used = mysqli_stmt_execute($usedStmt);
    mysqli_stmt_close($usedStmt);

    if (!$used) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to reset password.'];
    }

    $auditOk = insert_audit_log(
        $conn,
        $userId,
        'PASSWORD_RESET',
        'users',
        $userId,
        null,
        ['password_changed' => true]
    );

    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to reset password.'];
    }

    mysqli_commit($conn);
    revoke_all_remember_tokens_for_user($conn, $userId);

    return ['success' => true, 'message' => 'Password has been reset successfully.'];
}

function change_own_password(mysqli $conn, int $userId, string $currentPassword, string $newPassword, string $confirmPassword): array
{
    if ($newPassword !== $confirmPassword) {
        return ['success' => false, 'message' => 'New password and confirmation do not match.', 'errors' => ['confirm_password' => 'Does not match.']];
    }

    if (!validate_password_strength($newPassword)) {
        return ['success' => false, 'message' => 'Password does not meet strength requirements.', 'errors' => ['new_password' => 'Must be at least 10 chars with uppercase, lowercase, and a number.']];
    }

    $sql = 'SELECT password_hash FROM users WHERE id = ? AND is_active = 1 AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Change password lookup prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to change password now.'];
    }

    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row || !password_verify($currentPassword, (string) $row['password_hash'])) {
        return ['success' => false, 'message' => 'Current password is incorrect.', 'errors' => ['current_password' => 'Incorrect.']];
    }

    $hashAlgo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $newHash = password_hash($newPassword, $hashAlgo);

    mysqli_begin_transaction($conn);

    $updateSql = 'UPDATE users SET password_hash = ?, force_password_change = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $updateStmt = mysqli_prepare($conn, $updateSql);
    if (!$updateStmt) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to change password now.'];
    }

    mysqli_stmt_bind_param($updateStmt, 'si', $newHash, $userId);
    $ok = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to change password now.'];
    }

    $auditOk = insert_audit_log($conn, $userId, 'PASSWORD_CHANGE', 'users', $userId, null, ['password_changed' => true]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to change password now.'];
    }

    mysqli_commit($conn);
    $_SESSION['force_password_change'] = false;
    revoke_all_remember_tokens_for_user($conn, $userId);

    return ['success' => true, 'message' => 'Password changed successfully.'];
}

function update_own_profile(mysqli $conn, int $userId, string $fullName, string $email, ?string $phone): array
{
    $errors = [];
    $fullName = normalize_string($fullName, 190);
    $email = normalize_string($email, 190);
    $phone = normalize_string((string) $phone, 30);

    if ($fullName === '') {
        $errors['full_name'] = 'Full name is required.';
    }
    if (!is_valid_email($email)) {
        $errors['email'] = 'Invalid email format.';
    }

    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
    }

    $checkSql = 'SELECT id FROM users WHERE email = ? AND id != ? AND is_deleted = 0 LIMIT 1';
    $checkStmt = mysqli_prepare($conn, $checkSql);
    mysqli_stmt_bind_param($checkStmt, 'si', $email, $userId);
    mysqli_stmt_execute($checkStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
    mysqli_stmt_close($checkStmt);

    if ($exists) {
        return ['success' => false, 'message' => 'That email is already in use by another account.', 'errors' => ['email' => 'Already in use.']];
    }

    $before = get_current_user_basic($conn, $userId);

    $sql = 'UPDATE users SET full_name = ?, email = ?, phone = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Update profile prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update profile now.'];
    }

    mysqli_stmt_bind_param($stmt, 'sssi', $fullName, $email, $phone, $userId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to update profile now.'];
    }

    insert_audit_log($conn, $userId, 'PROFILE_UPDATE', 'users', $userId, $before, [
        'full_name' => $fullName,
        'email' => $email,
        'phone' => $phone,
    ]);

    return ['success' => true, 'message' => 'Profile updated successfully.'];
}
