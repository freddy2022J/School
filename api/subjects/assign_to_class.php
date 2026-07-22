<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/subject_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'subjects.assign', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$result = assign_subject_to_class(
    $conn, $userId,
    (int) ($input['class_id'] ?? 0),
    (int) ($input['subject_id'] ?? 0),
    (int) ($input['academic_year_id'] ?? 0),
    $input
);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to assign subject to class.'), [], 400);
}

json_response(true, $result['data'] ?? null, (string) $result['message'], [], 201);
