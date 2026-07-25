<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/homework_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'homework.view', false);

$attachmentId = (int) ($_GET['id'] ?? 0);
$attachment = get_homework_attachment($conn, $attachmentId);
if ($attachment === null) {
    http_response_code(404);
    exit('Attachment not found.');
}

$path = HOMEWORK_ATTACHMENT_STORAGE_PATH . '/' . basename($attachment['file_path']);
if (!is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

$downloadName = $attachment['original_name'] ?: basename($path);
header('Content-Type: application/octet-stream');
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $downloadName) . '"');
header('Cache-Control: private, max-age=0, no-cache');
readfile($path);
