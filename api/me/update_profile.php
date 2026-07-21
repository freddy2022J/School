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

$result = update_own_profile(
    $conn,
    $userId,
    (string) ($input['full_name'] ?? ''),
    (string) ($input['email'] ?? ''),
    (string) ($input['phone'] ?? '')
);

if (empty($result['success'])) {
    $status = !empty($result['errors']) ? 422 : 400;
    json_response(false, null, (string) ($result['message'] ?? 'Unable to update profile.'), (array) ($result['errors'] ?? []), $status);
}

json_response(true, null, (string) $result['message'], [], 200);
