<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'announcement.view', false);

$id = (int) ($_GET['id'] ?? 0);
$announcement = get_announcement($conn, $id);
if ($announcement === null || empty($announcement['attachment_path'])) {
    http_response_code(404);
    exit('File not found.');
}

$path = ANNOUNCEMENT_ATTACHMENT_STORAGE_PATH . '/' . basename((string) $announcement['attachment_path']);
if (!is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

header('Content-Type: application/octet-stream');
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: attachment; filename="' . str_replace('"', '', h($announcement['title'])) . '"');
header('Cache-Control: private, max-age=0, no-cache');
readfile($path);
