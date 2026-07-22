<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/department_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'departments.manage', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$departmentId = (int) ($input['id'] ?? ($input['department_id'] ?? 0));
$headUserId = (int) ($input['head_user_id'] ?? 0) ?: null;
$result = update_department($conn, $userId, $departmentId, (string) ($input['name'] ?? ''), (string) ($input['description'] ?? ''), $headUserId);

if (empty($result['success'])) {
    $status = !empty($result['errors']) ? 422 : 400;
    json_response(false, null, (string) ($result['message'] ?? 'Unable to update department.'), (array) ($result['errors'] ?? []), $status);
}

json_response(true, null, (string) $result['message'], [], 200);
