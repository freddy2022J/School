<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/backup_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'backup.manage', false);

$filename = basename((string) ($_GET['filename'] ?? ''));
$path = BACKUP_STORAGE_PATH . '/' . $filename;

if (pathinfo($filename, PATHINFO_EXTENSION) !== 'sql' || !is_file($path)) {
    http_response_code(404);
    exit('Backup file not found.');
}

header('Content-Type: application/sql');
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: private, max-age=0, no-cache');
readfile($path);
