<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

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
