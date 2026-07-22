<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/department_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'departments.assign_hod', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$result = assign_department_head(
    $conn, $userId,
    (int) ($input['department_id'] ?? 0),
    (int) ($input['user_id'] ?? 0),
    (string) ($input['qualification'] ?? ''),
    (int) ($input['experience_years'] ?? 0) ?: null,
    (string) ($input['appointment_date'] ?? '')
);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to assign head of department.'), [], 400);
}

json_response(true, $result['data'] ?? null, (string) $result['message'], [], 201);
