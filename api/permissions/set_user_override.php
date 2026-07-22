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

$targetId = (int) ($input['user_id'] ?? 0);
$permissionId = (int) ($input['permission_id'] ?? 0);
$allow = (string) ($input['type'] ?? '') === 'grant';
$reason = (string) ($input['reason'] ?? '');

$result = set_user_permission_override($conn, $userId, $targetId, $permissionId, $allow, $reason);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to set override.'), [], 400);
}

json_response(true, null, (string) $result['message'], [], 200);
