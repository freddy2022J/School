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

$studentId = (int) ($_POST['id'] ?? 0);

if (empty($_FILES['photo'])) {
    json_response(false, null, 'No file uploaded.', ['photo' => 'Required.'], 422);
}

$result = upload_student_photo($conn, $userId, $studentId, $_FILES['photo']);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to upload photo.'), [], 400);
}

json_response(true, $result['data'] ?? null, (string) $result['message'], [], 200);
