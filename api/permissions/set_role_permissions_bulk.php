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

$roleId = (int) ($input['role_id'] ?? 0);
$permissionIds = array_map('intval', (array) ($input['permission_ids'] ?? []));
$grant = !empty($input['grant']);

$result = set_role_permissions_bulk($conn, $userId, $roleId, $permissionIds, $grant);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to update permissions.'), [], 400);
}

json_response(true, null, (string) $result['message'], [], 200);
