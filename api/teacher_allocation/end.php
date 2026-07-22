<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/teacher_allocation_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'teacher_allocation.edit', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$result = end_teacher_allocation($conn, $userId, (int) ($input['class_subject_id'] ?? 0));

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to end teacher allocation.'), [], 400);
}

json_response(true, null, (string) $result['message'], [], 200);
