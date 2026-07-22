<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/student_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'students.view', false);

$studentId = (int) ($_GET['id'] ?? 0);
$student = get_student($conn, $studentId);
if ($student === null || empty($student['photo_path'])) {
    http_response_code(404);
    exit('Photo not found.');
}

$path = STUDENT_PHOTO_STORAGE_PATH . '/' . basename((string) $student['photo_path']);
if (!is_file($path)) {
    http_response_code(404);
    exit('Photo not found.');
}

$mime = mime_content_type($path) ?: 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($path));
header('Cache-Control: private, max-age=0, no-cache');
readfile($path);
