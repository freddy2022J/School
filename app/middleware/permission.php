<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/permission_helper.php';
require_once __DIR__ . '/../helpers/security_helper.php';

function require_permission(mysqli $conn, int $userId, string $permissionCode, bool $isApi = false): void
{
    if (user_has_permission($conn, $userId, $permissionCode)) {
        return;
    }

    if ($isApi) {
        json_response(false, null, 'Forbidden: missing permission ' . $permissionCode, [], 403);
    }

    http_response_code(403);
    echo 'Access denied.';
    exit;
}
