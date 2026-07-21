<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'schools.manage', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$schoolId = (int) ($input['id'] ?? 0);
$status = (string) ($input['status'] ?? '');
$result = set_school_status($conn, $userId, $schoolId, $status);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to update status.'), [], 400);
}

json_response(true, null, (string) $result['message'], [], 200);
