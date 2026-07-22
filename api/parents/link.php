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

$result = link_parent_to_student(
    $conn, $userId,
    (int) ($input['student_id'] ?? 0),
    (int) ($input['parent_id'] ?? 0),
    (string) ($input['relationship_type'] ?? ''),
    !empty($input['is_primary_contact']),
    !empty($input['is_emergency_contact']),
    array_key_exists('receive_notifications', $input) ? !empty($input['receive_notifications']) : true
);

if (empty($result['success'])) {
    $status = !empty($result['errors']) ? 422 : 400;
    json_response(false, null, (string) ($result['message'] ?? 'Unable to link parent to student.'), (array) ($result['errors'] ?? []), $status);
}

json_response(true, $result['data'] ?? null, (string) $result['message'], [], 201);
