<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$status = (string) ($input['status'] ?? '');
$permission = $status === 'published' ? 'timetable.publish' : 'timetable.delete';
require_permission($conn, $userId, $permission, true);

$result = set_timetable_status($conn, $userId, (int) ($input['id'] ?? 0), $status);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to update timetable status.'), [], 400);
}

json_response(true, null, (string) $result['message'], [], 200);
