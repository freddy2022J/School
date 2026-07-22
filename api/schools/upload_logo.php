<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'schools.manage', true);

$schoolId = (int) ($_POST['id'] ?? 0);

if (empty($_FILES['logo'])) {
    json_response(false, null, 'No file uploaded.', ['logo' => 'Required.'], 422);
}

$result = upload_school_logo($conn, $userId, $schoolId, $_FILES['logo']);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to upload logo.'), [], 400);
}

json_response(true, $result['data'] ?? null, (string) $result['message'], [], 200);
