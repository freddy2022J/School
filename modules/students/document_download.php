<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/student_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'students.documents.manage', false);

$documentId = (int) ($_GET['id'] ?? 0);
$document = get_student_document($conn, $documentId);
if ($document === null) {
    http_response_code(404);
    exit('Document not found.');
}

$path = STUDENT_DOCUMENT_STORAGE_PATH . '/' . basename($document['file_path']);
if (!is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

$downloadName = $document['original_name'] ?: basename($path);
header('Content-Type: application/octet-stream');
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $downloadName) . '"');
header('Cache-Control: private, max-age=0, no-cache');
readfile($path);
