<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_case_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.view', false);

$id = (int) ($_GET['id'] ?? 0);
$document = get_discipline_document($conn, $id);
if ($document === null) {
    http_response_code(404);
    exit('Document not found.');
}

$path = DISCIPLINE_DOCUMENT_STORAGE_PATH . '/' . basename((string) $document['file_path']);
if (!is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

$downloadName = $document['original_name'] ?: basename($path);
header('Content-Type: application/octet-stream');
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: attachment; filename="' . str_replace('"', '', (string) $downloadName) . '"');
header('Cache-Control: private, max-age=0, no-cache');
readfile($path);
