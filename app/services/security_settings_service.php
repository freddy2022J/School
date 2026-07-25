<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/activity_helper.php';

// Deliberately narrow: only the two fields actually wired into live login
// code (app/helpers/auth_helper.php's lockout accounting). Session TTL,
// password-reset expiry, and remember-me days stay as constants.php values
// -- shown read-only on the settings page, not stored here, to keep this
// phase's touch to live auth code contained to lockout only.
function get_security_settings(mysqli $conn): array
{
    $result = mysqli_query($conn, 'SELECT * FROM security_settings WHERE id = 1');
    $row = $result ? mysqli_fetch_assoc($result) : null;

    // A missing/corrupt row can never make lockout *stricter* than today --
    // it only ever falls back to the same defaults constants.php shipped
    // with, so a settings-table hiccup can't lock everyone out harder.
    if (!$row) {
        return ['login_max_attempts' => 5, 'login_lockout_minutes' => 15];
    }

    return [
        'login_max_attempts' => (int) $row['login_max_attempts'],
        'login_lockout_minutes' => (int) $row['login_lockout_minutes'],
    ];
}

function update_security_settings(mysqli $conn, int $actorUserId, array $input): array
{
    $before = get_security_settings($conn);

    $maxAttempts = (int) ($input['login_max_attempts'] ?? 0);
    if ($maxAttempts < 3 || $maxAttempts > 10) {
        return ['success' => false, 'message' => 'Max login attempts must be between 3 and 10.', 'errors' => ['login_max_attempts' => 'Out of range.']];
    }

    $lockoutMinutes = (int) ($input['login_lockout_minutes'] ?? 0);
    if ($lockoutMinutes < 5 || $lockoutMinutes > 120) {
        return ['success' => false, 'message' => 'Lockout duration must be between 5 and 120 minutes.', 'errors' => ['login_lockout_minutes' => 'Out of range.']];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE security_settings SET login_max_attempts = ?, login_lockout_minutes = ?, updated_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = 1');
    mysqli_stmt_bind_param($stmt, 'iii', $maxAttempts, $lockoutMinutes, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update security settings failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update security settings.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SECURITY_SETTINGS_UPDATE', 'security_settings', 1, $before, ['login_max_attempts' => $maxAttempts, 'login_lockout_minutes' => $lockoutMinutes]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update security settings.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Security settings updated.'];
}
