<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/parent_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'students.parent.manage', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$parentId = (int) ($input['id'] ?? 0);
$result = update_parent($conn, $userId, $parentId, $input);

if (empty($result['success'])) {
    $status = !empty($result['errors']) ? 422 : 400;
    json_response(false, null, (string) ($result['message'] ?? 'Unable to update parent.'), (array) ($result['errors'] ?? []), $status);
}

json_response(true, null, (string) $result['message'], [], 200);
