<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/expense_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'expense.view', false);

$id = (int) ($_GET['id'] ?? 0);
$attachment = get_expense_attachment($conn, $id);
if ($attachment === null) {
    http_response_code(404);
    exit('Attachment not found.');
}

$path = EXPENSE_ATTACHMENT_STORAGE_PATH . '/' . basename((string) $attachment['file_path']);
if (!is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

$downloadName = $attachment['original_name'] ?: basename($path);
header('Content-Type: application/octet-stream');
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: attachment; filename="' . str_replace('"', '', (string) $downloadName) . '"');
header('Cache-Control: private, max-age=0, no-cache');
readfile($path);
