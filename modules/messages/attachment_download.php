<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'message.view', false);

$id = (int) ($_GET['id'] ?? 0);

$stmt = mysqli_prepare($conn, 'SELECT ma.*, m.sender_user_id FROM message_attachments ma
    JOIN messages m ON m.id = ma.message_id
    LEFT JOIN message_recipients mr ON mr.message_id = m.id AND mr.recipient_user_id = ?
    WHERE ma.id = ? AND (m.sender_user_id = ? OR mr.id IS NOT NULL) LIMIT 1');
mysqli_stmt_bind_param($stmt, 'iii', $userId, $id, $userId);
mysqli_stmt_execute($stmt);
$attachment = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$attachment) {
    http_response_code(404);
    exit('File not found.');
}

$path = MESSAGE_ATTACHMENT_STORAGE_PATH . '/' . basename((string) $attachment['file_path']);
if (!is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

header('Content-Type: application/octet-stream');
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: attachment; filename="' . str_replace('"', '', (string) $attachment['original_name']) . '"');
header('Cache-Control: private, max-age=0, no-cache');
readfile($path);
