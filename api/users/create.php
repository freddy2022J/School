<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'users.create', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$result = create_user_account(
    $conn,
    $userId,
    (int) ($input['role_id'] ?? 0),
    (string) ($input['username'] ?? ''),
    (string) ($input['email'] ?? ''),
    (string) ($input['full_name'] ?? ''),
    (string) ($input['password'] ?? ''),
    (string) ($input['phone'] ?? '')
);

if (empty($result['success'])) {
    $status = !empty($result['errors']) ? 422 : 400;
    json_response(false, null, (string) ($result['message'] ?? 'Unable to create user.'), (array) ($result['errors'] ?? []), $status);
}

json_response(true, $result['data'] ?? null, (string) $result['message'], [], 201);
