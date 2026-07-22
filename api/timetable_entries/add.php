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
require_permission($conn, $userId, 'timetable.edit', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$result = add_entry(
    $conn, $userId,
    (int) ($input['timetable_id'] ?? 0),
    (int) ($input['day_of_week'] ?? 0),
    (int) ($input['period_id'] ?? 0),
    (int) ($input['class_subject_id'] ?? 0),
    (string) ($input['notes'] ?? '')
);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to add lesson.'), [], 400);
}

json_response(true, $result['data'] ?? null, (string) $result['message'], [], 201);
