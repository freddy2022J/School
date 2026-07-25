<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'chat.view', false);

$id = (int) ($_GET['id'] ?? 0);

$stmt = mysqli_prepare($conn, 'SELECT ca.* FROM chat_attachments ca
    JOIN chat_messages cm ON cm.id = ca.chat_message_id
    JOIN chat_threads ct ON ct.id = cm.thread_id
    WHERE ca.id = ? AND (ct.user_one_id = ? OR ct.user_two_id = ?) LIMIT 1');
mysqli_stmt_bind_param($stmt, 'iii', $id, $userId, $userId);
mysqli_stmt_execute($stmt);
$attachment = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$attachment) {
    http_response_code(404);
    exit('File not found.');
}

$path = CHAT_ATTACHMENT_STORAGE_PATH . '/' . basename((string) $attachment['file_path']);
if (!is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

header('Content-Type: application/octet-stream');
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: attachment; filename="' . str_replace('"', '', (string) $attachment['original_name']) . '"');
header('Cache-Control: private, max-age=0, no-cache');
readfile($path);
