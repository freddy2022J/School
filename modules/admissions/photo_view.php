<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/admission_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'students.admit', false);

$admissionId = (int) ($_GET['id'] ?? 0);
$admission = get_admission($conn, $admissionId);
if ($admission === null || empty($admission['photo_path'])) {
    http_response_code(404);
    exit('Photo not found.');
}

$path = STUDENT_PHOTO_STORAGE_PATH . '/' . basename((string) $admission['photo_path']);
if (!is_file($path)) {
    http_response_code(404);
    exit('Photo not found.');
}

$mime = mime_content_type($path) ?: 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($path));
header('Cache-Control: private, max-age=0, no-cache');
readfile($path);
