<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/csrf_helper.php';
require_once __DIR__ . '/../helpers/security_helper.php';

function require_csrf(bool $isApi = false): void
{
    $token = $_POST['csrf_token'] ?? null;
    if (csrf_validate($token)) {
        return;
    }

    if ($isApi) {
        json_response(false, null, 'Invalid or missing CSRF token.', [], 419);
    }

    http_response_code(419);
    echo 'Invalid request token. Please go back and try again.';
    exit;
}
