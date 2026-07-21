<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/security_helper.php';

function require_authentication(bool $isApi = false): int
{
    $userId = current_user_id();
    if ($userId > 0) {
        return $userId;
    }

    if ($isApi) {
        json_response(false, null, 'Authentication required.', [], 401);
    }

    $requestedPath = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $loginUrl = '/School/login.php';
    if (is_safe_local_redirect_path($requestedPath)) {
        $loginUrl .= '?redirect=' . urlencode($requestedPath);
    }

    redirect_to($loginUrl);
    return 0;
}
