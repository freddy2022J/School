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
require_permission($conn, $userId, 'students.documents.manage', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$result = archive_student_document($conn, $userId, (int) ($input['document_id'] ?? ($input['id'] ?? 0)));

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to archive document.'), [], 400);
}

json_response(true, null, (string) $result['message'], [], 200);
