<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/student_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'students.edit', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$studentId = (int) ($input['id'] ?? 0);
$result = change_student_enrollment(
    $conn, $userId, $studentId,
    (int) ($input['academic_year_id'] ?? 0),
    (int) ($input['class_id'] ?? 0),
    (int) ($input['stream_id'] ?? 0) ?: null,
    (string) ($input['status'] ?? 'active')
);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to change class.'), [], 400);
}

json_response(true, null, (string) $result['message'], [], 200);
