<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'permissions.manage', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$result = create_permission(
    $conn,
    $userId,
    (int) ($input['group_id'] ?? 0),
    (string) ($input['action'] ?? ''),
    (string) ($input['name'] ?? ''),
    (string) ($input['description'] ?? ''),
    (int) ($input['display_order'] ?? 0)
);

if (empty($result['success'])) {
    $status = !empty($result['errors']) ? 422 : 400;
    json_response(false, null, (string) ($result['message'] ?? 'Unable to create permission.'), (array) ($result['errors'] ?? []), $status);
}

json_response(true, $result['data'] ?? null, (string) $result['message'], [], 201);
