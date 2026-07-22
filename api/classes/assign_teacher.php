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
require_permission($conn, $userId, 'classes.assign_teacher', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$result = assign_class_teacher(
    $conn, $userId,
    (int) ($input['class_id'] ?? 0),
    (int) ($input['stream_id'] ?? 0) ?: null,
    (int) ($input['academic_year_id'] ?? 0),
    (int) ($input['user_id'] ?? 0),
    (string) ($input['appointment_date'] ?? '')
);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to assign class teacher.'), [], 400);
}

json_response(true, $result['data'] ?? null, (string) $result['message'], [], 201);
