<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/requisition_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'requisition.view', false);

$id = (int) ($_GET['id'] ?? 0);

$sql = 'SELECT * FROM requisition_attachments WHERE id = ? AND is_deleted = 0 LIMIT 1';
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$attachment = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$attachment) {
    http_response_code(404);
    exit('Attachment not found.');
}

$requisition = get_requisition($conn, (int) $attachment['requisition_id']);
$seesAll = user_has_permission($conn, $userId, 'requisition.approve') || get_user_role_code($conn, $userId) === 'super_admin';
if ($requisition === null || (!$seesAll && $requisition['requester_user_id'] !== $userId)) {
    http_response_code(403);
    exit('Access denied.');
}

$path = REQUISITION_ATTACHMENT_STORAGE_PATH . '/' . basename((string) $attachment['file_path']);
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
