<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_generator_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'timetable.generate', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$result = generate_timetable_for_class(
    $conn, $userId,
    (int) ($input['class_id'] ?? 0),
    (int) ($input['term_id'] ?? 0),
    (int) ($input['academic_year_id'] ?? 0)
);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to generate timetable.'), [], 400);
}

json_response(true, $result['data'] ?? null, (string) $result['message'], [], 200);
