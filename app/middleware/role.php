<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/permission_helper.php';
require_once __DIR__ . '/../helpers/security_helper.php';

function require_role(mysqli $conn, int $userId, string $roleCode, bool $isApi = false): void
{
    $roleId = get_user_role_id($conn, $userId);
    $currentRoleCode = null;

    if ($roleId !== null) {
        $stmt = mysqli_prepare($conn, 'SELECT code FROM roles WHERE id = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 'i', $roleId);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        $currentRoleCode = $row ? (string) $row['code'] : null;
    }

    if ($currentRoleCode === $roleCode) {
        return;
    }

    if ($isApi) {
        json_response(false, null, 'Forbidden: requires role ' . $roleCode, [], 403);
    }

    http_response_code(403);
    echo 'Access denied.';
    exit;
}
