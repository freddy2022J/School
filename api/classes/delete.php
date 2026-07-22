<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/class_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'classes.manage', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$classId = (int) ($input['id'] ?? ($input['class_id'] ?? 0));
$result = delete_class($conn, $userId, $classId);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to delete class.'), [], 400);
}

json_response(true, null, (string) $result['message'], [], 200);
