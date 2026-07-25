<?php
declare(strict_types=1);

require_once __DIR__ . '/security_helper.php';

function insert_audit_log(
    mysqli $conn,
    ?int $userId,
    string $action,
    string $tableAffected,
    ?int $recordId,
    ?array $oldValue,
    ?array $newValue
): bool {
    $sql = 'INSERT INTO audit_logs (user_id, action, table_affected, record_id, old_value, new_value, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Audit prepare failed: ' . mysqli_error($conn));
        return false;
    }

    $oldJson = $oldValue === null ? null : json_encode($oldValue, JSON_UNESCAPED_UNICODE);
    $newJson = $newValue === null ? null : json_encode($newValue, JSON_UNESCAPED_UNICODE);
    $ip = get_client_ip();
    $userAgent = mb_substr(get_user_agent(), 0, 255);

    mysqli_stmt_bind_param(
        $stmt,
        'ississss',
        $userId,
        $action,
        $tableAffected,
        $recordId,
        $oldJson,
        $newJson,
        $ip,
        $userAgent
    );

    $ok = mysqli_stmt_execute($stmt);
    if (!$ok) {
        log_app_error('Audit execute failed: ' . mysqli_stmt_error($stmt));
    }

    mysqli_stmt_close($stmt);
    return $ok;
}
