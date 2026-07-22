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

$studentId = (int) ($_POST['id'] ?? 0);

if (empty($_FILES['document'])) {
    json_response(false, null, 'No file uploaded.', ['document' => 'Required.'], 422);
}

$result = upload_student_document($conn, $userId, $studentId, (string) ($_POST['document_type'] ?? ''), $_FILES['document'], (string) ($_POST['notes'] ?? ''));

if (empty($result['success'])) {
    $status = !empty($result['errors']) ? 422 : 400;
    json_response(false, null, (string) ($result['message'] ?? 'Unable to upload document.'), (array) ($result['errors'] ?? []), $status);
}

json_response(true, $result['data'] ?? null, (string) $result['message'], [], 201);
