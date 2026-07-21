<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'profile.manage', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$result = change_own_password(
    $conn,
    $userId,
    (string) ($input['current_password'] ?? ''),
    (string) ($input['new_password'] ?? ''),
    (string) ($input['confirm_password'] ?? '')
);

if (empty($result['success'])) {
    $status = !empty($result['errors']) ? 422 : 400;
    json_response(false, null, (string) ($result['message'] ?? 'Unable to change password.'), (array) ($result['errors'] ?? []), $status);
}

json_response(true, null, (string) $result['message'], [], 200);
