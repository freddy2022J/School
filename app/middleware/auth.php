<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/security_helper.php';

function require_authentication(bool $isApi = false): int
{
    $userId = current_user_id();
    if ($userId > 0) {
        enforce_password_change_gate($isApi);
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

// A password reset by an admin (or any future forced-reset flow) sets
// force_password_change on the user row; until the user sets their own
// password, they can reach nothing except the change-password page itself
// and logout -- otherwise a stolen/relayed temp password stays valid forever.
function enforce_password_change_gate(bool $isApi): void
{
    if (empty($_SESSION['force_password_change'])) {
        return;
    }

    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $allowedPaths = [
        '/School/modules/profile/change_password.php',
        '/School/api/me/change_password.php',
        '/School/logout.php',
        '/School/modules/authentication/logout.php',
    ];

    if (in_array($path, $allowedPaths, true)) {
        return;
    }

    if ($isApi) {
        json_response(false, null, 'You must change your password before continuing.', ['force_password_change' => true], 403);
    }

    redirect_to('/School/modules/profile/change_password.php');
}
